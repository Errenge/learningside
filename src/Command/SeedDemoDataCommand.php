<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Legt Demo-Konten für die lokale Entwicklung an (niemals in Produktion).
 */
#[AsCommand(
    name: 'app:demo:seed',
    description: 'Create demo accounts with test data (dev/test only)',
)]
final class SeedDemoDataCommand extends Command
{
    /**
     * Demo-Konten. Nur für dev/test - Passwörter sind absichtlich dokumentiert.
     *
     * @var list<array{email: string, name: string, password: string, role: string|null}>
     */
    private const array ACCOUNTS = [
        [
            'email' => 'admin@learningside.local',
            'name' => 'Admin (Demo)',
            'password' => 'Admin!Test2026',
            'role' => User::ROLE_ADMIN,
        ],
        [
            'email' => 'azubi@learningside.local',
            'name' => 'Azubi (Demo)',
            'password' => 'Azubi!Test2026',
            'role' => null,
        ],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            $io->error(\sprintf('Demo data must not be created in the "%s" environment.', $this->environment));

            return Command::FAILURE;
        }

        $rows = [];
        $created = 0;

        foreach (self::ACCOUNTS as $account) {
            $existing = $this->users->findOneByEmail($account['email']);

            if (null !== $existing) {
                $rows[] = [$account['email'], implode(', ', $existing->getRoles()), 'bereits vorhanden'];
                continue;
            }

            $user = new User($account['email'], $account['name']);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $account['password']));
            $user->markEmailVerified();

            if (null !== $account['role']) {
                $user->addRole($account['role']);
            }

            $this->entityManager->persist($user);
            ++$created;

            $rows[] = [$account['email'], implode(', ', $user->getRoles()), 'neu angelegt'];
        }

        $this->entityManager->flush();

        $io->table(['E-Mail', 'Rollen', 'Status'], $rows);

        $io->success(\sprintf('%d Demo-Konto/-Konten neu angelegt (%s).', $created, $this->environment));

        $io->writeln('<comment>Passwörter (nur dev/test):</comment>');
        foreach (self::ACCOUNTS as $account) {
            $io->writeln(\sprintf('  %s  →  %s', $account['email'], $account['password']));
        }

        return Command::SUCCESS;
    }
}
