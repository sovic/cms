<?php

namespace Sovic\Cms\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User as UserEntity;
use Sovic\Cms\User\User;
use Sovic\Cms\User\UserRoleName;

/**
 * UserRoleName (names) and UserRoleManager (logic on the JSON roles column).
 */
final class UserRoleManagerTest extends TestCase
{
    private function user(array $roles = []): User
    {
        $entity = new UserEntity();
        $entity->setRoles($roles);
        $user = User::fromEntity($entity);
        $user->setEntityManager($this->createStub(EntityManagerInterface::class));

        return $user;
    }

    public function testNormalizeKeepsRoleNamesOnly(): void
    {
        self::assertSame(
            ['ROLE_ADMIN', 'ROLE_EDITOR'],
            UserRoleName::normalize(['ROLE_EDITOR', 'ROLE_ADMIN', 'ROLE_ADMIN', 'ROLE_USER', 'admin', 7, null]),
        );
    }

    public function testInvalidNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        UserRoleName::assertName('ROLE_admin');
    }

    public function testEveryUserHasRoleUser(): void
    {
        self::assertSame(['ROLE_USER'], (new UserEntity())->getRoles());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $this->user(['ROLE_ADMIN'])->entity->getRoles());
    }

    public function testAddAndRemoveRole(): void
    {
        $user = $this->user();

        $user->getUserRoleManager()->addRole(UserRoleName::Admin);
        self::assertTrue($user->getUserRoleManager()->hasRole(UserRoleName::Admin));

        $user->getUserRoleManager()->removeRole(UserRoleName::Admin);
        self::assertFalse($user->getUserRoleManager()->hasRole(UserRoleName::Admin));
        self::assertTrue($user->getUserRoleManager()->hasRole(UserRoleName::User));
    }

    public function testAddingAnExistingRoleKeepsOneCopy(): void
    {
        $user = $this->user([UserRoleName::Admin]);
        $user->getUserRoleManager()->addRole(UserRoleName::Admin);

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->entity->getRoles());
    }

    public function testRoleUserIsNotStored(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->user()->getUserRoleManager()->addRole(UserRoleName::User);
    }

    public function testAddInvalidRoleFails(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->user()->getUserRoleManager()->addRole('admin');
    }
}
