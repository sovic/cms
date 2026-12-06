<?php

namespace Sovic\Cms\Email;

use Doctrine\ORM\EntityManagerInterface;
use Sovic\Cms\Entity\Email as EmailEntity;
use Sovic\Cms\Entity\GalleryModelInterface;
use Sovic\Cms\Gallery\GalleryModelProviderInterface;

final readonly class EmailGalleryModelProvider implements GalleryModelProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EmailTemplateFactory   $emailTemplateFactory,
    ) {
    }

    public function getGalleryModelName(): string
    {
        return EmailTemplate::GalleryModelName;
    }

    public function loadGalleryModel(int $modelId): ?GalleryModelInterface
    {
        $entity = $this->entityManager->find(EmailEntity::class, $modelId);

        return $entity ? $this->emailTemplateFactory->loadByEntity($entity) : null;
    }
}
