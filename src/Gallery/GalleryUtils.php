<?php

namespace Sovic\Cms\Gallery;

use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Migration\StorageMigration;

final class GalleryUtils
{
    public const array ImageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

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

    /**
     * @param ImageSizeId[] $sizes all: ImageSizeId::cases()
     * @return array<string, string> URL by ImageSizeId value
     */
    public static function getMediaPaths(
        GalleryItem $item,
        string      $baseUrl = '',
        array       $sizes = [ImageSizeId::Thumb, ImageSizeId::Big],
    ): array {
        $dir = sprintf('%04d', $item->getId() / 100);
        $dirUrl = $baseUrl . '/' . $item->getModel() . '/' . $dir;
        $result = [];
        foreach ($sizes as $size) {
            if ($item->getPath() !== null) {
                // TODO variants (big)
                $path = $size === ImageSizeId::Thumb && $item->isThumbGenerated()
                    ? self::getThumbPath($item->getPath())
                    : $item->getPath();
                $result[$size->value] = $baseUrl . '/' . $path;
                continue;
            }

            // legacy storage, before StorageMigration
            $result[$size->value] = StorageMigration::getLegacyPath($item, $dirUrl, $size->getLegacyVariant());
        }

        return $result;
    }
}
