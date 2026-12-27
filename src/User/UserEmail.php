<?php

namespace Sovic\Cms\User;

/**
 * One spelling of an e-mail address for storing, lookups and rate limit keys: trimmed and lowercased.
 */
final class UserEmail
{
    // column length of User::$email
    public const int MaxLength = 180;

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
