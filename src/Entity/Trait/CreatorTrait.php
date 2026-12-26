<?php

namespace Sovic\Cms\Entity\Trait;

use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Sovic\Cms\Entity\User;
use Sovic\Cms\User\UserEntityInterface;

trait CreatorTrait
{
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'creator_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    public ?UserEntityInterface $creator = null;

    public function getCreator(): ?UserEntityInterface
    {
        return $this->creator;
    }

    public function setCreator(?UserEntityInterface $creator): void
    {
        $this->creator = $creator;
    }
}
