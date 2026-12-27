<?php

namespace Sovic\Cms\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Command\UserAssignRoleCommand;
use Sovic\Cms\Command\UserCreateCommand;
use Sovic\Cms\Command\UserRemoveRoleCommand;
use Sovic\Cms\Command\UserSetPasswordCommand;
use Sovic\Cms\Entity\User as UserEntity;
use Sovic\Cms\User\User;
use Sovic\Cms\User\UserFactoryInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserCommandsTest extends TestCase
{
    private UserEntity $entity;
    private User $user;

    protected function setUp(): void
    {
        $this->entity = new UserEntity();
        $this->entity->setId(7);
        $this->entity->setEmail('user@example.com');
        $this->entity->setPassword('old-hash');
        $this->user = User::fromEntity($this->entity);
        $this->user->setEntityManager($this->createStub(EntityManagerInterface::class));
    }

    private function factory(?User $found, ?User $created = null): UserFactoryInterface
    {
        $factory = $this->createStub(UserFactoryInterface::class);
        $factory->method('loadByEmail')->willReturn($found);
        $factory->method('loadById')->willReturn($found);
        if ($created !== null) {
            $factory->method('createNew')->willReturnCallback(function (string $email, string $password) use ($created) {
                $created->entity->setEmail($email);
                $created->entity->setPassword('hash:' . $password);

                return $created;
            });
        }

        return $factory;
    }

    private function hasher(): UserPasswordHasherInterface
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(static fn($user, string $password) => 'hash:' . $password);

        return $hasher;
    }

    private function tester(Command $command): CommandTester
    {
        $application = new Application();
        $application->addCommand($command);

        return new CommandTester($application->find((string) $command->getName()));
    }

    public function testSetPasswordAsksHidden(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));
        $tester->setInputs(['new-secret-1', 'new-secret-1']);

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => 'user@example.com']));
        self::assertSame('hash:new-secret-1', $this->entity->getPassword());
        self::assertStringNotContainsString('new-secret-1', $tester->getDisplay());
    }

    public function testSetPasswordNoLongerTakesThePasswordAsArgument(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));

        $this->expectException(InvalidArgumentException::class);
        $tester->execute(['id' => 'user@example.com', 'password' => 'in-the-shell-history']);
    }

    public function testSetPasswordRejectsMismatch(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));
        $tester->setInputs(['new-secret-1', 'new-secret-2']);

        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'user@example.com']));
        self::assertSame('old-hash', $this->entity->getPassword());
    }

    public function testSetPasswordRejectsShortPassword(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));
        $tester->setInputs(['short']);

        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'user@example.com']));
        self::assertSame('old-hash', $this->entity->getPassword());
    }

    public function testSetPasswordNonInteractiveNeedsGenerate(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));

        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'user@example.com'], ['interactive' => false]));
    }

    public function testSetPasswordGenerates(): void
    {
        $tester = $this->tester(new UserSetPasswordCommand($this->factory($this->user), $this->hasher()));

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => 'user@example.com', '--generate' => true], ['interactive' => false]));
        self::assertMatchesRegularExpression('/shown once\): ([A-Za-z0-9_-]{24})$/m', $tester->getDisplay());
        preg_match('/shown once\): (\S+)/', $tester->getDisplay(), $m);
        self::assertSame('hash:' . $m[1], $this->entity->getPassword());
    }

    public function testCreateGeneratesARandomPassword(): void
    {
        $created = User::fromEntity(new UserEntity());
        $created->setEntityManager($this->createStub(EntityManagerInterface::class));
        $tester = $this->tester(new UserCreateCommand($this->factory(null, $created)));

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => ' New@Example.com ']));
        self::assertSame('new@example.com', $created->entity->getEmail());
        self::assertTrue($created->entity->isEnabled());
        self::assertMatchesRegularExpression('/shown once\): [A-Za-z0-9_-]{24}$/m', $tester->getDisplay());
    }

    public function testCreateRejectsInvalidEmail(): void
    {
        $tester = $this->tester(new UserCreateCommand($this->factory(null)));

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'not-an-email']));
    }

    public function testCreateRejectsExistingUser(): void
    {
        $tester = $this->tester(new UserCreateCommand($this->factory($this->user)));

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'user@example.com']));
    }

    public function testAssignRoleStoresItInTheRolesColumn(): void
    {
        $tester = $this->tester(new UserAssignRoleCommand($this->factory($this->user)));

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => 'user@example.com', 'role' => 'ROLE_ADMIN']));
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $this->entity->getRoles());
    }

    public function testAssignRoleRejectsInvalidName(): void
    {
        $tester = $this->tester(new UserAssignRoleCommand($this->factory($this->user)));

        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'user@example.com', 'role' => 'admin']));
        self::assertSame(['ROLE_USER'], $this->entity->getRoles());
    }

    public function testRemoveRole(): void
    {
        $this->entity->setRoles(['ROLE_ADMIN']);
        $tester = $this->tester(new UserRemoveRoleCommand($this->factory($this->user)));

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => 'user@example.com', 'role' => 'ROLE_ADMIN']));
        self::assertSame(['ROLE_USER'], $this->entity->getRoles());
    }
}
