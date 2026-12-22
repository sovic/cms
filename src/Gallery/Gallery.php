<?php

namespace Sovic\Cms\Gallery;

use DateTimeImmutable;
use Imagick;
use ImagickException;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Visibility;
use Sovic\Cms\Entity\Gallery as GalleryEntity;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator;
use Sovic\Cms\Repository\GalleryItemRepository;
use Sovic\Common\Model\AbstractEntityModel;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipStream\CompressionMethod;
use ZipStream\Exception\OverflowException;
use ZipStream\ZipStream;

/**
 * @property GalleryEntity $entity
 * @method GalleryEntity getEntity()
 */
class Gallery extends AbstractEntityModel
{
    private FilesystemOperator $filesystemOperator;

    private ?GalleryThumbGenerator $thumbGenerator = null;

    public function __construct(GalleryEntity $entity)
    {
        $this->setEntity($entity);
    }

    public function setFilesystemOperator(FilesystemOperator $filesystemOperator): void
    {
        $this->filesystemOperator = $filesystemOperator;
    }

    /**
     * Uploaded images get their thumbnail right away (when sovic_cms.gallery.thumb.enabled), without it, they are
     * left to the gallery:generate-thumbs command.
     */
    public function setThumbGenerator(?GalleryThumbGenerator $thumbGenerator): void
    {
        $this->thumbGenerator = $thumbGenerator;
    }

    public function getCoverImage(): ?array
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $cover = $repo->findGalleryCoverImage($this->getEntity());
        if (!$cover) {
            return null;
        }

        return (new GalleryItemResultSet([$cover]))->toArray()[0];
    }

    public function getGalleryStoragePath(): string
    {
        /** @noinspection SpellCheckingInspection */
        $hash = md5($this->getEntity()->getId() . 'T3zmR34Swh4FZAA'); // TODO config salt
        $path = str_split(substr($hash, 0, 6));
        $path[] = $hash;

        return implode(DIRECTORY_SEPARATOR, $path);
    }

    public function getHeroImage(): ?array
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $hero = $repo->findGalleryHeroImage($this->getEntity());
        if (!$hero) {
            return null;
        }

        return (new GalleryItemResultSet([$hero]))->toArray()[0];
    }

    public function getId(): int
    {
        return $this->getEntity()->getId();
    }

    public function getItemsCount(): int
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);

        return $repo->countByGallery($this->getEntity());
    }

    public function getItems(?int $offset = null, ?int $limit = null): array
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $items = $repo->findByGallery($this->getEntity(), $offset, $limit);

        return (new GalleryItemResultSet($items))->toArray();
    }

    public function getItemsResultSet(?int $offset = null, ?int $limit = null): GalleryItemResultSet
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $items = $repo->findByGallery($this->getEntity(), $offset, $limit);

        return (new GalleryItemResultSet($items));
    }
