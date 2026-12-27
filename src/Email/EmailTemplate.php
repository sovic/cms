<?php

namespace Sovic\Cms\Email;

use Sovic\Cms\Entity\Email;
use Sovic\Cms\Entity\GalleryConfigurableModelInterface;
use Sovic\Cms\Gallery\GalleryConfig;
use Sovic\Cms\Gallery\GalleryFileType;
use Sovic\Cms\Model\Trait\GalleryModelTrait;
use Sovic\Common\Model\AbstractEntityModel;

/**
 * Email template (admin editable) with two galleries:
 *  - default gallery (GalleryModelName): images used in the email body,
 *  - attachments (AttachmentsGalleryName): files attached to every sent email.
 *
 * @property Email $entity
 */
class EmailTemplate extends AbstractEntityModel implements GalleryConfigurableModelInterface
{
    use GalleryModelTrait;

    public const string GalleryModelName = 'email';
    public const string AttachmentsGalleryName = 'attachments';

    /**
     * Body images are linked from the email, keep them light for mail clients and mobile data.
     */
    public const int ImagesMaxFiles = 10;
    public const int ImagesMaxFileSize = 1024 * 1024; // 1 MB

    /**
     * Attachments are sent with every email: 5 × 3 MB is ~20 MB after base64 encoding, under the common 25 MB
     * message limit (Gmail, Outlook.com).
     */
    public const int AttachmentsMaxFiles = 5;
    public const int AttachmentsMaxFileSize = 3 * 1024 * 1024; // 3 MB

    public function getId(): int
    {
        return $this->entity->getId();
    }

    public function getGalleryModelName(): string
    {
        return self::GalleryModelName;
    }

    public function getGalleryModelId(): string
    {
        return (string) $this->getId();
    }

    public function getGalleryNames(): array
    {
        return [self::AttachmentsGalleryName];
    }

    public function getGalleryConfig(string $galleryName): GalleryConfig
    {
        if ($galleryName === self::AttachmentsGalleryName) {
            return new GalleryConfig(
                maxFileSize: self::AttachmentsMaxFileSize,
                maxFiles: self::AttachmentsMaxFiles,
            );
        }

        return new GalleryConfig(
            maxFileSize: self::ImagesMaxFileSize,
            maxFiles: self::ImagesMaxFiles,
            fileType: GalleryFileType::Images,
        );
    }
}
