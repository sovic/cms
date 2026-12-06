<?php

namespace Sovic\Cms\Tests\Email;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\Email\EmailTemplate;
use Sovic\Cms\Gallery\GalleryFileType;

final class EmailTemplateTest extends TestCase
{
    public function testImagesGalleryConfig(): void
    {
        $config = (new EmailTemplate())->getGalleryConfig(EmailTemplate::GalleryModelName);

        self::assertSame(10, $config->maxFiles);
        self::assertSame(1024 * 1024, $config->maxFileSize);
        self::assertSame(GalleryFileType::Images, $config->fileType);
    }

    public function testAttachmentsGalleryConfig(): void
    {
        $config = (new EmailTemplate())->getGalleryConfig(EmailTemplate::AttachmentsGalleryName);

        self::assertSame(5, $config->maxFiles);
        self::assertSame(3 * 1024 * 1024, $config->maxFileSize);
        self::assertSame(GalleryFileType::Any, $config->fileType);
    }

    public function testAttachmentsFitCommonMessageLimit(): void
    {
        // base64 encoding adds ~37 % (incl. line breaks), most providers reject messages over 25 MB
        $encoded = EmailTemplate::AttachmentsMaxFiles * EmailTemplate::AttachmentsMaxFileSize * 1.37;

        self::assertLessThan(25 * 1024 * 1024, $encoded);
    }
}
