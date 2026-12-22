<?php

namespace Sovic\Cms\Gallery;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use Sovic\Cms\Entity\GalleryConfigurableModelInterface;
use Sovic\Cms\Entity\GalleryModelInterface;
use Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator;
use Symfony\Contracts\Service\Attribute\Required;

final class GalleryManager
{
    /**
     * @var string[] gallery names allowed besides the default (model-named) gallery
     */
    private array $galleries;

    private EntityManagerInterface $entityManager;

    private FilesystemOperator $filesystemOperator;

    private ?GalleryThumbGenerator $thumbGenerator = null;

    private string $modelName;
    private int $modelId;
    private ?GalleryConfigurableModelInterface $configurableModel = null;

    public function __construct(GalleryModelInterface $model)
    {
        $this->modelName = $model->getGalleryModelName();
        $this->modelId = (int) $model->getGalleryModelId();
        $this->galleries = $model->getGalleryNames();
        if ($model instanceof GalleryConfigurableModelInterface) {
            $this->configurableModel = $model;
        }
    }

    /**
     * Upload limits of the gallery, defaults when the model does not configure them.
     */
    public function getConfig(?string $galleryName = null): GalleryConfig
    {
        $galleryName = $this->validateGalleryName($galleryName);

        return $this->configurableModel?->getGalleryConfig($galleryName) ?? new GalleryConfig();
    }

    #[Required]
    public function setEntityManager(EntityManagerInterface $entityManager): void
    {
        $this->entityManager = $entityManager;
    }

    public function setFilesystemOperator(FilesystemOperator $filesystemOperator): void
    {
        $this->filesystemOperator = $filesystemOperator;
    }

    /**
     * Passed to the galleries, uploaded images get their thumbnail right away, see Gallery::setThumbGenerator().
     */
    public function setThumbGenerator(?GalleryThumbGenerator $thumbGenerator): void
    {
        $this->thumbGenerator = $thumbGenerator;
    }

    /**
     * Get a gallery, if it doesn't exist, create it.
     */
    public function loadGallery(?string $galleryName = null): Gallery
    {
        $galleryName = $this->validateGalleryName($galleryName);
        $gallery = $this->getGallery($galleryName);

        return $gallery ?? $this->createGallery($galleryName);
    }

    public function createGallery(?string $galleryName = null): Gallery
    {
        $galleryName = $this->validateGalleryName($galleryName);

        $entity = new \Sovic\Cms\Entity\Gallery();
        $entity->setModel($this->modelName);
        $entity->setModelId($this->modelId);
        $entity->setName($galleryName);
        $entity->setCreateDate(new DateTimeImmutable());
        $entity->setIsDownloadEnabled(false);

        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        $gallery = new Gallery($entity);
        $this->initGallery($gallery);

        return $gallery;
    }

    public function getGallery(?string $galleryName = null): ?Gallery
    {
        $galleryName = $this->validateGalleryName($galleryName);
        $repo = $this->entityManager->getRepository(\Sovic\Cms\Entity\Gallery::class);
        $entity = $repo->findOneBy(
            [
                'model' => $this->modelName,
                'modelId' => $this->modelId,
                'name' => $galleryName,
            ]
        );
        if ($entity === null) {
            return null;
        }

        $gallery = new Gallery($entity);
        $this->initGallery($gallery);

        return $gallery;
    }

    public function getGalleries(): array
    {
        $repo = $this->entityManager->getRepository(\Sovic\Cms\Entity\Gallery::class);
        $entities = $repo->findBy(
            [
                'model' => $this->modelName,
                'modelId' => $this->modelId,
            ]
        );
        $galleries = [];
        foreach ($entities as $entity) {
            $gallery = new Gallery($entity);
            $this->initGallery($gallery);
            $galleries[] = $gallery;
        }

        return $galleries;
    }

    private function initGallery(Gallery $gallery): void
    {
        $gallery->setEntityManager($this->entityManager);
        if (isset($this->filesystemOperator)) {
            $gallery->setFilesystemOperator($this->filesystemOperator);
        }
        $gallery->setThumbGenerator($this->thumbGenerator);
    }

    private function validateGalleryName(?string $galleryName): string
    {
        if ($galleryName === null || $galleryName === $this->modelName) {
            $galleryName = $this->modelName;
        } else if (!in_array($galleryName, $this->galleries, true)) {
            $errorMessage = 'invalid gallery name [' . implode('|', [$this->modelName, ...$this->galleries]) . ']';
            throw new InvalidArgumentException($errorMessage);
        }

        return $galleryName;
    }
}
