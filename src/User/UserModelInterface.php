<?php

namespace Sovic\Cms\User;

use Symfony\Component\Mime\Email;

/**
 * @property UserEntityInterface|\Sovic\Cms\Entity\User $entity
 */
interface UserModelInterface
{
    public function getEntity();

    public function getId(): int;

    public function getUserRoleManager(): UserRoleManager;

    /**
     * Saves the entity (AbstractEntityModel).
     */
    public function flush(): void;

    /**
     * Returns the plain code, only its hash is stored, see UserCode.
     */
    public function createEmailVerificationCode(): string;

    public function setEmailVerified(): void;

    public function isEmailVerified(): bool;

    public function canSignIn(): bool;

    public function setEnabled(bool $enabled): void;

    public function activate(): void;

    /**
     * Returns the plain code, only its hash and creation time are stored, see UserCode.
     */
    public function createForgotPasswordCode(): string;

    public function clearForgotPasswordCode(): void;

    public function getRegistrationEmail(
        string  $template,
        ?string $verificationCode = null,
        ?string $verificationUrl = null,
    ): Email;

    public function getForgotPasswordEmail(string $code, string $url, string $template): Email;

    public function getSetPasswordEmail(string $code, string $url, string $template): Email;

    public function getPasswordChangedEmail(string $forgotPasswordUrl, string $template): Email;
}
