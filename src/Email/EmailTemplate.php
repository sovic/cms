<?php

namespace Sovic\Cms\Email;

use Sovic\Cms\Entity\Email;
use Sovic\Cms\Entity\GalleryModelInterface;
use Sovic\Cms\Model\Trait\GalleryModelTrait;
use Sovic\Common\Model\AbstractEntityModel;

/**
 * Email template (admin editable) with two galleries:
 *  - default gallery (GalleryModelName): images used in the email body,
 *  - attachments (AttachmentsGalleryName): files attached to every sent email.
 *
 * @property Email $entity
 */
class EmailTemplate extends AbstractEntityModel implements GalleryModelInterface
{
    use GalleryModelTrait;

    public const GalleryModelName = 'email';
    public const AttachmentsGalleryName = 'attachments';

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
}
