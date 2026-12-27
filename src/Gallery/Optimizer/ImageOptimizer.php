<?php

namespace Sovic\Cms\Gallery\Optimizer;

use Imagick;
use ImagickException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Optimizes one image file: Imagick fixes the orientation, downscales and re-encodes it, then the command line tools
 * (jpegoptim, pngquant, optipng, gifsicle) compress it further. Missing tools are skipped, Imagick alone still works.
 *
 * Works on local files only, see GalleryOptimizer for gallery items in the storage.
 */
final class ImageOptimizer
{
    public const array Tools = ['jpegoptim', 'pngquant', 'optipng', 'gifsicle'];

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

    private const int ProcessTimeout = 120;

    /**
     * PHP-FPM clears the environment (clear_env), PATH may be empty there.
     */
    private const array BinaryDirs = ['/usr/local/bin', '/usr/bin', '/bin'];

    private readonly ImageOptimizerConfig $config;

    /**
     * @var array<string, string|null> tool => path, null when not installed
     */
    private array $binaries = [];

    /**
     * @param array<string, mixed> $options sovic_cms.gallery.optimizer
     */
    public function __construct(
        #[Autowire(param: 'gallery_optimizer')]
        array                            $options = [],
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $this->config = ImageOptimizerConfig::fromArray($options);
    }

    public function getConfig(): ImageOptimizerConfig
    {
        return $this->config;
    }

    public static function isSupportedExtension(?string $extension): bool
    {
        return $extension !== null && isset(self::Formats[strtolower($extension)]);
    }

    /**
     * @return array<string, bool> tool => installed
     */
    public function getAvailableTools(): array
    {
        $tools = [];
        foreach (self::Tools as $tool) {
            $tools[$tool] = $this->findBinary($tool) !== null;
        }

        return $tools;
    }

    /**
     * Writes the optimized image to $targetPath, the source file is never changed.
     * Use the target only when the result is ImageOptimizeStatus::Optimized.
     */
    public function optimize(
        string                $sourcePath,
        ?string               $extension,
        string                $targetPath,
        ?ImageOptimizerConfig $config = null,
    ): ImageOptimizeResult {
        $config ??= $this->config;

        $format = self::Formats[strtolower((string) $extension)] ?? null;
        if ($format === null) {
            return new ImageOptimizeResult(ImageOptimizeStatus::Unsupported, message: 'unsupported_extension');
        }

        clearstatcache(true, $sourcePath);
        $sizeBefore = is_file($sourcePath) ? filesize($sourcePath) : false;
        if ($sizeBefore === false) {
            return new ImageOptimizeResult(ImageOptimizeStatus::Failed, message: 'source_not_readable');
        }
        if ($sizeBefore < $config->minFilesize) {
            return new ImageOptimizeResult(ImageOptimizeStatus::TooSmall, $sizeBefore, $sizeBefore);
        }
        if ($config->maxFilesize !== null && $sizeBefore > $config->maxFilesize) {
            return new ImageOptimizeResult(ImageOptimizeStatus::TooLarge, $sizeBefore, $sizeBefore, message: 'max_filesize');
        }

        try {
            // ping reads the header only, the limits are checked before the pixels are loaded
            $ping = new Imagick();
            $ping->pingImage($sourcePath);
            $width = $ping->getImageWidth();
            $height = $ping->getImageHeight();
            $frames = $ping->getNumberImages();
            $ping->clear();

            if ($config->maxPixels !== null && $width * $height > $config->maxPixels) {
                return new ImageOptimizeResult(
                    ImageOptimizeStatus::TooLarge,
                    $sizeBefore,
                    $sizeBefore,
                    $width,
                    $height,
                    message: 'max_pixels',
                );
            }

            if ($format === 'GIF') {
                // lossless only, gifsicle keeps animations
                if (!copy($sourcePath, $targetPath)) {
                    return new ImageOptimizeResult(ImageOptimizeStatus::Failed, $sizeBefore, message: 'target_not_writable');
                }
                $command = ['--batch', '-O3'];
                if (!$config->keepExif) {
                    $command[] = '--no-comments';
                }
                $command[] = $targetPath;
                $this->runTool('gifsicle', $command);

                return $this->createResult($config, $sizeBefore, $targetPath, $width, $height, $width, $height, false);
            }

            if ($frames > 1) {
                return new ImageOptimizeResult(
                    ImageOptimizeStatus::Unsupported,
                    $sizeBefore,
                    $sizeBefore,
                    $width,
                    $height,
                    message: 'animated',
                );
            }

            [$newWidth, $newHeight, $resized] = $this->processImage($sourcePath, $targetPath, $format, $config);
            if ($newWidth === null) {
                return new ImageOptimizeResult(
                    ImageOptimizeStatus::Unsupported,
                    $sizeBefore,
                    $sizeBefore,
                    $width,
                    $height,
                    message: 'cmyk',
                );
            }

            if ($format === 'JPEG') {
                $this->runJpegoptim($targetPath, $config);
            } elseif ($format === 'PNG') {
                $this->runPngTools($targetPath, $config);
            }

            return $this->createResult($config, $sizeBefore, $targetPath, $width, $height, $newWidth, $newHeight, $resized);
        } catch (ImagickException $e) {
            $this->logger->warning('Image optimizer: ' . $e->getMessage(), ['path' => $sourcePath]);

            return new ImageOptimizeResult(ImageOptimizeStatus::Failed, $sizeBefore, $sizeBefore, message: $e->getMessage());
        }
    }

