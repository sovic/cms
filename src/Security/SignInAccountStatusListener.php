<?php

namespace Sovic\Cms\Security;

use Sovic\Cms\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rejects a disabled account on sign in (LoginFormAuthenticator) only after the password was checked, so the account
 * state is shown only to someone who knows the password. Unknown e-mails and wrong passwords get the same
 * "Invalid credentials." message, see docs/user.md.
 */
#[AsEventListener(event: CheckPassportEvent::class, priority: self::Priority)]
final readonly class SignInAccountStatusListener
{
    // after CheckCredentialsListener (priority 0), which verifies the password
    public const int Priority = -64;

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        if (!$event->getAuthenticator() instanceof LoginFormAuthenticator) {
            return;
        }

        $user = $event->getPassport()->getUser();
        if (!$user instanceof User || $user->isEnabled()) {
            return;
        }

        $key = $user->getEmailVerificationDate() === null
            ? 'user.sign_in.email_not_verified'
            : 'user.sign_in.account_not_active';

        throw new CustomUserMessageAccountStatusException($this->translator->trans($key, [], 'user-bundle'));
    }
}
