<?php

namespace Sovic\Cms\Gallery;

/**
 * File types allowed in a gallery, see GalleryConfig.
 */
enum GalleryFileType: string
{
    case Any = 'any';
    case Images = 'images';

    public function allowsExtension(?string $extension): bool
    {
        return match ($this) {
            self::Any => true,
            self::Images => GalleryUtils::isImageExtension($extension),
        };
    }

    /**
     * Dropzone acceptedFiles option, null = any file.
     */
    public function getAcceptedFiles(): ?string
    {
        return match ($this) {
            self::Any => null,
            self::Images => implode(',', array_map(static fn(string $ext) => '.' . $ext, GalleryUtils::ImageExtensions)),
        };
    }
}
