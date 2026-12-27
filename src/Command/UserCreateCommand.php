<?php

namespace Sovic\Cms\Command;

use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use InvalidArgumentException;
use Sovic\Cms\Command\Trait\UserPasswordInputTrait;
use Sovic\Cms\User\UserEmail;
use Sovic\Cms\User\UserFactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'user:create', description: 'Creates an enabled user with a verified e-mail and a generated (or asked) password.')]
class UserCreateCommand extends Command
{
    use UserPasswordInputTrait;

    public function __construct(
        private readonly UserFactoryInterface $userFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'User e-mail');
        $this->addOption('ask-password', null, InputOption::VALUE_NONE, 'Ask for the password (hidden) instead of generating one');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = UserEmail::normalize((string) $input->getArgument('email'));
        if (mb_strlen($email) > UserEmail::MaxLength || !(new EmailValidator())->isValid($email, new RFCValidation())) {
            $output->writeln('<error>Invalid e-mail</error>');

            return Command::FAILURE;
        }

        if ($this->userFactory->loadByEmail($email)) {
            $output->writeln('<error>User already exists</error>');

            return Command::FAILURE;
        }

        $askPassword = (bool) $input->getOption('ask-password');
        try {
            $password = $askPassword ? $this->askPassword($input, $output) : $this->generatePassword();
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $user = $this->userFactory->createNew($email, $password);
        $user->flush();
        $user->activate();

        $output->writeln('User ' . $email . ' has been created.');
        if (!$askPassword) {
            $output->writeln('Generated password (shown once): ' . $password);
        }

        return Command::SUCCESS;
    }
}
