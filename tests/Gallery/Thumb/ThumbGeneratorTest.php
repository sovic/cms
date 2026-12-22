<?php /** @noinspection PhpUnhandledExceptionInspection */

namespace Sovic\Cms\Tests\Gallery\Thumb;

use Imagick;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sovic\Cms\Gallery\GalleryUtils;
use Sovic\Cms\Gallery\Thumb\ThumbConfig;
use Sovic\Cms\Gallery\Thumb\ThumbGenerator;

#[RequiresPhpExtension('imagick')]
final class ThumbGeneratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/thumb-generator-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testDownscalesJpegToFit(): void
    {
        $source = $this->createImage('large.jpg', 'JPEG', 4000, 3000);

        $size = (new ThumbGenerator())->generate($source, 'jpg', $this->target());

        self::assertSame([1200, 900], $size);
        $image = new Imagick($this->target());
        self::assertSame('JPEG', $image->getImageFormat());
        self::assertSame([1200, 900], [$image->getImageWidth(), $image->getImageHeight()]);
        self::assertSame(88, $image->getImageCompressionQuality());
        self::assertFileExists($source, 'source is kept');
    }

    public function testAppliesOrientationAndStripsExif(): void
    {
        // portrait stored landscape, EXIF orientation 6 = rotate 90° clockwise
        $source = $this->createImage('rotated.jpg', 'JPEG', 3000, 2000, orientation: 6);

        $size = (new ThumbGenerator())->generate($source, 'jpg', $this->target());

        self::assertSame([800, 1200], $size);
        $image = new Imagick($this->target());
        self::assertSame([], $image->getImageProfiles('exif', false));
        self::assertContains($image->getImageOrientation(), [Imagick::ORIENTATION_UNDEFINED, Imagick::ORIENTATION_TOPLEFT]);
    }

    public function testDoesNotUpscale(): void
    {
        $source = $this->createImage('small.png', 'PNG', 300, 200);

        $size = (new ThumbGenerator())->generate($source, 'png', $this->target());

        self::assertSame([300, 200], $size);
        self::assertSame('PNG', (new Imagick($this->target()))->getImageFormat());
    }

    public function testCustomSize(): void
    {
        $source = $this->createImage('large.webp', 'WEBP', 2000, 1000);

        $size = (new ThumbGenerator())->generate($source, 'webp', $this->target(), new ThumbConfig(maxWidth: 500, maxHeight: 500));

        self::assertSame([500, 250], $size);
    }

    public function testTooManyPixels(): void
    {
        $source = $this->createImage('large.jpg', 'JPEG', 1000, 1000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('max_pixels');
        (new ThumbGenerator())->generate($source, 'jpg', $this->target(), new ThumbConfig(maxPixels: 999_999));
    }

    public function testUnsupportedExtension(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsupported_extension');
        (new ThumbGenerator())->generate($this->dir . '/file.pdf', 'pdf', $this->target());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function thumbPaths(): array
    {
        return [
            'jpg' => ['a/b/c/hash/123.jpg', 'a/b/c/hash/123_thumb.jpg'],
            'dot in directory' => ['a.b/123.webp', 'a.b/123_thumb.webp'],
            'no extension' => ['a.b/123', 'a.b/123_thumb'],
        ];
    }

    #[DataProvider('thumbPaths')]
    public function testThumbPath(string $path, string $expected): void
    {
        self::assertSame($expected, GalleryUtils::getThumbPath($path));
    }

    private function target(): string
    {
        return $this->dir . '/thumb';
    }

    private function createImage(string $name, string $format, int $width, int $height, ?int $orientation = null): string
    {
        $path = $this->dir . '/' . $name;
        $image = new Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $image->setImageFormat($format);
        if ($orientation !== null) {
            $image->setImageProfile('exif', self::exifProfile($orientation));
            $image->setImageOrientation($orientation);
        }
        $image->writeImage($format . ':' . $path);

        return $path;
    }

    /**
     * Minimal EXIF (little-endian TIFF, IFD0 with Orientation).
     */
    private static function exifProfile(int $orientation): string
    {
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1);
        $tiff .= pack('vvVvv', 0x0112, 3, 1, $orientation, 0);
        $tiff .= pack('V', 0);

        return "Exif\0\0" . $tiff;
    }
}
