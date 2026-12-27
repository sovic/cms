<?php

namespace Sovic\Cms\User;

/**
 * Single-purpose codes of the user flows (e-mail verification, forgot password), see docs/user.md.
 *
 * The plain code goes only into the e-mail link, the database stores its SHA-256 hash (64 hex characters), so a leaked
 * database does not give usable links. Codes are looked up by the hash.
 */
final class UserCode
{
    // a forgot password code is valid this long after it was created (forgotPasswordCodeCreatedAt)
    public const string ForgotPasswordLifetime = '1 hour';

    // an e-mail verification code is valid this long after the account was created (createdAt)
    public const string EmailVerificationLifetime = '7 days';

    /**
     * 32 hex characters (128 random bits), matches the route requirement [A-Za-z0-9]{32}.
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
