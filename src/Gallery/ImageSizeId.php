<?php

namespace Sovic\Cms\Gallery;

/**
 * Image sizes of a gallery item, the value is the key in GalleryUtils::getMediaPaths() / GalleryItemResultSet
 * (`item`.`thumb`, `item`.`big`, `item`.`full` in templates).
 */
enum ImageSizeId: string
{
    /** thumbnail (<file>_thumb.<ext>) when generated, otherwise the original */
    case Thumb = 'thumb';
    /** the original, TODO own variant */
    case Big = 'big';
    /** the original */
    case Full = 'full';

    /**
     * Variant name in the legacy storage (<id>_<variant>.<ext>, before StorageMigration).
     */
    public function getLegacyVariant(): string
    {
        return match ($this) {
            self::Thumb => 'small',
            default => $this->value,
        };
    }
}
