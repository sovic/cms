<?php

namespace Sovic\Cms\User;

use DateTimeImmutable;
use LogicException;
use Sovic\Common\Model\AbstractEntityModel;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Email;
use Sovic\Cms\Entity\UserApiToken;

/**
 * @property \Sovic\Cms\Entity\User $entity
 * @method \Sovic\Cms\Entity\User getEntity()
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
     * @param string|null $verificationCode plain code from createEmailVerificationCode(), null without verification
     * @param string|null $verificationUrl absolute link with the code (UserUrlGenerator), null without verification
     */
    public function getRegistrationEmail(
        string  $template = '@CmsBundle/user/emails/sign-up.html.twig',
        ?string $password = null,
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
                'password' => $password,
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

    public function getNewPasswordEmail(
        string $password,
        string $template = '@CmsBundle/user/emails/new-password.html.twig',
    ): Email {
        $entity = $this->entity;

        return (new TemplatedEmail())
            ->addTo($entity->getEmail())
            ->htmlTemplate($template)
            ->subject($this->translator->trans('user.new_password.email.subject', [], 'user-bundle'))
            ->context([
                'password' => $password,
                'subject' => $this->translator->trans('user.new_password.email.subject', [], 'user-bundle'),
                'recipients' => [$entity->getEmail()],
            ]);
    }

    public function delete(): void
    {
        $this->entity->setDeletedAt(new DateTimeImmutable());
        $this->flush();
    }

    // api access tokens
    public function getApiToken(): ?UserApiToken
    {
        return $this->getEntityManager()->find(UserApiToken::class, $this->getId());
    }

    public function createDefaultApiToken(): UserApiToken
    {
        $token = new UserApiToken();
        $token->setUser($this->entity);

        return $token;
    }
    //
}
