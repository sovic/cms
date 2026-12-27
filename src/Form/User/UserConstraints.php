<?php

namespace Sovic\Cms\Form\User;

use Sovic\Cms\User\UserEmail;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Field constraints shared by the user forms, so every form checks an e-mail or a password the same way. Messages
 * are Symfony's own (validators domain), custom ones are in translations/validators+intl-icu.*.xlf.
 */
final class UserConstraints
{
    public const int PasswordMinLength = 8;
    // longer passwords are refused by the Symfony password hashers
    public const int PasswordMaxLength = PasswordHasherInterface::MAX_PASSWORD_LENGTH;
    // column lengths of User::$username / User::$displayName
    public const int UsernameMaxLength = 180;
    public const int DisplayNameMaxLength = 255;

    public const string PasswordMismatchMessage = 'user.validation.password_mismatch';
    public const string TermsRequiredMessage = 'user.validation.terms_required';

    /**
     * @return Constraint[]
     */
    public static function email(): array
    {
        return [
            new NotBlank(),
            new Length(max: UserEmail::MaxLength),
            // RFC check by egulias/email-validator
            new Email(mode: Email::VALIDATION_MODE_STRICT),
        ];
    }

    /**
     * A new password (sign up, reset, settings, admin).
     *
     * @return Constraint[]
     */
    public static function newPassword(): array
    {
        return [
            new NotBlank(),
            new Length(min: self::PasswordMinLength, max: self::PasswordMaxLength),
        ];
    }

    /**
     * The current password, only checked against the hash: no minimum, an old password may be shorter.
     *
     * @return Constraint[]
     */
    public static function currentPassword(): array
    {
        return [
            new NotBlank(),
            new Length(max: self::PasswordMaxLength),
        ];
    }

    /**
     * @return Constraint[]
     */
    public static function terms(): array
    {
        return [
            new IsTrue(message: self::TermsRequiredMessage),
        ];
    }
}
