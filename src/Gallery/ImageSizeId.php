<?php

namespace Sovic\Cms\Gallery;

/**
 * Image sizes of a gallery item, the value is the key in GalleryUtils::getMediaPaths() / GalleryItemResultSet
 * (item.small, item.`big`, item.`full` in templates).
 */
enum ImageSizeId: string
{
    /** thumbnail (<file>_thumb.<ext>) when generated, otherwise the original */
    case Thumb = 'small';
    /** the original, TODO own variant */
    case Big = 'big';
    /** the original */
    case Full = 'full';
}
