<?php

namespace Sovic\Cms\Tests\User;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User as UserEntity;
use Sovic\Cms\User\User;

final class UserModelTest extends TestCase
{
    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function accountStates(): iterable
    {
        yield 'enabled' => [true, false, true];
        yield 'disabled' => [false, false, false];
        yield 'enabled but deleted' => [true, true, false];
        yield 'disabled and deleted' => [false, true, false];
    }

    #[DataProvider('accountStates')]
    public function testCanSignIn(bool $enabled, bool $deleted, bool $expected): void
    {
        $entity = new UserEntity();
        $entity->setIsEnabled($enabled);
        $entity->setDeletedAt($deleted ? new DateTimeImmutable() : null);

        self::assertSame($expected, User::fromEntity($entity)->canSignIn());
    }

    public function testFromEntityWrapsTheEntity(): void
    {
        $entity = new UserEntity();

        self::assertSame($entity, User::fromEntity($entity)->getEntity());
    }
}
