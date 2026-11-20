<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:user:promote',
    description: 'Add or remove a role (ROLE_ADMIN, ROLE_MODERATOR, ROLE_CREATOR) for a user',
)]
final class PromoteUserCommand extends Command
{
    /**
     * @var list<string>
     */
    private const array ASSIGNABLE_ROLES = [
        User::ROLE_ADMIN,
        User::ROLE_MODERATOR,
        User::ROLE_CREATOR,
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'E-Mail address of the user')
            ->addArgument('role', InputArgument::REQUIRED, 'Role to add/remove (ROLE_ADMIN, ROLE_MODERATOR, ROLE_CREATOR)')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Remove the role instead of adding it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $emailArgument = $input->getArgument('email');
        $roleArgument = $input->getArgument('role');

        if (!\is_string($emailArgument) || !\is_string($roleArgument)
            || '' === trim($emailArgument) || '' === trim($roleArgument)) {
            $io->error('Please provide an e-mail address and a role.');

            return Command::FAILURE;
        }

        $email = trim($emailArgument);
        $role = mb_strtoupper(trim($roleArgument));

        if (!\in_array($role, self::ASSIGNABLE_ROLES, true)) {
            $io->error(\sprintf('Unknown role "%s". Allowed: %s', $role, implode(', ', self::ASSIGNABLE_ROLES)));

            return Command::FAILURE;
        }

        $user = $this->users->findOneByEmail($email);
        if (null === $user) {
            $io->error(\sprintf('No user found with e-mail address "%s".', $email));

            return Command::FAILURE;
        }

        if ($input->getOption('remove')) {
            $user->removeRole($role);
            $message = \sprintf('Role "%s" removed from "%s".', $role, $user->getEmail());
        } else {
            $user->addRole($role);
            $message = \sprintf('Role "%s" added to "%s".', $role, $user->getEmail());
        }

        $this->entityManager->flush();
        $io->success($message);

        return Command::SUCCESS;
    }
}
