<?php

namespace Sovic\Cms\Gallery\Thumb;

use Imagick;
use ImagickException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Creates the thumbnail of one local image file with Imagick: EXIF orientation applied to the pixels, downscaled
 * (Lanczos) to fit max_width × max_height, lightly sharpened, re-encoded in the same format.
 *
 * Works on local files only, see GalleryThumbGenerator for gallery items in the storage.
 */
final class ThumbGenerator
{
    /**
     * Extension => Imagick format.
     */
    private const array Formats = [
        'jpg' => 'JPEG',
        'jpeg' => 'JPEG',
        'png' => 'PNG',
        'webp' => 'WEBP',
        'gif' => 'GIF',
    ];

    private readonly ThumbConfig $config;

    /**
     * @param array<string, mixed> $options sovic_cms.gallery.thumb
     */
    public function __construct(
        #[Autowire(param: 'gallery_thumb')]
        array $options = [],
    ) {
        $this->config = ThumbConfig::fromArray($options);
    }

    public function getConfig(): ThumbConfig
    {
        return $this->config;
    }

    public static function isSupportedExtension(?string $extension): bool
    {
        return $extension !== null && isset(self::Formats[strtolower($extension)]);
    }

    /**
     * Writes the thumbnail to $targetPath, the source file is never changed.
     *
     * @return array{0: int, 1: int} width, height of the thumbnail
     * @throws RuntimeException unsupported extension, unreadable source, too many pixels
     * @throws ImagickException broken image
     */
    public function generate(string $sourcePath, ?string $extension, string $targetPath, ?ThumbConfig $config = null): array
    {
        $config ??= $this->config;

        $format = self::Formats[strtolower((string) $extension)] ?? null;
        if ($format === null) {
            throw new RuntimeException('unsupported_extension');
        }
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('source_not_readable');
        }

        // ping reads the header only, the limit is checked before the pixels are loaded
        $ping = new Imagick();
        $ping->pingImage($sourcePath);
        $width = $ping->getImageWidth();
        $height = $ping->getImageHeight();
        $ping->clear();
        if ($config->maxPixels !== null && $width * $height > $config->maxPixels) {
            throw new RuntimeException('max_pixels');
        }

        $image = new Imagick();
        try {
            if ($format === 'JPEG') {
                // libjpeg decodes directly at a reduced scale (not below the hint), faster and less memory;
                // max of both dimensions, the orientation may swap them
                $hint = 2 * max($config->maxWidth, $config->maxHeight);
                $image->setOption('jpeg:size', $hint . 'x' . $hint);
            }
            // first frame of an animated image
            $image->readImage($sourcePath . '[0]');

            if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
                $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }

            $orientation = $image->getImageOrientation();
            if (!in_array($orientation, [Imagick::ORIENTATION_UNDEFINED, Imagick::ORIENTATION_TOPLEFT], true)) {
                $image->autoOrient();
            }
            $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);

            if ($image->getImageWidth() > $config->maxWidth || $image->getImageHeight() > $config->maxHeight) {
                $image->resizeImage($config->maxWidth, $config->maxHeight, Imagick::FILTER_LANCZOS, 1, true);
                if ($config->sharpen && $format !== 'GIF') {
                    $image->unsharpMaskImage(0, 0.5, 0.6, 0.008);
                }
            }

            if (!$config->keepExif) {
                $this->stripMetadata($image);
            }

            switch ($format) {
                case 'JPEG':
                    $image->setImageCompression(Imagick::COMPRESSION_JPEG);
                    $image->setImageCompressionQuality($config->jpegQuality);
                    $image->setInterlaceScheme(Imagick::INTERLACE_JPEG);
                    $image->setOption('jpeg:sampling-factor', '4:2:0');
                    $image->setOption('jpeg:optimize-coding', 'true');
                    break;
                case 'WEBP':
                    $image->setImageCompressionQuality($config->webpQuality);
                    $image->setOption('webp:method', '6');
                    break;
                case 'PNG':
                    $image->setOption('png:compression-level', '9');
                    break;
            }
            $image->setImageFormat($format);
            $image->writeImage($format . ':' . $targetPath);

            return [$image->getImageWidth(), $image->getImageHeight()];
        } finally {
            $image->clear();
        }
    }

    /**
     * Removes EXIF / IPTC / XMP / comments, keeps the ICC color profile (removing it shifts colors).
     *
     * @throws ImagickException
     */
    private function stripMetadata(Imagick $image): void
    {
        $profiles = $image->getImageProfiles('icc');
        $image->stripImage();
        if (isset($profiles['icc'])) {
            $image->profileImage('icc', $profiles['icc']);
        }
    }
}
