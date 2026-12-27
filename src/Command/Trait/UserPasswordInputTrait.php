<?php

namespace Sovic\Cms\Command\Trait;

use InvalidArgumentException;
use Sovic\Cms\Form\User\UserConstraints;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * Passwords in commands: asked with a hidden prompt (never a command argument, those end up in the shell history and
 * the process list) or generated.
 */
trait UserPasswordInputTrait
{
    private function generatePassword(): string
    {
        // 24 characters, 144 bits
        return rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }

    /**
     * @throws InvalidArgumentException no input, too short / long, the two entries differ
     */
    private function askPassword(InputInterface $input, OutputInterface $output): string
    {
        if (!$input->isInteractive()) {
            throw new InvalidArgumentException('The password is asked interactively, use --generate without a terminal');
        }
        $helper = $this->getHelper('question');

        $question = new Question('New password: ');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $password = (string) $helper->ask($input, $output, $question);

        $length = strlen($password);
        if ($length < UserConstraints::PasswordMinLength || $length > UserConstraints::PasswordMaxLength) {
            throw new InvalidArgumentException(sprintf(
                'The password must have %d to %d characters',
                UserConstraints::PasswordMinLength,
                UserConstraints::PasswordMaxLength,
            ));
        }

        $question = new Question('Repeat the password: ');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        if (!hash_equals($password, (string) $helper->ask($input, $output, $question))) {
            throw new InvalidArgumentException('The passwords do not match');
        }

        return $password;
    }
}
