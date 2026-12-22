<?php

namespace Sovic\Cms\Tests\Gallery\Optimizer;

use Imagick;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Gallery\Optimizer\ImageOptimizer;
use Sovic\Cms\Gallery\Optimizer\ImageOptimizerConfig;
use Sovic\Cms\Gallery\Optimizer\ImageOptimizeStatus;

/**
 * Runs with Imagick, the command line tools are used when installed (tool-specific assertions are skipped otherwise).
 */
#[RequiresPhpExtension('imagick')]
final class ImageOptimizerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/image-optimizer-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testDownscalesLargeJpeg(): void
    {
        $source = $this->createImage('large.jpg', 'JPEG', 4000, 3000, 98);

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertTrue($result->resized);
        self::assertSame([2560, 1920], [$result->width, $result->height]);
        self::assertLessThan($result->sizeBefore, $result->sizeAfter);
        self::assertSame($result->sizeAfter, filesize($this->target()));

        $image = new Imagick($this->target());
        self::assertSame([2560, 1920], [$image->getImageWidth(), $image->getImageHeight()]);
        self::assertSame(90, $image->getImageCompressionQuality());
        self::assertSame(Imagick::INTERLACE_JPEG, $image->getImageInterlaceScheme());
    }

    public function testKeepsExifAndAppliesOrientation(): void
    {
        // portrait photo stored landscape, EXIF orientation 6 = rotate 90° clockwise
        $source = $this->createImage('rotated.jpg', 'JPEG', 3000, 2000, 95, orientation: 6, artist: 'Test Author');

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertSame([1707, 2560], [$result->width, $result->height]);

        $image = new Imagick($this->target());
        self::assertSame([1707, 2560], [$image->getImageWidth(), $image->getImageHeight()]);
        // pixels rotated, the tag reset, otherwise browsers would rotate the image again
        self::assertSame(Imagick::ORIENTATION_TOPLEFT, $image->getImageOrientation());
        self::assertSame('Test Author', $image->getImageProperty('exif:Artist'));
    }

    public function testStripsExifWhenDisabled(): void
    {
        $source = $this->createImage('exif.jpg', 'JPEG', 3000, 2000, 95, orientation: 6, artist: 'Test Author');

        $config = $this->config()->withKeepExif(false);
        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), $config);

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        $image = new Imagick($this->target());
        // orientation applied to the pixels before the tag was removed
        self::assertSame([1707, 2560], [$image->getImageWidth(), $image->getImageHeight()]);
        self::assertFalse($image->getImageProperty('exif:Artist'));
    }

    public function testDoesNotReencodeLowQualityJpeg(): void
    {
        $source = $this->createImage('low.jpg', 'JPEG', 1200, 800, 70);

        // re-encoding a q70 JPEG at q90 would only make it larger, jpegoptim is lossless
        $config = new ImageOptimizerConfig(minFilesize: 0, minSavingsPercent: 50);
        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), $config);

        self::assertSame(ImageOptimizeStatus::NoSavings, $result->status);
        self::assertSame($result->sizeBefore, $result->sizeAfter);
        self::assertSame([1200, 800], [$result->width, $result->height]);
        self::assertSame(0, $result->getSavedBytes());
    }

    public function testReencodesHighQualityJpegWithoutResize(): void
    {
        $source = $this->createImage('hq.jpg', 'JPEG', 1600, 1200, 100);

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertFalse($result->resized);
        self::assertSame([1600, 1200], [$result->width, $result->height]);
        self::assertSame(90, (new Imagick($this->target()))->getImageCompressionQuality());
    }

    public function testPng(): void
    {
        $source = $this->createImage('large.png', 'PNG', 3000, 1500);

        $result = $this->optimizer()->optimize($source, 'png', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertSame([2560, 1280], [$result->width, $result->height]);
        self::assertSame('PNG', (new Imagick($this->target()))->getImageFormat());
    }

    public function testPngquantReducesColors(): void
    {
        $optimizer = $this->optimizer();
        if (!$optimizer->getAvailableTools()['pngquant']) {
            self::markTestSkipped('pngquant is not installed');
        }

        $source = $this->createImage('palette.png', 'PNG', 1200, 800);
        $config = new ImageOptimizerConfig(minFilesize: 0, pngQualityMin: 0, pngQualityMax: 80);
        $result = $optimizer->optimize($source, 'png', $this->target(), $config);

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertFalse($result->resized);
        self::assertLessThan($result->sizeBefore / 2, $result->sizeAfter);
    }

    public function testWebp(): void
    {
        $source = $this->createImage('large.webp', 'WEBP', 3000, 2000, 100);

        $result = $this->optimizer()->optimize($source, 'webp', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Optimized, $result->status);
        self::assertSame([2560, 1707], [$result->width, $result->height]);
        self::assertSame('WEBP', (new Imagick($this->target()))->getImageFormat());
    }

    public function testAnimatedGifKeepsFrames(): void
    {
        $source = $this->dir . '/animated.gif';
        $gif = new Imagick();
        foreach (['red', 'blue', 'green'] as $color) {
            $frame = new Imagick();
            $frame->newPseudoImage(400, 300, 'gradient:' . $color . '-white');
            $frame->setImageFormat('GIF');
            $frame->setImageDelay(20);
            $gif->addImage($frame);
        }
        $gif->writeImages($source, true);

        $result = $this->optimizer()->optimize($source, 'gif', $this->target(), new ImageOptimizerConfig(minFilesize: 0, minSavingsPercent: 0));

        self::assertContains($result->status, [ImageOptimizeStatus::Optimized, ImageOptimizeStatus::NoSavings]);
        self::assertFalse($result->resized);
        $output = new Imagick($result->status === ImageOptimizeStatus::Optimized ? $this->target() : $source);
        self::assertSame(3, $output->getNumberImages());
    }

    public function testSkipsSmallFiles(): void
    {
        $source = $this->createImage('small.jpg', 'JPEG', 200, 100, 95);

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), new ImageOptimizerConfig(minFilesize: 1024 * 1024));

        self::assertSame(ImageOptimizeStatus::TooSmall, $result->status);
        self::assertTrue($result->status->isFinal());
    }

    public function testSkipsTooManyPixels(): void
    {
        $source = $this->createImage('huge.jpg', 'JPEG', 2000, 1000, 95);

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), new ImageOptimizerConfig(minFilesize: 0, maxPixels: 1_000_000));

        self::assertSame(ImageOptimizeStatus::TooLarge, $result->status);
        self::assertSame([2000, 1000], [$result->width, $result->height]);
        // retried after the limit is raised
        self::assertFalse($result->status->isFinal());
    }

    public function testUnsupportedExtension(): void
    {
        $source = $this->dir . '/document.pdf';
        file_put_contents($source, '%PDF-1.4');

        $result = $this->optimizer()->optimize($source, 'pdf', $this->target(), $this->config());

        self::assertSame(ImageOptimizeStatus::Unsupported, $result->status);
        self::assertFalse(ImageOptimizer::isSupportedExtension('pdf'));
        self::assertTrue(ImageOptimizer::isSupportedExtension('JPG'));
    }

    public function testBrokenImageFails(): void
    {
        $source = $this->dir . '/broken.jpg';
        file_put_contents($source, str_repeat('not an image', 100));

        $result = $this->optimizer()->optimize($source, 'jpg', $this->target(), new ImageOptimizerConfig(minFilesize: 0));

        self::assertSame(ImageOptimizeStatus::Failed, $result->status);
        self::assertFalse($result->status->isFinal());
    }

    public function testConfigFromOptions(): void
    {
        $optimizer = new ImageOptimizer(['jpeg_quality' => 75, 'keep_exif' => false, 'max_pixels' => 0]);

        self::assertSame(75, $optimizer->getConfig()->jpegQuality);
        self::assertFalse($optimizer->getConfig()->keepExif);
        self::assertNull($optimizer->getConfig()->maxPixels);
        self::assertSame(2560, $optimizer->getConfig()->maxWidth);
    }

    private function optimizer(): ImageOptimizer
    {
        return new ImageOptimizer();
    }

    private function config(): ImageOptimizerConfig
    {
        return new ImageOptimizerConfig(minFilesize: 0);
    }

    private function target(): string
    {
        return $this->dir . '/target';
    }

    /**
     * Photo-like noise (plasma), compresses like a real photo.
     */
    private function createImage(
        string  $name,
        string  $format,
        int     $width,
        int     $height,
        ?int    $quality = null,
        ?int    $orientation = null,
        ?string $artist = null,
    ): string {
        $path = $this->dir . '/' . $name;
        $image = new Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $image->setImageFormat($format);
        if ($quality !== null) {
            $image->setImageCompressionQuality($quality);
        }
        if ($orientation !== null || $artist !== null) {
            $image->setImageProfile('exif', self::exifProfile($orientation ?? 1, $artist ?? ''));
            // ImageMagick writes the orientation tag from the image property
            $image->setImageOrientation($orientation ?? 1);
        }
        $image->writeImage($format . ':' . $path);

        return $path;
    }

    /**
     * Minimal EXIF (little-endian TIFF, IFD0 with Orientation and Artist).
     */
    private static function exifProfile(int $orientation, string $artist): string
    {
        $artist .= "\0";
        $entries = 2;
        $dataOffset = 8 + 2 + $entries * 12 + 4;

        $tiff = "II*\0" . pack('V', 8) . pack('v', $entries);
        $tiff .= pack('vvVvv', 0x0112, 3, 1, $orientation, 0);
        $tiff .= pack('vvVV', 0x013B, 2, strlen($artist), $dataOffset);
        $tiff .= pack('V', 0) . $artist;

        return "Exif\0\0" . $tiff;
    }
}
