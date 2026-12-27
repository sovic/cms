<?php

namespace Sovic\Cms\User;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use LogicException;
use Sovic\Common\Model\AbstractEntityModel;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Email;
use Sovic\Cms\Entity\User as UserEntity;
use Sovic\Cms\Entity\UserApiToken;
use SortDirection;

/**
 * @property UserEntity $entity
 * @method UserEntity getEntity()
 */
class User extends AbstractEntityModel implements UserModelInterface
{
    protected UserRoleManager $userRoleManager;

    public function getId(): int
    {
        return $this->entity->getId();
    }

    public function getUserRoleManager(): UserRoleManager
    {
        if (!isset($this->userRoleManager)) {
            $this->userRoleManager = new UserRoleManager($this);
        }

        return $this->userRoleManager;
    }

    /**
     * Creates a new e-mail verification code, stores its hash and returns the plain code for the e-mail link.
     */
    public function createEmailVerificationCode(): string
    {
        $code = UserCode::generate();
        $this->entity->setEmailVerificationCode(UserCode::hash($code));
        $this->flush();

        return $code;
    }

    public function setEmailVerified(): void
    {
        $entity = $this->entity;

        $entity->setEmailVerificationCode(null);
        $entity->setEmailVerificationDate(new DateTimeImmutable());

        $this->flush();
    }

    public function isEmailVerified(): bool
    {
        return $this->entity->getEmailVerificationDate() !== null;
    }

    /**
     * The account may be signed in: enabled and not deleted. Checked on sign in, remember-me and for every request of
     * an open session (UserStatusListener, UserRepository::refreshUser()).
     */
    public function canSignIn(): bool
    {
        return $this->entity->isEnabled() && $this->entity->getDeletedAt() === null;
    }

    /**
     * Model without an entity manager and translator, for read-only checks where only the entity is at hand (security
     * listeners, repositories). Use UserFactoryInterface for anything that saves or sends e-mails.
     */
    public static function fromEntity(UserEntity $entity): self
    {
        $model = new self();
        $model->setEntity($entity);

        return $model;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->entity->setIsEnabled($enabled);
        $this->flush();
    }

    public function activate(): void
    {
        $this->setEmailVerified();
        $this->setEnabled(true);
    }

    /**
     * Creates a new forgot password code (replaces a previous one), stores its hash and creation time and returns the
     * plain code for the e-mail link. It expires after UserCode::ForgotPasswordLifetime.
     */
    public function createForgotPasswordCode(): string
    {
        $code = UserCode::generate();
        $this->entity->setForgotPasswordCode(UserCode::hash($code));
        $this->entity->setForgotPasswordCodeCreatedAt(new DateTimeImmutable());
        $this->flush();

        return $code;
    }

    /**
     * Invalidates a pending forgot password link: after the password was reset or changed, or after a sign in.
     */
    public function clearForgotPasswordCode(): void
    {
        $this->entity->setForgotPasswordCode(null);
        $this->entity->setForgotPasswordCodeCreatedAt(null);
        $this->flush();
    }

    /**
     * No password in the e-mail: the user chose it, an account created for someone gets getSetPasswordEmail().
     *
     * @param string|null $verificationCode plain code from createEmailVerificationCode(), null without verification
     * @param string|null $verificationUrl absolute link with the code (UserUrlGenerator), null without verification
     */
    public function getRegistrationEmail(
        string  $template = '@CmsBundle/user/emails/sign-up.html.twig',
        ?string $verificationCode = null,
        ?string $verificationUrl = null,
    ): Email {
        $entity = $this->entity;
        $isVerified = $entity->getEmailVerificationDate() !== null;
        $subject = $this->translator->trans('user.sign_up.email.subject', [], 'user-bundle');

        return (new TemplatedEmail())
            ->addTo($entity->getEmail())
            ->htmlTemplate($template)
            ->subject($subject)
            ->context([
                'email_verification_code' => $isVerified ? null : $verificationCode,
                'email_verification_url' => $isVerified ? null : $verificationUrl,
                'expiration_date' => $entity->getCreatedAt()->modify('+' . UserCode::EmailVerificationLifetime),
                'subject' => $subject,
                'recipients' => [$entity->getEmail()],
            ]);
    }

