<?php

namespace Sovic\Cms\Gallery\Thumb;

/**
 * Settings of the thumbnails, sovic_cms.gallery.thumb (see Configuration).
 */
final readonly class ThumbConfig
{
    /**
     * @param bool $enabled generate the thumbnail after upload
     * @param int $maxWidth the thumbnail fits max_width × max_height, smaller images are not upscaled
     * @param int $maxHeight
     * @param int $jpegQuality 1-100
     * @param int $webpQuality 1-100
     * @param bool $sharpen light unsharp mask after downscaling
     * @param bool $keepExif keep EXIF / IPTC / XMP, the ICC profile is always kept
     * @param int|null $maxPixels width × height, larger images are skipped, null = no limit (0 in the configuration)
     * @param int $batchSize items processed in one admin API request
     */
    public function __construct(
        public bool $enabled = true,
        public int  $maxWidth = 1200,
        public int  $maxHeight = 1200,
        public int  $jpegQuality = 88,
        public int  $webpQuality = 88,
        public bool $sharpen = true,
        public bool $keepExif = false,
        public ?int $maxPixels = 60_000_000,
        public int  $batchSize = 10,
    ) {
    }

    /**
     * @param array<string, mixed> $options snake_case keys of the bundle configuration
     */
    public static function fromArray(array $options): self
    {
        $defaults = new self();

        $maxPixels = $defaults->maxPixels;
        if (array_key_exists('max_pixels', $options)) {
            $maxPixels = (int) $options['max_pixels'] > 0 ? (int) $options['max_pixels'] : null;
        }

        return new self(
            enabled: (bool) ($options['enabled'] ?? $defaults->enabled),
            maxWidth: (int) ($options['max_width'] ?? $defaults->maxWidth),
            maxHeight: (int) ($options['max_height'] ?? $defaults->maxHeight),
            jpegQuality: (int) ($options['jpeg_quality'] ?? $defaults->jpegQuality),
            webpQuality: (int) ($options['webp_quality'] ?? $defaults->webpQuality),
            sharpen: (bool) ($options['sharpen'] ?? $defaults->sharpen),
            keepExif: (bool) ($options['keep_exif'] ?? $defaults->keepExif),
            maxPixels: $maxPixels,
            batchSize: (int) ($options['batch_size'] ?? $defaults->batchSize),
        );
    }
}
