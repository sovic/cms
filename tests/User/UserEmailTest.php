<?php

namespace Sovic\Cms\Tests\User;

use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User;
use Sovic\Cms\User\UserEmail;

final class UserEmailTest extends TestCase
{
    public function testNormalizeTrimsAndLowercases(): void
    {
        self::assertSame('user@example.com', UserEmail::normalize("  User@Example.COM \n"));
    }

    public function testNormalizeLowercasesNonAscii(): void
    {
        self::assertSame('žluťoučký@example.com', UserEmail::normalize('ŽLUŤOUČKÝ@example.com'));
    }

    public function testEntityStoresTheNormalizedEmail(): void
    {
        $user = new User();
        $user->setEmail(' User@Example.com ');

        self::assertSame('user@example.com', $user->getEmail());
    }
}
