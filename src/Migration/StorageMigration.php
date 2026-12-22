<?php

namespace Sovic\Cms\Migration;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Visibility;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\ImageSizeId;
use Sovic\Cms\Repository\GalleryItemRepository;

class StorageMigration extends AbstractMigration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FilesystemOperator     $galleryStorage,
    ) {
    }

    /**
     * @param array $options example
     * [
     *   'gallery' => Gallery|null, // move only selected gallery
     *   'variants' => ['full', 'thumb', 'small', 'hp', 'big', 'cms', 'post', 'cms_block'], // old variants
     *   'limit' => 10, // limit of galleries to move
     * ]
     * @throws FilesystemException
     */
    public function migrate(array $options = []): void
    {
        if (empty($options['variants'])) {
            $options['variants'] = ['full', 'thumb', 'small', 'hp', 'big', 'cms'];
        }
        if (empty($options['limit'])) {
            $options['limit'] = 100;
        }

        if (!empty($options['gallery'])) {
            if (!$options['gallery'] instanceof \Sovic\Cms\Gallery\Gallery) {
                throw new InvalidArgumentException('Gallery must be instance of ' . Gallery::class);
            }
            $galleries = [$options['gallery']->getEntity()];
        } else {
            /** @var Gallery[] $galleries */
            $galleries = $this->entityManager->getRepository(Gallery::class)->findBy(
                [
                    'isProcessed' => false,
                ],
                [
                    'id' => 'ASC',
                ],
                $options['limit'],
            );
        }

        $filesystem = $this->galleryStorage;
        /** @var GalleryItemRepository $galleryItemRepo */
        $galleryItemRepo = $this->entityManager->getRepository(GalleryItem::class);

        foreach ($galleries as $entity) {
            $gallery = new \Sovic\Cms\Gallery\Gallery($entity);
            $gallery->setEntityManager($this->entityManager);

            $newStoragePath = $gallery->getGalleryStoragePath();
            $filesystem->createDirectory($newStoragePath, [
                Config::OPTION_DIRECTORY_VISIBILITY => Visibility::PUBLIC,
            ]);

            $items = $galleryItemRepo->findByGallery($entity);
            foreach ($items as $item) {
                // skip already moved items
                if ($item->getPath() !== null) {
                    continue;
                }

                $dirUrl = '/' . $item->getModel() . '/' . sprintf('%04d', $item->getId() / 100);
                $paths = [];
                foreach ($options['variants'] as $variant) {
                    $paths[$variant] = self::getLegacyPath($item, $dirUrl, $variant);
                }
                foreach ($paths as $path) {
                    if ($filesystem->fileExists($path)) {
                        $newPath = $newStoragePath . '/' . basename($path);
                        $filesystem->move($path, $newPath);
                    }
                }

                $originalPath = self::getLegacyPath($item, $dirUrl, ImageSizeId::Full->value);
                $item->setPath($newStoragePath . '/' . basename($originalPath));
                $this->entityManager->persist($item);
            }

            $entity->setIsProcessed(true);
            $this->entityManager->persist($entity);
        }

        $this->entityManager->flush();
    }

    /**
     * Path of a file in the legacy storage: <dir>/<id>.<ext> (full), <dir>/<id>_<variant>.<ext> (other variants).
     */
    public static function getLegacyPath(GalleryItem $item, string $dirUrl, string $variant): string
    {
        if ($variant === ImageSizeId::Full->value) {
            return $dirUrl . '/' . $item->getId() . '.' . $item->getExtension();
        }

        return $dirUrl . '/' . $item->getId() . '_' . $variant . '.' . $item->getExtension();
    }
}
