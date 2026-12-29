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
    description: 'Add or remove a role for a user account',
)]
final class PromoteUserCommand extends Command
{
    private const array ALLOWED_ROLES = [
        User::ROLE_CREATOR,
        User::ROLE_GROUP_MANAGER,
        User::ROLE_MODERATOR,
        User::ROLE_ADMIN,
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
            ->addArgument('identifier', InputArgument::REQUIRED, 'E-mail address or username of the user')
            ->addArgument('role', InputArgument::REQUIRED, 'Role to add/remove (ROLE_CREATOR, ROLE_GROUP_MANAGER, ROLE_MODERATOR, ROLE_ADMIN)')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Remove the role instead of adding it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $identifierArgument = $input->getArgument('identifier');
        $roleArgument = $input->getArgument('role');
        $identifier = \is_string($identifierArgument) ? trim($identifierArgument) : '';
        $role = \is_string($roleArgument) ? strtoupper(trim($roleArgument)) : '';

        if (!\in_array($role, self::ALLOWED_ROLES, true)) {
            $io->error(\sprintf('Unknown role "%s". Allowed roles: %s.', $role, implode(', ', self::ALLOWED_ROLES)));

            return Command::FAILURE;
        }

        $user = $this->users->loadUserByIdentifier($identifier);

        if (!$user instanceof User) {
            $io->error(\sprintf('No user found for "%s".', $identifier));

            return Command::FAILURE;
        }

        if ((bool) $input->getOption('remove')) {
            $user->removeRole($role);
            $message = \sprintf('Role %s removed from %s.', $role, $identifier);
        } else {
            $user->addRole($role);
            $message = \sprintf('Role %s granted to %s.', $role, $identifier);
        }

        $this->entityManager->flush();
        $io->success($message);

        return Command::SUCCESS;
    }
}
