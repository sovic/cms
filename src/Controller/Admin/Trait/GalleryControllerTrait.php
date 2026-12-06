<?php

namespace Sovic\Cms\Controller\Admin\Trait;

use Sovic\Cms\Gallery\GalleryManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\Attribute\Required;

trait GalleryControllerTrait
{
    protected int $galleryUploadMaxFiles = 25;

    #[Required]
    public function setGalleryUploadMaxFiles(
        #[Autowire('%gallery_upload_max_files%')] int $galleryUploadMaxFiles,
    ): void {
        $this->galleryUploadMaxFiles = $galleryUploadMaxFiles;
    }

    /**
     * Assigns template variables:
     *  - galleries: array<string, array{is_download_enabled: bool, items: array<int, array<string, mixed>>, limits: array<string, mixed>, upload_max_files: int}>
     *      keyed by gallery name, items are GalleryItemResultSet::toArray() rows enriched with 'is_cover',
     *      limits are GalleryConfig::toArray() of the gallery
     *  - gallery_item_count: int
     */
    protected function assignGalleries(object $model, array $names, ?string $baseUrl = null): void
    {
        $galleries = [];
        $galleryItemCount = 0;
        /** @var GalleryManager $galleryManager */
        $galleryManager = $model->getGalleryManager();

        foreach ($names as $galleryName) {
            $config = $galleryManager->getConfig($galleryName);
            // files uploaded at once, never more than the gallery can hold
            $uploadMaxFiles = $config->maxFiles !== null
                ? min($this->galleryUploadMaxFiles, $config->maxFiles)
                : $this->galleryUploadMaxFiles;

            $gallery = $galleryManager->getGallery($galleryName);
            if ($gallery === null) {
                $galleries[$galleryName] = [
                    // matches GalleryManager::createGallery() defaults
                    'is_download_enabled' => false,
                    'items' => [],
                    'limits' => $config->toArray(),
                    'upload_max_files' => $uploadMaxFiles,
                ];
                continue;
            }
            $resultSet = $gallery->getItemsResultSet();
            if ($baseUrl) {
                $resultSet->setBaseUrl($baseUrl);
            }

            $items = $resultSet->toArray();
            $cover = $gallery->getCoverImage();
            $coverId = $cover ? $cover['id'] : null;
            foreach ($items as &$item) {
                $item['is_cover'] = ($item['id'] === $coverId);
            }
            unset($item);
            $galleries[$galleryName] = [
                'is_download_enabled' => $gallery->getEntity()->isDownloadEnabled(),
                'items' => $items,
                'limits' => $config->toArray(),
                'upload_max_files' => $uploadMaxFiles,
            ];
            $galleryItemCount += count($items);
        }

        $this->assign('galleries', $galleries);
        $this->assign('gallery_item_count', $galleryItemCount);
    }
}
