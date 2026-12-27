<?php

namespace Sovic\Cms\Command;

use InvalidArgumentException;
use Sovic\Cms\Command\Trait\UserCommandTrait;
use Sovic\Cms\User\UserFactoryInterface;
use Sovic\Cms\User\UserRoleName;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;

#[AsCommand(name: 'user:assign-role', description: 'Adds a role (ROLE_*) to a user, asks for the user and role when not given.')]
final class UserAssignRoleCommand extends Command
{
    use UserCommandTrait;

    public function __construct(
        private readonly UserFactoryInterface $userFactory
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::OPTIONAL, 'User id/e-mail');
        $this->addArgument('role', InputArgument::OPTIONAL, 'Role name, e.g. ' . UserRoleName::Admin);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $user = $this->loadUserFromInput($input, $output, $this->userFactory);
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $role = $input->getArgument('role');
        if (null === $role) {
            $question = new ChoiceQuestion(
                'Please select role you want to assign to [' . $user->entity->getEmail() . ']: ',
                [UserRoleName::Admin],
                0
            );
            $question->setErrorMessage('Invalid role: %s.');
            $question->setMaxAttempts(3);
            $role = $this->getHelper('question')->ask($input, $output, $question);
        }

        if ($user->getUserRoleManager()->hasRole($role)) {
            $output->writeln('User ' . $user->entity->getEmail() . ' already has the ' . $role . ' role.');

            return Command::SUCCESS;
        }
        try {
            $user->getUserRoleManager()->addRole($role);
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('User ' . $user->entity->getEmail() . ' has been granted ' . $role . ' role.');

        return Command::SUCCESS;
    }
}
