<?php

namespace Sovic\Cms\Repository;

use Doctrine\ORM\EntityRepository;
use Exception;
use RuntimeException;
use Sovic\Cms\Entity\User;
use Sovic\Cms\User\User as UserModel;
use Sovic\Cms\User\UserEmail;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Also the user provider behind the Doctrine entity provider (security.yaml `entity: class: Sovic\Cms\Entity\User`):
 * EntityUserProvider hands refreshUser() to the repository when it implements UserProviderInterface.
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 *
 * @implements UserProviderInterface<User>
 */
class UserRepository extends EntityRepository implements PasswordUpgraderInterface, UserProviderInterface
{
    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(
                sprintf('Instances of "%s" are not supported.', get_class($user))
            );
        }
        $user->setPassword($newHashedPassword);
        try {
            $this->getEntityManager()->persist($user);
            $this->getEntityManager()->flush();
        } catch (Exception $e) {
            throw new RuntimeException('Unable to upgrade password', 0, $e);
        }
    }

    /**
     * Reloads the session user on every request. A deleted or disabled account is "not found", so Symfony removes the
     * token and the open session is signed out on its next request.
     */
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $refreshedUser = $this->find($user->getId());
        if ($refreshedUser === null || !UserModel::fromEntity($refreshedUser)->canSignIn()) {
            $e = new UserNotFoundException('User not found or not allowed to sign in.');
            $e->setUserIdentifier($user->getUserIdentifier());

            throw $e;
        }

        return $refreshedUser;
    }

    /**
     * Used when the entity provider has no `property` (or by an app). Deleted accounts are not found, a disabled one is
     * loaded and rejected after the password check (UserStatusListener), so its state is not revealed.
     */
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = $this->findOneBy(['email' => UserEmail::normalize($identifier)]);
        if ($user === null || $user->getDeletedAt() !== null) {
            $e = new UserNotFoundException();
            $e->setUserIdentifier($identifier);

            throw $e;
        }

        return $user;
    }

    public function supportsClass(string $class): bool
    {
        return $class === User::class || is_subclass_of($class, User::class);
    }
}
