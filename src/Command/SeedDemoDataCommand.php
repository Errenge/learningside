<?php

declare(strict_types=1);

namespace App\Command;

use App\Dev\DemoAccounts;
use App\Dev\DemoExerciseSeeder;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\LearningGroupKind;
use App\Repository\LearningGroupRepository;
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
 * Creates demo accounts for local development (never in production).
 */
#[AsCommand(
    name: 'app:demo:seed',
    description: 'Create demo accounts with test data (dev/test only)',
)]
final class SeedDemoDataCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly DemoExerciseSeeder $demoExercises,
        private readonly LearningGroupRepository $groups,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!DemoAccounts::isAllowedEnvironment($this->environment)) {
            $io->error(\sprintf('Demo data must not be created in the "%s" environment.', $this->environment));

            return Command::FAILURE;
        }

        $rows = [];
        $created = 0;
        /** @var list<string> $createdEmails */
        $createdEmails = [];

        foreach (DemoAccounts::ACCOUNTS as $account) {
            $existing = $this->users->findOneByEmail($account['email']);

            if (null !== $existing) {
                $rows[] = [$account['email'], implode(', ', $existing->getRoles()), 'already exists'];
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
            $createdEmails[] = $account['email'];

            $rows[] = [$account['email'], implode(', ', $user->getRoles()), 'created'];
        }

        $this->entityManager->flush();

        $teacher = $this->users->findOneByEmail('lehrer@learningside.local');
        $groupStatus = 'skipped';
        $groupName = 'Demo-Gruppe FIAE';

        if ($teacher instanceof User) {
            $existingGroup = $this->groups->findOneBy(['manager' => $teacher, 'name' => $groupName]);

            if (null === $existingGroup) {
                $this->entityManager->persist(new LearningGroup($groupName, LearningGroupKind::School, $teacher, '2026'));
                $this->entityManager->flush();
                $groupStatus = 'created';
            } else {
                $groupStatus = 'already exists';
            }
        }

        $io->table(['E-mail', 'Roles', 'Status'], $rows);
        $io->table(['Demo group', 'Manager', 'Status'], [[$groupName, 'lehrer@learningside.local', $groupStatus]]);

        if ([] !== $createdEmails) {
            $io->writeln('<comment>Passwords for newly created accounts (dev/test only):</comment>');
            foreach (DemoAccounts::ACCOUNTS as $account) {
                if (\in_array($account['email'], $createdEmails, true)) {
                    $io->writeln(\sprintf('  %s  →  %s', $account['email'], $account['password']));
                }
            }
        }

        $scenarios = $this->demoExercises->seed();
        $io->table(['Slug', 'Status', 'Scenario'], $scenarios);
        $io->success(\sprintf(
            '%d demo account(s) created, %d demo exercise scenario(s) seeded (%s).',
            $created,
            \count($scenarios),
            $this->environment,
        ));

        return Command::SUCCESS;
    }
}
