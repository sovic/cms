<?php

namespace Sovic\Cms\Security;

use Sovic\Cms\Entity\User;
use Sovic\Cms\User\User as UserModel;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rejects an account that may not sign in (Sovic\Cms\User\User::canSignIn(): disabled or deleted) for every
 * authenticator: the sign-in form, remember-me cookies, API tokens and app authenticators. Open sessions are signed out
 * by UserRepository::refreshUser(), see docs/user.md.
 *
 * It runs after the password check, so the sign-in form shows the account state only to someone who knows the
 * password. Unknown e-mails and wrong passwords get the same "Invalid credentials." message.
 */
#[AsEventListener(event: CheckPassportEvent::class, priority: self::Priority)]
final readonly class UserStatusListener
{
    // after CheckCredentialsListener (priority 0), which verifies the password
    public const int Priority = -64;

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();
        if (!$user instanceof User || UserModel::fromEntity($user)->canSignIn()) {
            return;
        }

        // a deleted account looks like an unknown one (LoginFormAuthenticator fails it before the password check)
        if ($user->getDeletedAt() !== null) {
            throw new CustomUserMessageAccountStatusException('Invalid credentials.');
        }

        $key = $user->getEmailVerificationDate() === null
            ? 'user.sign_in.email_not_verified'
            : 'user.sign_in.account_not_active';

        throw new CustomUserMessageAccountStatusException($this->translator->trans($key, [], 'user-bundle'));
    }
}
