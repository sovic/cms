<?php

namespace Sovic\Cms\Controller\Admin\Api\Web;

use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Sovic\Cms\Controller\Admin\AdminBaseController;
use Sovic\Common\Controller\Trait\JsonRequestTrait;
use Sovic\Common\Controller\Trait\JsonResponseTrait;
use Sovic\Cms\Entity\Gallery as GalleryEntity;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\Gallery;
use Sovic\Cms\Gallery\GalleryFactory;
use Sovic\Cms\Gallery\GalleryManager;
use Sovic\Cms\Gallery\GalleryModelResolver;
use Sovic\Cms\Gallery\Optimizer\GalleryOptimizer;
use Sovic\Cms\Gallery\Optimizer\GalleryOptimizerLockedException;
use Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator;
use Sovic\Cms\Gallery\Thumb\GalleryThumbLockedException;
use Sovic\Cms\Repository\GalleryItemRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class GalleryController extends AdminBaseController
{
    use JsonRequestTrait;
    use JsonResponseTrait;

    private const array ToggleableFields = [
        'is_download_enabled',
    ];

    private function loadItem(string $model, int $modelId, int $itemId): ?GalleryItem
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->entityManager->getRepository(GalleryItem::class);

        return $repo->findOneBy([
            'id' => $itemId,
            'model' => $model,
            'modelId' => $modelId,
        ]);
    }

    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/toggle-state',
        name: 'admin:api:gallery:toggle-state',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'galleryName' => '[a-z-]+'],
        methods: ['POST'],
    )]
    public function toggleState(
        string               $model,
        int                  $modelId,
        string               $galleryName,
        Request              $request,
        GalleryModelResolver $galleryModelResolver,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = $this->getRequestData($request);
        $field = $data['field'] ?? null;
        if (!in_array($field, self::ToggleableFields, true)) {
            $this->addError('invalid_field');

            return $this->sendFail();
        }

        $galleryModel = $galleryModelResolver->resolve($model, $modelId);
        if ($galleryModel === null) {
            $this->data['message'] = 'model not found';

            return $this->sendFail(404);
        }

        $manager = new GalleryManager($galleryModel);
        $manager->setEntityManager($this->entityManager);
        try {
            $gallery = $manager->loadGallery($galleryName);
        } catch (InvalidArgumentException $e) {
            $this->data['message'] = $e->getMessage();

            return $this->sendFail();
        }

        $state = (bool) ($data['state'] ?? false);
        $entity = $gallery->getEntity();

        if ($field === 'is_download_enabled') {
            $entity->setIsDownloadEnabled($state);
            $this->entityManager->flush();

            $this->data['value'] = $entity->isDownloadEnabled();

            return $this->sendSuccess();
        }

        return $this->sendFail();
    }

    /**
     * Images of a gallery for the TinyMCE image dialog (image_list option), plain JSON array of {title, value}.
     * Values are absolute URLs (base_public_url origin, or the current request), so they work in emails too.
     * Does not create the gallery.
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/image-list',
        name: 'admin:api:gallery:image-list',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'galleryName' => '[a-z-]+'],
        methods: ['GET'],
    )]
    public function imageList(
        string               $model,
        int                  $modelId,
        string               $galleryName,
        GalleryModelResolver $galleryModelResolver,
        Request              $request,
        #[Autowire('%base_gallery_url%')]
        string               $baseGalleryUrl,
        #[Autowire('%base_public_url%')]
        string               $basePublicUrl,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $galleryModel = $galleryModelResolver->resolve($model, $modelId);
        if ($galleryModel === null) {
            return new JsonResponse([], 404);
        }

        $manager = new GalleryManager($galleryModel);
        $manager->setEntityManager($this->entityManager);
        try {
            $gallery = $manager->getGallery($galleryName);
        } catch (InvalidArgumentException) {
            return new JsonResponse([], 400);
        }
        if ($gallery === null) {
            return new JsonResponse([]);
        }

        $resultSet = $gallery->getItemsResultSet();
        $resultSet->setBaseUrl($baseGalleryUrl);

        // origin for root-relative URLs (base_gallery_url /gallery)
        $parts = parse_url($basePublicUrl);
        $origin = isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : $request->getSchemeAndHttpHost();

        $images = [];
        foreach ($resultSet->toArray() as $item) {
            if (!$item['is_image']) {
                continue;
            }
            $images[] = [
                'title' => $item['name'] . ($item['extension'] ? '.' . $item['extension'] : ''),
                'value' => str_starts_with($item['full'], '/') && !str_starts_with($item['full'], '//')
                    ? $origin . $item['full']
                    : $item['full'],
            ];
        }

        return new JsonResponse($images);
    }

    /**
     * Images waiting for optimization and the installed tools, shown in the confirmation before the run.
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/optimize/status',
        name: 'admin:api:gallery:optimize-status',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'galleryName' => '[a-z-]+'],
        methods: ['GET'],
    )]
    public function optimizeStatus(
        string               $model,
        int                  $modelId,
        string               $galleryName,
        GalleryModelResolver $galleryModelResolver,
        GalleryOptimizer     $galleryOptimizer,
        TranslatorInterface  $t,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $gallery = $this->findGallery($model, $modelId, $galleryName, $galleryModelResolver, $t);
        if ($gallery instanceof JsonResponse) {
            return $gallery;
        }

        $config = $galleryOptimizer->getConfig();
        $this->data['pending'] = $gallery !== null ? $galleryOptimizer->countPending($gallery->getEntity()) : 0;
        $this->data['tools'] = $galleryOptimizer->getAvailableTools();
        $this->data['keep_exif'] = $config->keepExif;
        $this->data['max_width'] = $config->maxWidth;
        $this->data['max_height'] = $config->maxHeight;

        return $this->sendSuccess();
    }

    /**
     * Optimizes one batch of images (overwrites the originals), the client repeats it with after_id = last_id
     * until pending is 0.
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/optimize',
        name: 'admin:api:gallery:optimize',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'galleryName' => '[a-z-]+'],
        methods: ['POST'],
    )]
    public function optimize(
        string               $model,
        int                  $modelId,
        string               $galleryName,
        Request              $request,
        GalleryModelResolver $galleryModelResolver,
        GalleryOptimizer     $galleryOptimizer,
        TranslatorInterface  $t,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = $this->getRequestData($request);
        $afterId = $data['after_id'] ?? null;
        if ($afterId !== null && (!is_int($afterId) || $afterId < 0)) {
            $this->data['message'] = $t->trans('api.invalid_after_id', domain: 'gallery');

            return $this->sendFail();
        }

        $gallery = $this->findGallery($model, $modelId, $galleryName, $galleryModelResolver, $t);
        if ($gallery instanceof JsonResponse) {
            return $gallery;
        }
        if ($gallery === null) {
            $this->data['message'] = $t->trans('api.not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        // a batch downloads, processes and uploads several large images
        set_time_limit(300);

        try {
            $result = $galleryOptimizer->optimizeBatch($gallery->getEntity(), $afterId);
        } catch (GalleryOptimizerLockedException) {
            $this->data['message'] = $t->trans('api.optimize_running', domain: 'gallery');

            return $this->sendFail(409);
        }

        foreach ($result->toArray() as $key => $value) {
            $this->data[$key] = $value;
        }

        return $this->sendSuccess();
    }

    /**
     * Regenerates the thumbnails of one batch of images, the client repeats it with after_id = last_id
     * until pending is 0.
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/thumbs',
        name: 'admin:api:gallery:thumbs',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'galleryName' => '[a-z-]+'],
        methods: ['POST'],
    )]
    public function regenerateThumbs(
        string                $model,
        int                   $modelId,
        string                $galleryName,
        Request               $request,
        GalleryModelResolver  $galleryModelResolver,
        GalleryThumbGenerator $galleryThumbGenerator,
        TranslatorInterface   $t,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = $this->getRequestData($request);
        $afterId = $data['after_id'] ?? null;
        if ($afterId !== null && (!is_int($afterId) || $afterId < 0)) {
            $this->data['message'] = $t->trans('api.invalid_after_id', domain: 'gallery');

            return $this->sendFail();
        }

        $gallery = $this->findGallery($model, $modelId, $galleryName, $galleryModelResolver, $t);
        if ($gallery instanceof JsonResponse) {
            return $gallery;
        }
        if ($gallery === null) {
            $this->data['message'] = $t->trans('api.not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        // a batch downloads, resizes and uploads several large images
        set_time_limit(300);

        try {
            $result = $galleryThumbGenerator->regenerateBatch($gallery->getEntity(), $afterId);
        } catch (GalleryThumbLockedException) {
            $this->data['message'] = $t->trans('api.thumbs_running', domain: 'gallery');

            return $this->sendFail(409);
        }

        foreach ($result->toArray() as $key => $value) {
            $this->data[$key] = $value;
        }

        return $this->sendSuccess();
    }

    /**
     * Existing gallery (null when not created yet), or an error response.
     */
    private function findGallery(
        string               $model,
        int                  $modelId,
        string               $galleryName,
        GalleryModelResolver $galleryModelResolver,
        TranslatorInterface  $t,
    ): Gallery|JsonResponse|null {
        $galleryModel = $galleryModelResolver->resolve($model, $modelId);
        if ($galleryModel === null) {
            $this->data['message'] = $t->trans('api.not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $manager = new GalleryManager($galleryModel);
        $manager->setEntityManager($this->entityManager);
        try {
            return $manager->getGallery($galleryName);
        } catch (InvalidArgumentException $e) {
            $this->data['message'] = $e->getMessage();

            return $this->sendFail();
        }
    }

    /**
     * @throws FilesystemException
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/item/{itemId}/delete',
        name: 'admin:api:gallery:item:delete',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'itemId' => '\d+'],
        methods: ['POST'],
    )]
    public function deleteGalleryItem(
        string              $model,
        int                 $modelId,
        int                 $itemId,
        GalleryFactory      $galleryFactory,
        FilesystemOperator  $galleryStorage,
        TranslatorInterface $t,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $item = $this->loadItem($model, $modelId, $itemId);
        if ($item === null) {
            $this->data['message'] = $t->trans('api.item_not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $gallery = $galleryFactory->loadByGalleryItemId($itemId);
        if ($gallery === null) {
            $this->data['message'] = $t->trans('api.not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $gallery->setFilesystemOperator($galleryStorage);
        $gallery->deleteItem($itemId);

        return $this->sendSuccess();
    }

    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/item/{itemId}/set-cover',
        name: 'admin:api:gallery:item:set-cover',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'itemId' => '\d+'],
        methods: ['POST'],
    )]
    public function setGalleryItemCover(string $model, int $modelId, int $itemId): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        /** @var GalleryItemRepository $repo */
        $repo = $this->entityManager->getRepository(GalleryItem::class);

        $item = $this->loadItem($model, $modelId, $itemId);
        if ($item === null) {
            $this->data['message'] = 'Gallery item not found.';

            return $this->sendFail(404);
        }

        $existingCovers = $repo->findBy([
            'galleryId' => $item->getGalleryId(),
            'isCover' => true,
        ]);
        foreach ($existingCovers as $cover) {
            $cover->setIsCover(false);
            $this->entityManager->persist($cover);
        }

        $item->setIsCover(true);
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return $this->sendSuccess();
    }

    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/item/{itemId}/move-left',
        name: 'admin:api:gallery:item:move-left',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'itemId' => '\d+'],
        methods: ['POST'],
    )]
    public function moveGalleryItemLeft(string $model, int $modelId, int $itemId, TranslatorInterface $t): JsonResponse
    {
        return $this->moveGalleryItem($model, $modelId, $itemId, $t, direction: -1);
    }

    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/item/{itemId}/move-right',
        name: 'admin:api:gallery:item:move-right',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'itemId' => '\d+'],
        methods: ['POST'],
    )]
    public function moveGalleryItemRight(string $model, int $modelId, int $itemId, TranslatorInterface $t): JsonResponse
    {
        return $this->moveGalleryItem($model, $modelId, $itemId, $t, direction: 1);
    }

    /**
     * Moves the item to the given 0-based position (drag & drop), the other items shift.
     */
    #[Route(
        '/admin/api/{model}/{modelId}/gallery/{galleryName}/item/{itemId}/move-to',
        name: 'admin:api:gallery:item:move-to',
        requirements: ['model' => '[a-z-]+', 'modelId' => '\d+', 'itemId' => '\d+'],
        methods: ['POST'],
    )]
    public function moveGalleryItemTo(
        string              $model,
        int                 $modelId,
        int                 $itemId,
        Request             $request,
        TranslatorInterface $t,
    ): JsonResponse {
        $data = $this->getRequestData($request);
        $position = $data['position'] ?? null;
        if (!is_int($position) || $position < 0) {
            $this->data['message'] = $t->trans('api.invalid_position', domain: 'gallery');

            return $this->sendFail();
        }

        return $this->moveGalleryItem($model, $modelId, $itemId, $t, position: $position);
    }

    private function moveGalleryItem(
        string              $model,
        int                 $modelId,
        int                 $itemId,
        TranslatorInterface $t,
        int                 $direction = 0,
        ?int                $position = null,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        /** @var GalleryItemRepository $repo */
        $repo = $this->entityManager->getRepository(GalleryItem::class);

        $item = $this->loadItem($model, $modelId, $itemId);
        if ($item === null) {
            $this->data['message'] = $t->trans('api.item_not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $galleryEntity = $this->entityManager->getRepository(GalleryEntity::class)->find($item->getGalleryId());
        if ($galleryEntity === null) {
            $this->data['message'] = $t->trans('api.not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $orderedItems = $repo->findByGallery($galleryEntity);

        $currentIndex = null;
        foreach ($orderedItems as $i => $orderedItem) {
            if ($orderedItem->getId() === $itemId) {
                $currentIndex = $i;
                break;
            }
        }
        if ($currentIndex === null) {
            $this->data['message'] = $t->trans('api.item_not_found', domain: 'gallery');

            return $this->sendFail(404);
        }

        $targetIndex = $position ?? $currentIndex + $direction;
        if ($position !== null) {
            // drag & drop: position past the end means the last one
            $targetIndex = min($targetIndex, count($orderedItems) - 1);
        } elseif (!isset($orderedItems[$targetIndex])) {
            $this->data['message'] = $t->trans('api.edge', domain: 'gallery');

            return $this->sendFail();
        }

        array_splice($orderedItems, $currentIndex, 1);
        array_splice($orderedItems, $targetIndex, 0, [$item]);

        // renumber all items, also eliminates duplicate / empty sequences
        foreach ($orderedItems as $i => $orderedItem) {
            $orderedItem->setSequence($i);
        }

        $this->entityManager->flush();

        return $this->sendSuccess();
    }
}
