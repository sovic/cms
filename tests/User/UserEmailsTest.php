<?php

namespace Sovic\Cms\Tests\User;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User as UserEntity;
use Sovic\Cms\User\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * No password ever goes into a user e-mail, links do.
 */
final class UserEmailsTest extends TestCase
{
    private function user(?DateTimeImmutable $forgotPasswordCodeCreatedAt = null): User
    {
        $entity = new UserEntity();
        $entity->setEmail('user@example.com');
        $entity->setCreatedAt(new DateTimeImmutable('2026-12-01 10:00'));
        $entity->setForgotPasswordCodeCreatedAt($forgotPasswordCodeCreatedAt);

        $user = User::fromEntity($entity);
        $user->setTranslator(new IdentityTranslator());

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function context(TemplatedEmail $email): array
    {
        return $email->getContext();
    }

    public function testRegistrationEmailHasNoPassword(): void
    {
        $email = $this->user()->getRegistrationEmail(
            '@CmsBundle/user/emails/sign-up.html.twig',
            'code',
            'https://example.com/user/verify-email/code',
        );

        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertArrayNotHasKey('password', $this->context($email));
        self::assertSame('https://example.com/user/verify-email/code', $this->context($email)['email_verification_url']);
    }

    public function testSetPasswordEmailCarriesTheLink(): void
    {
        $createdAt = new DateTimeImmutable('2026-12-27 10:00');
        $email = $this->user($createdAt)->getSetPasswordEmail('code', 'https://example.com/user/new-password/code');

        self::assertInstanceOf(TemplatedEmail::class, $email);
        $context = $this->context($email);
        self::assertSame('@CmsBundle/user/emails/set-password.html.twig', $email->getHtmlTemplate());
        self::assertSame('https://example.com/user/new-password/code', $context['set_password_url']);
        self::assertEquals(new DateTimeImmutable('2026-12-27 11:00'), $context['expiration_date']);
        self::assertArrayNotHasKey('password', $context);
        self::assertSame(['user@example.com'], array_map(static fn($a) => $a->getAddress(), $email->getTo()));
    }

    public function testSetPasswordEmailNeedsACode(): void
    {
        $this->expectException(LogicException::class);

        $this->user()->getSetPasswordEmail('code', 'https://example.com/user/new-password/code');
    }

    public function testPasswordChangedEmailLinksToForgotPassword(): void
    {
        $email = $this->user()->getPasswordChangedEmail('https://example.com/user/forgot-password');

        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertSame('@CmsBundle/user/emails/password-changed.html.twig', $email->getHtmlTemplate());
        self::assertSame('https://example.com/user/forgot-password', $this->context($email)['forgot_password_url']);
        self::assertArrayNotHasKey('password', $this->context($email));
    }
}
