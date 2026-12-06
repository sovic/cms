<?php

namespace Sovic\Cms\Tests\Gallery;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\Gallery\GalleryConfig;
use Sovic\Cms\Gallery\GalleryFileType;

final class GalleryConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new GalleryConfig();

        self::assertSame(GalleryConfig::DefaultMaxFileSize, $config->maxFileSize);
        self::assertNull($config->maxFiles);
        self::assertSame(GalleryFileType::Any, $config->fileType);
        self::assertSame([
            'max_file_size' => GalleryConfig::DefaultMaxFileSize,
            'max_files' => null,
            'images_only' => false,
            'accepted_files' => null,
        ], $config->toArray());
    }

    public function testImagesOnly(): void
    {
        $config = new GalleryConfig(maxFileSize: 1024, maxFiles: 3, fileType: GalleryFileType::Images);
        $limits = $config->toArray();

        self::assertTrue($limits['images_only']);
        self::assertSame(3, $limits['max_files']);
        self::assertSame('.jpg,.jpeg,.png,.gif,.webp', $limits['accepted_files']);
    }

    public function testFileTypeAllowsExtension(): void
    {
        self::assertTrue(GalleryFileType::Any->allowsExtension('pdf'));
        self::assertTrue(GalleryFileType::Any->allowsExtension(null));
        self::assertTrue(GalleryFileType::Images->allowsExtension('JPG'));
        self::assertFalse(GalleryFileType::Images->allowsExtension('pdf'));
        self::assertFalse(GalleryFileType::Images->allowsExtension(null));
    }
}