//
//    public function getVideo(): ?array
//    {
////        $expr = $this->entityManager->getExpressionBuilder();
////        $qb = $this->initQueryBuilder('video');
////        $qb->andWhere(
////            $qb->expr()->orX(
////                $expr->isNotNull('gi.name'),
////                $expr->isNotNull('gi.description')
////            )
////        );
////        $qb->orderBy('gi.sequence', 'ASC');
////        /** @var GalleryItem $item */
////        $items = $qb->getQuery()->getResult();
////        if (count($items) <= 0) {
////            return null;
////        }
////        $item = $items[0];
////        if ($item->getDescription() && Text::isUrl($item->getDescription())) {
////            $url = $item->getDescription();
////        } elseif ($item->getName() || $item->getDescription()) {
////            $filename = $item->getName() ?: $item->getDescription();
////            $url = '/dl/' . $item->getId() . '/' . $filename . '.' . $item->getExtension();
////        } else {
////            return null;
////        }
////
////        return [
////            'url' => $url,
////        ];
//
//        return null;
//    }
//
//    public function getDocs(): array
//    {
////        $expr = $this->entityManager->getExpressionBuilder();
////        $qb = $this->initQueryBuilder('reading');
////        $qb->andWhere(
////            $qb->expr()->orX(
////                $expr->isNotNull('gi.name'),
////                $expr->isNotNull('gi.description')
////            )
////        );
////        $qb->orderBy('gi.sequence', 'ASC');
////        $items = $qb->getQuery()->getResult();
////        $result = [];
////        /** @var GalleryItem $item */
////        foreach ($items as $item) {
////            $description = $item->getDescription();
////            if ($description && Text::isUrl($description)) {
////                $name = File::publicFileName(basename($item->getExtension()));
////                $url = $item->getDescription();
////            } elseif ($description || $item->getName()) {
////                $filename = !empty($item->getName()) ? $item->getName() : $description;
////                $name = File::publicFileName($filename, $item->getExtension());
////                $url = '/dl/' . $item->getId() . '/' . $filename . '.' . $item->getExtension();
////            } else {
////                continue;
////            }
////
////            $result[] = [
////                'name' => $name,
////                'url' => $url,
////            ];
////        }
////
////        return $result;
//        return [];
//    }
//
//    public function getDownloads(): array
//    {
////        $qb = $this->initQueryBuilder('downloads');
////        $qb->orderBy('gi.sequence', 'ASC');
////        $items = $qb->getQuery()->getResult();
////
////        $results = [];
////        /** @var GalleryItem $item */
////        foreach ($items as $item) {
////            $mediaPaths = GalleryHelper::getMediaPaths($item, $this->baseUrl, [GalleryHelper::SIZE_FULL]);
////            $result = [
////                'name' => File::publicFileName($item->getName(), $item->getExtension()),
////                'filename' => $item->getName() . '.' . $item->getExtension(),
////                'url' => $mediaPaths[GalleryHelper::SIZE_FULL],
////            ];
////            $results[] = $result;
////        }
////
////        return $results;
//        return [];
//    }


    public function setCoverImage(GalleryItem $item): void
    {
        $item->setIsCover(true);
        $this->getEntityManager()->persist($item);
        $this->getEntityManager()->flush();
    }

    public function setDefaultCoverImage(): void
    {
        /** @var GalleryItemRepository $galleryItemRepo */
        $galleryItemRepo = $this->getEntityManager()->getRepository(GalleryItem::class);

        $items = $galleryItemRepo->findBy([
            'galleryId' => $this->getId(),
            'isCover' => true,
        ]);
        if (count($items) === 0) {
            $defaultCover = $galleryItemRepo->findOneBy(
                [
                    'galleryId' => $this->getId(),
                    'extension' => 'jpg',
                ],
                [
                    'width' => 'DESC', // widest first
                    'id' => 'ASC',
                ]
            );
            if ($defaultCover) {
                $this->setCoverImage($defaultCover);
            }
        }
    }

    /**
     * @param string $path
     * @return GalleryItem[]
     * @throws FilesystemException
     * @throws ImagickException
     */
    public function uploadPath(string $path): array
    {
        $uploadedItems = [];
        if (is_file($path)) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $filename = pathinfo($path, PATHINFO_FILENAME);
            $uploadedItems[] = $this->handleUpload($path, $extension, $filename);
        }
        if (is_dir($path)) {
            $files = array_diff(scandir($path), ['.', '..']);
            foreach ($files as $file) {
                $filePath = $path . DIRECTORY_SEPARATOR . $file;
                $extension = pathinfo($filePath, PATHINFO_EXTENSION);
                $filename = pathinfo($filePath, PATHINFO_FILENAME);
                $uploadedItems[] = $this->handleUpload($filePath, $extension, $filename);
            }
        }

        return $uploadedItems;
    }

    /**
     * @param int|null $position 0-based position in the gallery (order of the files in the uploader, uploads finish
     *                           in any order), null = after the last item
     * @throws FilesystemException
     * @throws ImagickException
     */
    public function uploadFile(UploadedFile $file, ?int $position = null): GalleryItem
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        return $this->handleUpload($file->getPathname(), $extension, $filename, $position);
    }

    /**
     * @throws ImagickException
     * @throws FilesystemException
     */
    private function handleUpload(string $path, string $extension, string $filename, ?int $position = null): GalleryItem
    {
        if (!file_exists($path)) {
            throw new InvalidArgumentException('invalid path');
        }

        $item = new GalleryItem();
        $item->setGallery($this->getEntity());
        $item->setExtension($extension);
        $item->setName($filename);
        $item->setFilesize(filesize($path) ?: null);
        $item->setModel($this->getEntity()->getModel());
        $item->setModelId($this->getEntity()->getModelId());

        // image processing
        $isImage = GalleryUtils::isImageExtension($extension);
        if ($isImage) {
            $image = new Imagick($path);
            $width = $image->getImageWidth();
            $height = $image->getImageHeight();
            $item->setWidth($width);
            $item->setHeight($height);
        }

        // 1-based like count + 1, items with the same sequence are ordered by id
        $item->setSequence(($position ?? $this->getItemsCount()) + 1);
        $item->setCreateDate(new DateTimeImmutable());
        $item->setIsTemp(true);
        if ($isImage && $this->getCoverImage() === null) {
            $item->setIsCover(true);
        }

        $em = $this->getEntityManager();
        $em->persist($item);
        $em->flush();

        $fileSystemFilename = $item->getId() . ($extension ? '.' . $extension : '');
        $storagePath = $this->getGalleryStoragePath();
        $fileSystemPath = $storagePath . DIRECTORY_SEPARATOR . $fileSystemFilename;

        // writeStream() creates missing parent directories with the given visibility. Do not call
        // createDirectory() first: on an existing directory it calls chmod(), which fails when the
        // directory is owned by another user (e.g. created over SFTP vs. by the web server).
        $filesystem = $this->filesystemOperator;
        $source = fopen($path, 'rb');
        try {
            $filesystem->writeStream($fileSystemPath, $source, [
                Config::OPTION_DIRECTORY_VISIBILITY => Visibility::PUBLIC,
            ]);
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }

        $item->setPath($fileSystemPath);
        $item->setIsTemp(false);
        $em->persist($item);
        $em->flush();

        // from the local file, no download; a failure is logged and leaves the item to gallery:generate-thumbs
        if ($isImage && $this->thumbGenerator?->isEnabledOnUpload()) {
            $this->thumbGenerator->generateForItem($item, $path);
        }

        return $item;
    }

    /**
     * Writes the gallery ZIP archive into the given stream (e.g. php://output).
     * Items are streamed one by one from the filesystem, so memory usage stays constant
     * regardless of gallery size.
     *
     * @param resource $outputStream
     * @throws FilesystemException|OverflowException
     */
    public function writeZipArchive($outputStream): void
    {
        if (!$this->getEntity()->isDownloadEnabled()) {
            throw new InvalidArgumentException('Download is not enabled');
        }

        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $items = $repo->findByGallery($this->getEntity());

        $zip = new ZipStream(
            outputStream: $outputStream,
            // images/videos are already compressed, deflate only burns CPU
            defaultCompressionMethod: CompressionMethod::STORE,
            sendHttpHeaders: false,
        );

        $usedNames = [];
        foreach ($items as $item) {
            $stream = $this->filesystemOperator->readStream($item->getPath());
            try {
                $zip->addFileFromStream(
                    fileName: $this->getUniqueZipEntryName($item, $usedNames),
                    stream: $stream,
                );
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $zip->finish();
    }

    /**
     * Creates the ZIP archive as a file, prefer writeZipArchive() for HTTP downloads.
     *
     * @throws FilesystemException|OverflowException
     */
    public function createZipArchive(?string $zipPath = null): string
    {
        if (!$zipPath) {
            $tempPath = tempnam(sys_get_temp_dir(), 'gallery');
            if (false === $tempPath) {
                throw new RuntimeException('Unable to create a temporary file for the ZIP archive.');
            }
            $zipPath = $tempPath;
        }
        $handle = fopen($zipPath, 'wb');
        if (false === $handle) {
            throw new RuntimeException('Unable to open ZIP archive for writing: ' . $zipPath);
        }

        try {
            $this->writeZipArchive($handle);
        } finally {
            fclose($handle);
        }

        return $zipPath;
    }

    /**
     * @param array<string, true> $usedNames
     */
    private function getUniqueZipEntryName(GalleryItem $item, array &$usedNames): string
    {
        $extension = $item->getExtension();
        $suffix = $extension ? '.' . $extension : '';
        $baseName = $item->getName() ?: (string) $item->getId();

        $name = $baseName . $suffix;
        for ($i = 2; isset($usedNames[mb_strtolower($name)]); $i++) {
            $name = $baseName . ' (' . $i . ')' . $suffix;
        }
        $usedNames[mb_strtolower($name)] = true;

        return $name;
    }

    /**
     * @throws FilesystemException
     */
    public function delete(): void
    {
        $filesystem = $this->filesystemOperator;
        $filesystem->delete($this->getGalleryStoragePath());

        $em = $this->getEntityManager();
        $em->remove($this->getEntity());
        $em->flush();
    }

    /**
     * @throws FilesystemException
     */
    public function deleteItem(int $id): void
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->getEntityManager()->getRepository(GalleryItem::class);
        $item = $repo->findOneBy([
            'id' => $id,
            'model' => $this->getEntity()->getModel(),
            'modelId' => $this->getEntity()->getModelId(),
        ]);
        if (!$item) {
            // BC, remove after migration scripts added
            $item = $repo->find($id);
            if (!$item) {
                return;
            }
        }

        $filesystem = $this->filesystemOperator;
        $filesystem->delete($item->getPath());
        if ($item->isThumbGenerated() && $item->getPath()) {
            try {
                $filesystem->delete(GalleryUtils::getThumbPath($item->getPath()));
            } catch (FilesystemException) {
                // already gone (SFTP throws for a missing file), the item is deleted anyway
            }
        }

        $em = $this->getEntityManager();
        $em->remove($item);
        $em->flush();
    }
}
