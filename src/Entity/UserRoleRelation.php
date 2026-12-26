<?php

namespace Sovic\Cms\Entity;

use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\MappedSuperclass;
use Sovic\Common\Entity\Trait\CreatedAtTrait;
use Sovic\Cms\Entity\Trait\CreatorTrait;
use Sovic\Cms\User\UserEntityInterface;
use Sovic\Cms\User\UserRoleEntityInterface;

#[MappedSuperclass]
#[Index(name: 'user_id', columns: ['user_id'])]
#[Index(name: 'role_id', columns: ['role_id'])]
class UserRoleRelation
{
    use CreatedAtTrait;
    use CreatorTrait;

    #[Id]
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    protected UserEntityInterface $user;

    #[Id]
    #[ManyToOne(targetEntity: UserRole::class)]
    #[JoinColumn(name: 'role_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    protected UserRoleEntityInterface $role;

    public function getUser(): UserEntityInterface
    {
        return $this->user;
    }

    public function setUser(UserEntityInterface $user): void
    {
        $this->user = $user;
    }

    public function getRole(): UserRoleEntityInterface
    {
        return $this->role;
    }

    public function setRole(UserRoleEntityInterface $role): void
    {
        $this->role = $role;
    }
}
