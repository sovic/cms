<?php

namespace Sovic\Cms\Command;

use InvalidArgumentException;
use Sovic\Cms\Command\Trait\UserCommandTrait;
use Sovic\Cms\Command\Trait\UserPasswordInputTrait;
use Sovic\Cms\User\UserFactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'user:set-password', description: 'Sets a user password, asked with a hidden prompt or generated (--generate).')]
class UserSetPasswordCommand extends Command
{
    use UserCommandTrait;
    use UserPasswordInputTrait;

    public function __construct(
        private readonly UserFactoryInterface        $userFactory,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'User id/e-mail');
        $this->addOption('generate', null, InputOption::VALUE_NONE, 'Generate a random password and print it once');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $user = $this->loadUserFromInput($input, $output, $this->userFactory);
            $generate = (bool) $input->getOption('generate');
            $password = $generate ? $this->generatePassword() : $this->askPassword($input, $output);
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $entity = $user->getEntity();
        $entity->setPassword($this->passwordHasher->hashPassword($entity, $password));
        // other sessions and remember-me cookies of the user end, a pending forgot password link too
        $user->clearForgotPasswordCode();

        $output->writeln('Password for user ' . $entity->getEmail() . ' has been set.');
        if ($generate) {
            $output->writeln('Generated password (shown once): ' . $password);
        }

        return Command::SUCCESS;
    }
}
