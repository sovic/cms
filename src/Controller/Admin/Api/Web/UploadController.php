<?php

namespace Sovic\Cms\Controller\Admin\Api\Web;

use Doctrine\ORM\EntityManagerInterface;
use ImagickException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Sovic\Cms\Controller\Admin\AdminBaseController;
use Sovic\Cms\Gallery\GalleryItemResultSet;
use Sovic\Cms\Gallery\GalleryManager;
use Sovic\Cms\Gallery\GalleryModelResolver;
use Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator;
use Sovic\Common\Controller\Trait\JsonResponseTrait;
use Sovic\Common\Twig\FileExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class UploadController extends AdminBaseController
{
    use JsonResponseTrait;

    private string $galleryBaseUrl;

    public function __construct(
        EntityManagerInterface                   $entityManager,
        #[Autowire('%base_gallery_url%')] string $galleryBaseUrl,
    ) {
        parent::__construct($entityManager);
        $this->galleryBaseUrl = $galleryBaseUrl;
    }

    #[Route(
        '/admin/api/upload',
        name: 'admin:api:upload',
        methods: ['POST'],
    )]
    public function upload(
        Request               $request,
        FilesystemOperator    $galleryStorage,
        GalleryModelResolver  $galleryModelResolver,
        GalleryThumbGenerator $galleryThumbGenerator,
        TranslatorInterface   $t,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $model = $request->request->get('model');
        $modelId = (int) $request->request->get('model_id');
        $galleryName = $request->request->get('gallery_name');
        $file = $request->files->get('file');
        // 0-based position of the file in the uploader (drop order), uploads running in parallel finish in any order
        $position = $request->request->get('position');
        $position = is_numeric($position) && (int) $position >= 0 ? (int) $position : null;

        if (!$model || !$modelId || !$galleryName || !$file) {
            $this->data['message'] = $t->trans('api.missing_params', domain: 'upload');

            return $this->sendFail();
        }

        $galleryModel = $galleryModelResolver->resolve((string) $model, $modelId);
        if ($galleryModel === null) {
            $this->data['message'] = 'model not found';

            return $this->sendFail(404);
        }

        $manager = new GalleryManager($galleryModel);
        $manager->setEntityManager($this->entityManager);
        $manager->setFilesystemOperator($galleryStorage);
        $manager->setThumbGenerator($galleryThumbGenerator);

        try {
            $config = $manager->getConfig($galleryName);
        } catch (InvalidArgumentException $e) {
            $this->data['message'] = $e->getMessage();

            return $this->sendFail();
        }

        if (!$file->isValid()) {
            $this->data['message'] = $t->trans('api.upload_failed', ['message' => $file->getErrorMessage()], 'upload');

            return $this->sendFail();
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (!$config->fileType->allowsExtension($extension)) {
            $this->data['message'] = $t->trans('api.file_type_not_allowed', ['extension' => $extension], 'upload');

            return $this->sendFail();
        }
        if ($config->maxFileSize !== null && $file->getSize() > $config->maxFileSize) {
            $this->data['message'] = $t->trans(
                'api.file_too_large',
                ['max' => FileExtension::formatFileSizeReadable($config->maxFileSize)],
                'upload',
            );

            return $this->sendFail();
        }

        try {
            $gallery = $manager->loadGallery($galleryName);
            if ($config->maxFiles !== null && $gallery->getItemsCount() >= $config->maxFiles) {
                $this->data['message'] = $t->trans('api.max_files_reached', ['max' => $config->maxFiles], 'upload');

                return $this->sendFail();
            }
            $item = $gallery->uploadFile($file, $position);
        } catch (InvalidArgumentException $e) {
            $this->data['message'] = $e->getMessage();

            return $this->sendFail();
        } catch (FilesystemException|ImagickException $e) {
            $this->data['message'] = $t->trans('api.upload_failed', ['message' => $e->getMessage()], 'upload');

            return $this->sendFail(500);
        }

        $resultSet = new GalleryItemResultSet([$item]);
        $resultSet->setBaseUrl($this->galleryBaseUrl);
        $items = $resultSet->toArray();
        $this->data['item'] = $items[0] ?? null;

        return $this->sendSuccess();
    }
}
