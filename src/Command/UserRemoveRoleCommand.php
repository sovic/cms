<?php

namespace Sovic\Cms\Command;

use InvalidArgumentException;
use Sovic\Cms\Command\Trait\UserCommandTrait;
use Sovic\Cms\User\UserFactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;

#[AsCommand(name: 'user:remove-role', description: 'Removes a role (ROLE_*) from a user, open sessions of the user end.')]
final class UserRemoveRoleCommand extends Command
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
        $this->addArgument('role', InputArgument::OPTIONAL, 'Role name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $user = $this->loadUserFromInput($input, $output, $this->userFactory);
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $stored = $user->getUserRoleManager()->getRoles();
        $role = $input->getArgument('role');
        if (null === $role) {
            $choices = array_values(array_diff($stored, ['ROLE_USER']));
            if ($choices === []) {
                $output->writeln('User ' . $user->entity->getEmail() . ' has no role to remove.');

                return Command::SUCCESS;
            }
            $question = new ChoiceQuestion(
                'Please select role you want to remove from [' . $user->entity->getEmail() . ']: ',
                $choices,
            );
            $question->setMaxAttempts(3);
            $role = $this->getHelper('question')->ask($input, $output, $question);
        }

        if (!$user->getUserRoleManager()->hasRole($role)) {
            $output->writeln('User ' . $user->entity->getEmail() . ' does not have the ' . $role . ' role.');

            return Command::SUCCESS;
        }
        try {
            $user->getUserRoleManager()->removeRole($role);
        } catch (InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('Role ' . $role . ' has been removed from user ' . $user->entity->getEmail() . '.');

        return Command::SUCCESS;
    }
}
