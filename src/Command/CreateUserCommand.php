<?php

declare(strict_types=1);

namespace App\Command;

use App\Dto\PasswordPolicyInput;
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
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:create',
    description: 'Create a verified user account (e.g. the admin account)',
)]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'E-Mail address of the new account')
            ->addArgument('display-name', InputArgument::OPTIONAL, 'Display name (defaults to the part before @)')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Grant ROLE_ADMIN');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->isInteractive()) {
            $io->error('This command must be run interactively (password prompt).');

            return Command::FAILURE;
        }

        $emailArgument = $input->getArgument('email');
        if (!\is_string($emailArgument) || '' === trim($emailArgument)) {
            $io->error('Please provide a valid e-mail address.');

            return Command::FAILURE;
        }
        $email = trim($emailArgument);

        if (null !== $this->users->findOneByEmail($email)) {
            $io->error(\sprintf('A user with the e-mail address "%s" already exists.', $email));

            return Command::FAILURE;
        }

        $displayName = $input->getArgument('display-name');
        if (!\is_string($displayName) || '' === trim($displayName)) {
            $displayName = mb_substr($email, 0, (int) mb_strpos($email, '@'));
        }

        $password = $io->askHidden('Password (input is hidden)');
        if (!\is_string($password)) {
            $io->error('No password provided.');

            return Command::FAILURE;
        }

        $passwordInput = new PasswordPolicyInput();
        $passwordInput->plainPassword = $password;

        $violations = $this->validator->validate($passwordInput);
        if (0 < $violations->count()) {
            $io->error((string) $violations->get(0)->getMessage());

            return Command::FAILURE;
        }

        $user = new User($email, trim($displayName));
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->markEmailVerified();

        if ($input->getOption('admin')) {
            $user->addRole(User::ROLE_ADMIN);
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(\sprintf('User "%s" created (roles: %s).', $user->getEmail(), implode(', ', $user->getRoles())));

        return Command::SUCCESS;
    }
}
