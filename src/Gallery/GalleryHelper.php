<?php

namespace Sovic\Cms\Gallery;

use Sovic\Cms\Entity\GalleryItem;

/** @deprecated */
class GalleryHelper
{
    public const SIZE_THUMB = 'small';
    public const SIZE_BIG = 'big';
    public const SIZE_FULL = 'full';

    public const SIZES = [
        self::SIZE_THUMB,
        self::SIZE_BIG,
        self::SIZE_FULL,
    ];

    // simplify sizes selection with predefined sets
    public const SIZES_SET_ALL = [
        self::SIZE_THUMB,
        self::SIZE_BIG,
        self::SIZE_FULL,
    ];

    public static function getMediaPaths(
        GalleryItem $item,
        string      $baseUrl = '',
        array       $sizes = [self::SIZE_THUMB, self::SIZE_BIG]
    ): array {
        $dir = sprintf('%04d', $item->getId() / 100);
        $dirUrl = $baseUrl . '/' . $item->getModel() . '/' . $dir;
        $result = [];
        foreach ($sizes as $size) {
            if ($item->getPath() !== null) {
                // TODO variants (big)
                $path = $size === self::SIZE_THUMB && $item->isThumbGenerated()
                    ? GalleryUtils::getThumbPath($item->getPath())
                    : $item->getPath();
                $result[$size] = $baseUrl . '/' . $path;
                continue;
            }
            if ($size === self::SIZE_FULL) {
                $result[$size] = $dirUrl . '/' . $item->getId() . '.' . $item->getExtension();
            } else {
                $result[$size] = $dirUrl . '/' . $item->getId() . '_' . $size . '.' . $item->getExtension();
            }
        }

        return $result;
    }
}
