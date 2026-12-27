<?php

namespace Sovic\Cms\Tests\Repository;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User;
use Sovic\Cms\Repository\UserRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * refreshUser() runs for every request of an open session, a user that may not sign in anymore is signed out.
 * The repository is a partial mock (find / findOneBy stubbed), PHPUnit has no partial stub.
 */
#[AllowMockObjectsWithoutExpectations]
final class UserRepositoryTest extends TestCase
{
    private function repository(?User $found): UserRepository
    {
        $repository = $this->createPartialMock(UserRepository::class, ['find', 'findOneBy']);
        $repository->method('find')->willReturn($found);
        $repository->method('findOneBy')->willReturn($found);

        return $repository;
    }

    private function user(bool $enabled = true, bool $deleted = false): User
    {
        $user = new User();
        $user->setId(7);
        $user->setEmail('user@example.com');
        $user->setIsEnabled($enabled);
        $user->setDeletedAt($deleted ? new DateTimeImmutable() : null);

        return $user;
    }

    public function testRefreshReturnsTheCurrentDatabaseState(): void
    {
        $fresh = $this->user();

        self::assertSame($fresh, $this->repository($fresh)->refreshUser($this->user()));
    }

    public function testRefreshSignsOutDisabledUser(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->repository($this->user(enabled: false))->refreshUser($this->user());
    }

    public function testRefreshSignsOutDeletedUser(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->repository($this->user(deleted: true))->refreshUser($this->user());
    }

    public function testRefreshSignsOutRemovedUser(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->repository(null)->refreshUser($this->user());
    }

    public function testRefreshRejectsOtherUserClass(): void
    {
        $this->expectException(UnsupportedUserException::class);

        $this->repository(null)->refreshUser(new InMemoryUser('user@example.com', null));
    }

    public function testLoadDoesNotFindDeletedUser(): void
    {
        $this->expectException(UserNotFoundException::class);

        $this->repository($this->user(deleted: true))->loadUserByIdentifier('user@example.com');
    }

    public function testLoadFindsDisabledUser(): void
    {
        // rejected later, after the password check (UserStatusListener)
        $user = $this->user(enabled: false);

        self::assertSame($user, $this->repository($user)->loadUserByIdentifier('user@example.com'));
    }

    public function testSupportsCmsUser(): void
    {
        self::assertTrue($this->repository(null)->supportsClass(User::class));
        self::assertFalse($this->repository(null)->supportsClass(InMemoryUser::class));
    }
}
