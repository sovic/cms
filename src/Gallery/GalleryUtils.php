<?php

namespace Sovic\Cms\Gallery;

final class GalleryUtils
{
    public const ImageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public static function isImageExtension(?string $extension): bool
    {
        return $extension !== null && in_array(strtolower($extension), self::ImageExtensions, true);
    }

    /**
     * Storage path of the thumbnail: same directory and name, '_thumb' before the extension
     * (a/b/123.jpg → a/b/123_thumb.jpg).
     */
    public static function getThumbPath(string $path): string
    {
        return preg_replace('~(\.[^./]+)?$~', '_thumb$1', $path, 1);
    }
}
