<?php

namespace Sovic\Cms\Tests\User;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User;
use Sovic\Cms\User\UserCode;
use Sovic\Cms\User\UserFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Codes are looked up by their hash and expire, see UserCode.
 */
final class UserFactoryCodeTest extends TestCase
{
    /**
     * @param array<string, string> $expectedCriteria
     */
    private function factory(User $user, array $expectedCriteria): UserFactory
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(
            static fn(array $criteria) => $criteria === $expectedCriteria ? $user : null
        );
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return new UserFactory(
            $em,
            $this->createStub(MailerInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(UserPasswordHasherInterface::class),
        );
    }

    private function forgotPasswordUser(string $code, ?DateTimeImmutable $createdAt): User
    {
        $user = new User();
        $user->setForgotPasswordCode(UserCode::hash($code));
        $user->setForgotPasswordCodeCreatedAt($createdAt);

        return $user;
    }

    public function testForgotPasswordCodeIsFoundByHash(): void
    {
        $code = UserCode::generate();
        $user = $this->forgotPasswordUser($code, new DateTimeImmutable('-5 minutes'));
        $factory = $this->factory($user, ['forgotPasswordCode' => UserCode::hash($code)]);

        $this->assertSame($user, $factory->loadByForgotPasswordCode($code)?->getEntity());
    }

    public function testStoredHashIsNotAValidCode(): void
    {
        $code = UserCode::generate();
        $user = $this->forgotPasswordUser($code, new DateTimeImmutable('-5 minutes'));
        $factory = $this->factory($user, ['forgotPasswordCode' => UserCode::hash($code)]);

        // a leaked database value used as the link code
        $this->assertNull($factory->loadByForgotPasswordCode(UserCode::hash($code)));
    }

    public function testForgotPasswordCodeExpires(): void
    {
        $code = UserCode::generate();
        $user = $this->forgotPasswordUser($code, new DateTimeImmutable('-' . UserCode::ForgotPasswordLifetime . ' -1 minute'));
        $factory = $this->factory($user, ['forgotPasswordCode' => UserCode::hash($code)]);

        $this->assertNull($factory->loadByForgotPasswordCode($code));
    }

    public function testForgotPasswordCodeWithoutCreationTimeIsInvalid(): void
    {
        $code = UserCode::generate();
        $user = $this->forgotPasswordUser($code, null);
        $factory = $this->factory($user, ['forgotPasswordCode' => UserCode::hash($code)]);

        $this->assertNull($factory->loadByForgotPasswordCode($code));
    }

    public function testForgotPasswordCodeOfDeletedUserIsInvalid(): void
    {
        $code = UserCode::generate();
        $user = $this->forgotPasswordUser($code, new DateTimeImmutable('-5 minutes'));
        $user->setDeletedAt(new DateTimeImmutable());
        $factory = $this->factory($user, ['forgotPasswordCode' => UserCode::hash($code)]);

        $this->assertNull($factory->loadByForgotPasswordCode($code));
    }

    public function testEmailVerificationCodeIsFoundByHash(): void
    {
        $code = UserCode::generate();
        $user = new User();
        $user->setEmailVerificationCode(UserCode::hash($code));
        $factory = $this->factory($user, ['emailVerificationCode' => UserCode::hash($code)]);

        $this->assertSame($user, $factory->loadByEmailVerificationCode($code)?->getEntity());
    }

    public function testEmailVerificationCodeExpires(): void
    {
        $code = UserCode::generate();
        $user = new User();
        $user->setEmailVerificationCode(UserCode::hash($code));
        $user->setCreatedAt(new DateTimeImmutable('-' . UserCode::EmailVerificationLifetime . ' -1 hour'));
        $factory = $this->factory($user, ['emailVerificationCode' => UserCode::hash($code)]);

        $this->assertNull($factory->loadByEmailVerificationCode($code));
    }
}
