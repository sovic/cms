<?php

namespace Sovic\Cms\Entity;

use Sovic\Cms\Gallery\GalleryConfig;

/**
 * Gallery model with its own upload limits per gallery. Models implementing only GalleryModelInterface use the
 * default GalleryConfig.
 */
interface GalleryConfigurableModelInterface extends GalleryModelInterface
{
    /**
     * @param string $galleryName validated name (default gallery or one of getGalleryNames())
     */
    public function getGalleryConfig(string $galleryName): GalleryConfig;
}
