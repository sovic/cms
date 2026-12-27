<?php

namespace Sovic\Cms\Tests\Security;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Entity\User;
use Sovic\Cms\Security\LoginFormAuthenticator;
use Sovic\Cms\Security\UserStatusListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

final class UserStatusListenerTest extends TestCase
{
    private function listener(): UserStatusListener
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new UserStatusListener($translator);
    }

    private function event(User $user, ?AuthenticatorInterface $authenticator = null): CheckPassportEvent
    {
        $passport = new SelfValidatingPassport(new UserBadge('user@example.com', static fn() => $user));

        return new CheckPassportEvent($authenticator ?? $this->createStub(LoginFormAuthenticator::class), $passport);
    }

    private function user(bool $enabled, bool $emailVerified): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setIsEnabled($enabled);
        $user->setEmailVerificationDate($emailVerified ? new DateTimeImmutable() : null);

        return $user;
    }

    public function testRunsAfterThePasswordCheck(): void
    {
        // CheckCredentialsListener runs at priority 0
        self::assertLessThan(0, UserStatusListener::Priority);
    }

    public function testEnabledUserPasses(): void
    {
        $this->listener()($this->event($this->user(true, true)));

        $this->addToAssertionCount(1);
    }

    public function testUnverifiedEmailIsRejected(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('user.sign_in.email_not_verified');

        $this->listener()($this->event($this->user(false, false)));
    }

    public function testInactiveAccountIsRejected(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('user.sign_in.account_not_active');

        $this->listener()($this->event($this->user(false, true)));
    }

    public function testOtherAuthenticatorIsCheckedToo(): void
    {
        // remember-me, API tokens, app authenticators
        $authenticator = $this->createStub(AuthenticatorInterface::class);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('user.sign_in.account_not_active');

        $this->listener()($this->event($this->user(false, true), $authenticator));
    }

    public function testDeletedAccountIsRejectedLikeAnUnknownOne(): void
    {
        $user = $this->user(true, true);
        $user->setDeletedAt(new DateTimeImmutable());

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Invalid credentials.');

        $this->listener()($this->event($user));
    }

    public function testOtherUserClassIsIgnored(): void
    {
        $passport = new SelfValidatingPassport(
            new UserBadge('user@example.com', fn() => $this->createStub(UserInterface::class))
        );
        $event = new CheckPassportEvent($this->createStub(AuthenticatorInterface::class), $passport);

        $this->listener()($event);

        $this->addToAssertionCount(1);
    }
}