    /**
     * @param string $code plain code from createForgotPasswordCode()
     * @param string $url absolute link with the code (UserUrlGenerator)
     */
    public function getForgotPasswordEmail(
        string $code,
        string $url,
        string $template = '@CmsBundle/user/emails/forgot-password.html.twig',
    ): Email {
        $entity = $this->entity;
        $createdAt = $entity->getForgotPasswordCodeCreatedAt();
        if ($createdAt === null) {
            throw new LogicException('Forgot password code is not set');
        }
        $subject = $this->translator->trans('user.forgot_password.email.subject', [], 'user-bundle');

        return (new TemplatedEmail())
            ->addTo($entity->getEmail())
            ->htmlTemplate($template)
            ->subject($subject)
            ->context([
                'expiration_date' => $createdAt->modify('+' . UserCode::ForgotPasswordLifetime),
                'forgot_password_code' => $code,
                'forgot_password_url' => $url,
                'subject' => $subject,
                'recipients' => [$entity->getEmail()],
            ]);
    }

    /**
     * Link to set a password, for an account an administrator created or a password an administrator reset; the
     * password itself is never e-mailed. The link is a forgot password link (user:new-password), it expires after
     * UserCode::ForgotPasswordLifetime, then the user asks for a new one on the forgot password page.
     *
     * @param string $code plain code from createForgotPasswordCode()
     * @param string $url absolute link with the code (UserUrlGenerator, route user:new-password)
     */
    public function getSetPasswordEmail(
        string $code,
        string $url,
        string $template = '@CmsBundle/user/emails/set-password.html.twig',
    ): Email {
        $entity = $this->entity;
        $createdAt = $entity->getForgotPasswordCodeCreatedAt();
        if ($createdAt === null) {
            throw new LogicException('Forgot password code is not set');
        }
        $subject = $this->translator->trans('user.set_password.email.subject', [], 'user-bundle');

        return (new TemplatedEmail())
            ->addTo($entity->getEmail())
            ->htmlTemplate($template)
            ->subject($subject)
            ->context([
                'expiration_date' => $createdAt->modify('+' . UserCode::ForgotPasswordLifetime),
                'set_password_code' => $code,
                'set_password_url' => $url,
                'subject' => $subject,
                'recipients' => [$entity->getEmail()],
            ]);
    }

    /**
     * Notice after the password was changed (settings, reset link), so the owner notices a change they did not make.
     *
     * @param string $forgotPasswordUrl absolute link to user:forgot-password (UserUrlGenerator)
     */
    public function getPasswordChangedEmail(
        string $forgotPasswordUrl,
        string $template = '@CmsBundle/user/emails/password-changed.html.twig',
    ): Email {
        $entity = $this->entity;
        $subject = $this->translator->trans('user.password_changed.email.subject', [], 'user-bundle');

        return (new TemplatedEmail())
            ->addTo($entity->getEmail())
            ->htmlTemplate($template)
            ->subject($subject)
            ->context([
                'changed_at' => new DateTimeImmutable(),
                'forgot_password_url' => $forgotPasswordUrl,
                'subject' => $subject,
                'recipients' => [$entity->getEmail()],
            ]);
    }

    public function delete(): void
    {
        $this->entity->setDeletedAt(new DateTimeImmutable());
        $this->flush();
    }

    // api access tokens
    /**
     * The newest API token of this user, null without one. It may be expired, check getExpirationDate().
     */
    public function getApiToken(): ?UserApiToken
    {
        /** @var EntityRepository<UserApiToken> $repo */
        $repo = $this->getEntityManager()->getRepository(UserApiToken::class);

        return $repo->findOneBy(['user' => $this->entity], ['id' => SortDirection::Descending]);
    }

    public function createDefaultApiToken(): UserApiToken
    {
        $token = new UserApiToken();
        $token->setUser($this->entity);

        return $token;
    }
    //
}