    /**
     * Fixes the orientation, downscales and re-encodes the image into $targetPath when needed, otherwise copies it.
     *
     * @return array{0: int|null, 1: int|null, 2: bool} new width, height (null = unsupported), downscaled
     * @throws ImagickException
     */
    private function processImage(string $sourcePath, string $targetPath, string $format, ImageOptimizerConfig $config): array
    {
        $image = new Imagick($sourcePath);
        try {
            // converting CMYK without the right ICC profiles shifts colors, keep the original
            if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
                return [null, null, false];
            }

            $sourceQuality = $image->getImageCompressionQuality();

            // EXIF orientation is applied to the pixels, ImageMagick updates the EXIF tag on write
            $orientation = $image->getImageOrientation();
            $rotated = !in_array($orientation, [Imagick::ORIENTATION_UNDEFINED, Imagick::ORIENTATION_TOPLEFT], true);
            if ($rotated) {
                $image->autoOrient();
                $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
            }

            $resized = $image->getImageWidth() > $config->maxWidth || $image->getImageHeight() > $config->maxHeight;
            if ($resized) {
                $image->resizeImage($config->maxWidth, $config->maxHeight, Imagick::FILTER_LANCZOS, 1, true);
            }

            $reEncode = $resized || $rotated || match ($format) {
                // estimated quality of the source, 0 = unknown
                'JPEG' => $sourceQuality === 0 || $sourceQuality > $config->jpegQuality,
                'WEBP' => true,
                // lossless, the tools handle the compression
                default => false,
            };

            if (!$reEncode) {
                if (!copy($sourcePath, $targetPath)) {
                    throw new ImagickException('target_not_writable');
                }

                return [$image->getImageWidth(), $image->getImageHeight(), false];
            }

            if (!$config->keepExif) {
                $this->stripMetadata($image);
            }

            switch ($format) {
                case 'JPEG':
                    $image->setImageCompression(Imagick::COMPRESSION_JPEG);
                    $image->setImageCompressionQuality($config->jpegQuality);
                    // progressive, a writer option (setImageInterlaceScheme() has no effect on writeImage())
                    $image->setInterlaceScheme(Imagick::INTERLACE_JPEG);
                    // ImageMagick switches to 4:4:4 from quality 90, 4:2:0 is the web standard for photos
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

            return [$image->getImageWidth(), $image->getImageHeight(), $resized];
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

    private function runJpegoptim(string $path, ImageOptimizerConfig $config): void
    {
        // lossless, the quality was set by Imagick
        $command = ['--quiet', '--all-progressive'];
        if ($config->keepExif) {
            $command[] = '--strip-none';
        } else {
            array_push($command, '--strip-exif', '--strip-iptc', '--strip-xmp', '--strip-com');
        }
        $command[] = $path;

        $this->runTool('jpegoptim', $command);
    }

    private function runPngTools(string $path, ImageOptimizerConfig $config): void
    {
        if ($config->pngLossy) {
            $output = $path . '.pngquant';
            $pngquantCommand = [
                '--quality=' . $config->pngQualityMin . '-' . $config->pngQualityMax,
                '--skip-if-larger',
                '--force',
                '--output',
                $output,
            ];
            if (!$config->keepExif) {
                $pngquantCommand[] = '--strip';
            }
            $pngquantCommand[] = '--';
            $pngquantCommand[] = $path;

            try {
                // exit 98 = result larger, 99 = quality below min, the input is kept in both cases
                if ($this->runTool('pngquant', $pngquantCommand, [98, 99]) && is_file($output) && filesize($output) > 0) {
                    rename($output, $path);
                }
            } finally {
                if (is_file($output)) {
                    unlink($output);
                }
            }
        }

        // always, also after pngquant (lossless recompression of its output)
        $optipngCommand = ['-quiet', '-o2'];
        if (!$config->keepExif) {
            array_push($optipngCommand, '-strip', 'all');
        }
        $optipngCommand[] = $path;
        $this->runTool('optipng', $optipngCommand);
    }

    /**
     * @param string[] $arguments
     * @param int[] $okExitCodes non-zero exit codes that are not an error
     * @return bool true when the tool ran and exited with 0
     */
    private function runTool(string $tool, array $arguments, array $okExitCodes = []): bool
    {
        $binary = $this->findBinary($tool);
        if ($binary === null) {
            $this->logger->info('Image optimizer: ' . $tool . ' is not installed, skipped.');

            return false;
        }

        $process = new Process([$binary, ...$arguments]);
        $process->setTimeout(self::ProcessTimeout);
        try {
            $process->run();
        } catch (Throwable $e) {
            $this->logger->warning('Image optimizer: ' . $tool . ' failed: ' . $e->getMessage());

            return false;
        }

        if ($process->isSuccessful()) {
            return true;
        }
        if (!in_array($process->getExitCode(), $okExitCodes, true)) {
            $this->logger->warning('Image optimizer: ' . $tool . ' failed', [
                'exit_code' => $process->getExitCode(),
                'error' => trim($process->getErrorOutput()),
            ]);
        }

        return false;
    }

    private function findBinary(string $tool): ?string
    {
        if (!array_key_exists($tool, $this->binaries)) {
            $this->binaries[$tool] = (new ExecutableFinder())->find($tool, null, self::BinaryDirs);
        }

        return $this->binaries[$tool];
    }

    private function createResult(
        ImageOptimizerConfig $config,
        int                  $sizeBefore,
        string               $targetPath,
        int                  $width,
        int                  $height,
        int                  $newWidth,
        int                  $newHeight,
        bool                 $resized,
    ): ImageOptimizeResult {
        clearstatcache(true, $targetPath);
        $sizeAfter = is_file($targetPath) ? filesize($targetPath) : false;
        if ($sizeAfter === false || $sizeAfter === 0) {
            return new ImageOptimizeResult(ImageOptimizeStatus::Failed, $sizeBefore, $sizeBefore, $width, $height, message: 'empty_result');
        }

        $savedPercent = ($sizeBefore - $sizeAfter) / $sizeBefore * 100;
        // downscaled images are kept whenever smaller, the dimension limit matters more than the savings
        $accepted = $resized ? $sizeAfter < $sizeBefore : $savedPercent >= $config->minSavingsPercent;
        if (!$accepted) {
            return new ImageOptimizeResult(ImageOptimizeStatus::NoSavings, $sizeBefore, $sizeBefore, $width, $height);
        }

        return new ImageOptimizeResult(
            ImageOptimizeStatus::Optimized,
            $sizeBefore,
            $sizeAfter,
            $newWidth,
            $newHeight,
            $resized,
        );
    }
}
