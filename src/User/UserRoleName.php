<?php

namespace Sovic\Cms\User;

use InvalidArgumentException;

/**
 * Roles are Symfony role names stored in the JSON column User::$roles, the only role system of the package
 * (getRoles() is what the firewall and access_control read). See docs/user.md.
 */
final class UserRoleName
{
    // every signed-in user has it, it is never stored
    public const string User = 'ROLE_USER';
    public const string Admin = 'ROLE_ADMIN';

    public const string NamePattern = '/^ROLE_[A-Z0-9_]+$/';

    /**
     * @throws InvalidArgumentException not a role name (ROLE_ + upper case letters, digits, underscores)
     */
    public static function assertName(string $role): void
    {
        if (!preg_match(self::NamePattern, $role)) {
            throw new InvalidArgumentException('Invalid role [' . $role . '], expected ROLE_ + A-Z, 0-9, _');
        }
    }

    /**
     * Stored form of a role list: role names only, without ROLE_USER, no duplicates, sorted.
     *
     * @param array $roles
     * @return string[]
     */
    public static function normalize(array $roles): array
    {
        $roles = array_filter(
            $roles,
            static fn(mixed $role): bool => is_string($role) && $role !== self::User && preg_match(self::NamePattern, $role) === 1,
        );
        $roles = array_values(array_unique($roles));
        sort($roles);

        return $roles;
    }
}
