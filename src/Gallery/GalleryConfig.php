<?php

namespace Sovic\Cms\Gallery;

/**
 * Upload limits of one gallery, returned by GalleryConfigurableModelInterface::getGalleryConfig().
 * Enforced by the admin upload API and mirrored in the upload area (Dropzone).
 */
final readonly class GalleryConfig
{
    /**
     * Default max file size, same as the previous fixed Dropzone limit.
     */
    public const int DefaultMaxFileSize = 32 * 1024 * 1024;

    /**
     * @param int|null $maxFileSize max size of one file in bytes, null = no limit
     * @param int|null $maxFiles max number of items in the gallery, null = no limit
     */
    public function __construct(
        public ?int            $maxFileSize = self::DefaultMaxFileSize,
        public ?int            $maxFiles = null,
        public GalleryFileType $fileType = GalleryFileType::Any,
    ) {
    }

    /**
     * Template variables (limits) for the upload partials.
     *
     * @return array{max_file_size: int|null, max_files: int|null, images_only: bool, accepted_files: string|null}
     */
    public function toArray(): array
    {
        return [
            'max_file_size' => $this->maxFileSize,
            'max_files' => $this->maxFiles,
            'images_only' => $this->fileType === GalleryFileType::Images,
            'accepted_files' => $this->fileType->getAcceptedFiles(),
        ];
    }
}
