<?php

namespace Sovic\Cms\User;

use Symfony\Component\Security\Core\User\UserInterface;

interface UserFactoryInterface
{
    public function loadByAuthUser(UserInterface $user): ?UserModelInterface;

    public function loadByEmail(string $email): ?UserModelInterface;

    public function loadByEmailVerificationCode(string $code): ?UserModelInterface;

    public function loadByEntity(UserEntityInterface $entity): UserModelInterface;

    public function loadByForgotPasswordCode(string $code): ?UserModelInterface;

    public function loadById(int $id): ?UserModelInterface;

    /**
     * A new user with the hashed password, not saved yet (flush() the model).
     */
    public function createNew(string $email, string $password): UserModelInterface;

    public function setEntityClass(string $entityClass): void;

    public function setModelClass(string $modelClass): void;
}
