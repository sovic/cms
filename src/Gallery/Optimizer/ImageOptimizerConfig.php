<?php

namespace Sovic\Cms\Gallery\Optimizer;

/**
 * Settings of the image optimizer, sovic_cms.gallery.optimizer (see Configuration).
 */
final readonly class ImageOptimizerConfig
{
    /**
     * @param int $maxWidth larger images are downscaled to fit max_width × max_height
     * @param int $maxHeight
     * @param int $jpegQuality 1-100, JPEGs with a higher (estimated) quality are re-encoded
     * @param int $webpQuality 1-100
     * @param bool $pngLossy reduce PNG colors with pngquant (lossy), otherwise lossless optipng only
     * @param int $pngQualityMin pngquant quality range, below min the original is kept
     * @param int $pngQualityMax
     * @param bool $keepExif keep EXIF / IPTC / XMP (author, copyright, camera), ICC profile is always kept
     * @param int $minFilesize bytes, smaller files are skipped
     * @param int|null $maxFilesize bytes, larger files are skipped, null = no limit (0 in the configuration)
     * @param int|null $maxPixels width × height, larger images are skipped, null = no limit (0 in the configuration)
     * @param int $minSavingsPercent result must be at least this much smaller (unless downscaled)
     * @param int $batchSize items processed in one admin API request
     */
    public function __construct(
        public int  $maxWidth = 2560,
        public int  $maxHeight = 2560,
        public int  $jpegQuality = 90,
        public int  $webpQuality = 90,
        public bool $pngLossy = true,
        public int  $pngQualityMin = 80,
        public int  $pngQualityMax = 95,
        public bool $keepExif = true,
        public int  $minFilesize = 100 * 1024,
        public ?int $maxFilesize = 50 * 1024 * 1024,
        public ?int $maxPixels = 60_000_000,
        public int  $minSavingsPercent = 5,
        public int  $batchSize = 5,
    ) {
    }

    /**
     * @param array<string, mixed> $options snake_case keys of the bundle configuration
     */
    public static function fromArray(array $options): self
    {
        $defaults = new self();

        return new self(
            maxWidth: (int) ($options['max_width'] ?? $defaults->maxWidth),
            maxHeight: (int) ($options['max_height'] ?? $defaults->maxHeight),
            jpegQuality: (int) ($options['jpeg_quality'] ?? $defaults->jpegQuality),
            webpQuality: (int) ($options['webp_quality'] ?? $defaults->webpQuality),
            pngLossy: (bool) ($options['png_lossy'] ?? $defaults->pngLossy),
            pngQualityMin: (int) ($options['png_quality_min'] ?? $defaults->pngQualityMin),
            pngQualityMax: (int) ($options['png_quality_max'] ?? $defaults->pngQualityMax),
            keepExif: (bool) ($options['keep_exif'] ?? $defaults->keepExif),
            minFilesize: (int) ($options['min_filesize'] ?? $defaults->minFilesize),
            maxFilesize: self::limit($options, 'max_filesize', $defaults->maxFilesize),
            maxPixels: self::limit($options, 'max_pixels', $defaults->maxPixels),
            minSavingsPercent: (int) ($options['min_savings_percent'] ?? $defaults->minSavingsPercent),
            batchSize: (int) ($options['batch_size'] ?? $defaults->batchSize),
        );
    }

    /**
     * 0 or null = no limit.
     *
     * @param array<string, mixed> $options
     */
    private static function limit(array $options, string $key, ?int $default): ?int
    {
        if (!array_key_exists($key, $options)) {
            return $default;
        }
        $value = (int) $options[$key];

        return $value > 0 ? $value : null;
    }

    public function withKeepExif(bool $keepExif): self
    {
        return new self(
            maxWidth: $this->maxWidth,
            maxHeight: $this->maxHeight,
            jpegQuality: $this->jpegQuality,
            webpQuality: $this->webpQuality,
            pngLossy: $this->pngLossy,
            pngQualityMin: $this->pngQualityMin,
            pngQualityMax: $this->pngQualityMax,
            keepExif: $keepExif,
            minFilesize: $this->minFilesize,
            maxFilesize: $this->maxFilesize,
            maxPixels: $this->maxPixels,
            minSavingsPercent: $this->minSavingsPercent,
            batchSize: $this->batchSize,
        );
    }
}
