<?php

namespace Sovic\Cms\User;

use InvalidArgumentException;

/**
 * Role logic of one user, on the JSON roles column (User::$roles), the only role system of the package:
 * getRoles() of the entity is what the firewall and access_control read. See UserRoleName, docs/user.md.
 */
class UserRoleManager
{
    public function __construct(private readonly UserModelInterface $user)
    {
    }

    /**
     * All roles of the user, ROLE_USER included.
     *
     * @return string[]
     */
    public function getRoles(): array
    {
        return $this->user->entity->getRoles();
    }

    /**
     * Whether the user has the role (ROLE_USER always).
     */
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles(), true);
    }

    /**
     * Adds a role and saves the user. Open sessions get the new role list on their next request.
     *
     * @throws InvalidArgumentException not a role name, or ROLE_USER (every user has it)
     */
    public function addRole(string $role): void
    {
        $this->assertStorableRole($role);
        $this->user->entity->setRoles([...$this->getRoles(), $role]);
        $this->user->flush();
    }

    /**
     * Removes a role and saves the user. Open sessions of the user end (Symfony compares the roles on refresh).
     *
     * @throws InvalidArgumentException not a role name, or ROLE_USER (every user has it)
     */
    public function removeRole(string $role): void
    {
        $this->assertStorableRole($role);
        $this->user->entity->setRoles(array_diff($this->getRoles(), [$role]));
        $this->user->flush();
    }

    private function assertStorableRole(string $role): void
    {
        UserRoleName::assertName($role);
        if ($role === UserRoleName::User) {
            throw new InvalidArgumentException(UserRoleName::User . ' is given to every user, it is not stored');
        }
    }
}
