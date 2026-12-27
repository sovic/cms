<?php

namespace Sovic\Cms\Gallery\Optimizer;

use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Config;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Visibility;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Repository\GalleryItemRepository;
use Sovic\Common\Project\SettingGroupId;
use Sovic\Common\Project\Settings;
use Symfony\Component\Lock\LockFactory;
use Throwable;

/**
 * Optimizes the images of a gallery in the storage, item by item, see ImageOptimizer.
 *
 * Optimized files overwrite the originals (same path and URL). Items are processed in batches ordered by id,
 * the next batch continues after the last processed id, so items that failed are not picked again in the same run.
 */
final class GalleryOptimizer
{
    /**
     * Admin setting (group gallery, type bool), overrides sovic_cms.gallery.optimizer.keep_exif.
     */
    public const string KeepExifSettingKey = 'optimizer_keep_exif';

    private const int LockTtl = 600;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FilesystemOperator     $galleryStorage,
        private readonly ImageOptimizer         $imageOptimizer,
        private readonly LockFactory            $lockFactory,
        private readonly LoggerInterface        $logger,
        private readonly ?Settings              $settings = null,
    ) {
    }

    /**
     * Bundle configuration with the admin settings applied.
     */
    public function getConfig(): ImageOptimizerConfig
    {
        $config = $this->imageOptimizer->getConfig();

        $keepExif = $this->settings?->get(SettingGroupId::Gallery->value, self::KeepExifSettingKey);
        if ($keepExif !== null && $keepExif !== '') {
            $config = $config->withKeepExif(filter_var($keepExif, FILTER_VALIDATE_BOOLEAN));
        }

        return $config;
    }

    /**
     * @return array<string, bool> tool => installed
     */
    public function getAvailableTools(): array
    {
        return $this->imageOptimizer->getAvailableTools();
    }

    /**
     * Images waiting for optimization (all images with $force).
     */
    public function countPending(Gallery $gallery, bool $force = false): int
    {
        return $this->getRepository()->countForOptimization($gallery, null, $force);
    }

    /**
     * @param int|null $afterId cursor, last_id of the previous batch
     * @param int|null $limit items in this batch, default batch_size
     * @param bool $force also items already optimized
     * @param bool $dryRun only report the results, nothing is written
     * @throws GalleryOptimizerLockedException another batch of the gallery is running
     */
    public function optimizeBatch(
        Gallery $gallery,
        ?int    $afterId = null,
        ?int    $limit = null,
        bool    $force = false,
        bool    $dryRun = false,
    ): GalleryOptimizeBatchResult {
        $config = $this->getConfig();
        $limit ??= $config->batchSize;

        $lock = $this->lockFactory->createLock('gallery_optimizer_' . $gallery->getId(), self::LockTtl);
        if (!$lock->acquire()) {
            throw new GalleryOptimizerLockedException('Gallery optimization is already running.');
        }

        try {
            $repo = $this->getRepository();
            $items = $repo->findForOptimization($gallery, $afterId, $limit, $force);

            $results = [];
            $lastId = $afterId;
            foreach ($items as $item) {
                $results[$item->getId()] = $this->optimizeItem($item, $config, $dryRun);
                $lastId = $item->getId();
            }

            $pending = $repo->countForOptimization($gallery, $lastId, $force);

            return new GalleryOptimizeBatchResult($results, $lastId, $pending);
        } finally {
            $lock->release();
        }
    }

    private function optimizeItem(GalleryItem $item, ImageOptimizerConfig $config, bool $dryRun): ImageOptimizeResult
    {
        $path = $item->getPath();
        if ($path === null || $path === '') {
            return new ImageOptimizeResult(ImageOptimizeStatus::Failed, message: 'missing_path');
        }

        $source = tempnam(sys_get_temp_dir(), 'gallery-optimizer-src-');
        $target = tempnam(sys_get_temp_dir(), 'gallery-optimizer-dst-');
        try {
            if ($source === false || $target === false) {
                throw new RuntimeException('Unable to create a temporary file.');
            }

            $this->download($path, $source);
            $result = $this->imageOptimizer->optimize($source, $item->getExtension(), $target, $config);
            if ($dryRun) {
                return $result;
            }

            if ($result->status === ImageOptimizeStatus::Optimized) {
                $this->upload($target, $path);
                $item->setWidth($result->width);
                $item->setHeight($result->height);
                $item->setFilesize($result->sizeAfter);
            } elseif ($result->sizeBefore !== null && $item->getFilesize() === null) {
                $item->setFilesize($result->sizeBefore);
            }
            if ($result->status->isFinal()) {
                $item->setIsOptimized(true);
            }
            $this->entityManager->flush();

            return $result;
        } catch (Throwable $e) {
            $this->logger->error('Gallery optimizer: item ' . $item->getId() . ' failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return new ImageOptimizeResult(ImageOptimizeStatus::Failed, message: $e->getMessage());
        } finally {
            foreach ([$source, $target] as $file) {
                if (is_string($file) && is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * @throws FilesystemException
     */
    private function download(string $path, string $localPath): void
    {
        $stream = $this->galleryStorage->readStream($path);
        $handle = fopen($localPath, 'wb');
        try {
            if ($handle === false || stream_copy_to_stream($stream, $handle) === false) {
                throw new RuntimeException('Unable to download ' . $path);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * @throws FilesystemException
     */
    private function upload(string $localPath, string $path): void
    {
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read ' . $localPath);
        }
        try {
            // same options as Gallery::handleUpload()
            $this->galleryStorage->writeStream($path, $handle, [
                Config::OPTION_DIRECTORY_VISIBILITY => Visibility::PUBLIC,
            ]);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    private function getRepository(): GalleryItemRepository
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->entityManager->getRepository(GalleryItem::class);

        return $repo;
    }
}
