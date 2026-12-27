<?php

namespace Sovic\Cms\Gallery\Thumb;

use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Config;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Visibility;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\GalleryUtils;
use Sovic\Cms\Repository\GalleryItemRepository;
use Symfony\Component\Lock\LockFactory;
use Throwable;

/**
 * Thumbnails of gallery items in the storage, see ThumbGenerator. The thumbnail is stored next to the file,
 * GalleryUtils::getThumbPath() (123.jpg → 123_thumb.jpg), the item gets is_thumb_generated.
 */
final class GalleryThumbGenerator
{
    private const int LockTtl = 600;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FilesystemOperator     $galleryStorage,
        private readonly ThumbGenerator         $thumbGenerator,
        private readonly LockFactory            $lockFactory,
        private readonly LoggerInterface        $logger,
    ) {
    }

    public function getConfig(): ThumbConfig
    {
        return $this->thumbGenerator->getConfig();
    }

    public function isEnabledOnUpload(): bool
    {
        return $this->getConfig()->enabled;
    }

    /**
     * Generates (or replaces) the thumbnail of the item and flushes it. Errors are logged, never thrown.
     *
     * @param string|null $localSourcePath local copy of the file (upload), otherwise downloaded from the storage
     * @return string|null error message, null when generated
     */
    public function generateForItem(GalleryItem $item, ?string $localSourcePath = null): ?string
    {
        $path = $item->getPath();
        if ($path === null || $path === '') {
            return 'missing_path';
        }
        if (!ThumbGenerator::isSupportedExtension($item->getExtension())) {
            return 'unsupported_extension';
        }

        $source = null;
        $target = tempnam(sys_get_temp_dir(), 'gallery-thumb-');
        try {
            if ($target === false) {
                throw new RuntimeException('Unable to create a temporary file.');
            }
            if ($localSourcePath === null) {
                $source = tempnam(sys_get_temp_dir(), 'gallery-thumb-src-');
                if ($source === false) {
                    throw new RuntimeException('Unable to create a temporary file.');
                }
                $this->download($path, $source);
                $localSourcePath = $source;
            }

            $this->thumbGenerator->generate($localSourcePath, $item->getExtension(), $target);
            $this->upload($target, GalleryUtils::getThumbPath($path));

            $item->setIsThumbGenerated(true);
            $this->entityManager->flush();

            return null;
        } catch (Throwable $e) {
            $this->logger->error('Gallery thumbnail: item ' . $item->getId() . ' failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return $e->getMessage() ?: 'failed';
        } finally {
            foreach ([$source, $target] as $file) {
                if (is_string($file) && is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * Regenerates the thumbnails of all gallery images, one batch ordered by id after the cursor.
     *
     * @param int|null $afterId cursor, last_id of the previous batch
     * @param int|null $limit items in this batch, default batch_size
     * @throws GalleryThumbLockedException another batch of the gallery is running
     */
    public function regenerateBatch(Gallery $gallery, ?int $afterId = null, ?int $limit = null): GalleryThumbBatchResult
    {
        $limit ??= $this->getConfig()->batchSize;

        $lock = $this->lockFactory->createLock('gallery_thumbs_' . $gallery->getId(), self::LockTtl);
        if (!$lock->acquire()) {
            throw new GalleryThumbLockedException('Gallery thumbnails are already being generated.');
        }

        try {
            $repo = $this->getRepository();
            $items = $repo->findForThumbRegeneration($gallery, $afterId, $limit);

            $results = [];
            $lastId = $afterId;
            foreach ($items as $item) {
                $results[$item->getId()] = $this->generateForItem($item);
                $lastId = $item->getId();
            }

            return new GalleryThumbBatchResult($results, $lastId, $repo->countForThumbRegeneration($gallery, $lastId));
        } finally {
            $lock->release();
        }
    }

    /**
     * Images of the gallery, for the admin confirmation.
     */
    public function countImages(Gallery $gallery): int
    {
        return $this->getRepository()->countForThumbRegeneration($gallery);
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
