<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\DailyFact;
use App\Entity\User;
use App\Exception\InvalidContentTransitionException;
use App\Repository\DailyFactRepository;
use App\Repository\UserRepository;
use App\Service\ContentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Publishes a submitted daily fact after human review (records reviewer + date).
 */
#[AsCommand(
    name: 'app:facts:publish',
    description: 'Publish a submitted daily fact after human review',
)]
final class PublishFactCommand extends Command
{
    public function __construct(
        private readonly DailyFactRepository $facts,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::REQUIRED, 'Fact key (e.g. php-1995)')
            ->addOption('reviewer', null, InputOption::VALUE_REQUIRED, 'E-mail address of the reviewing admin/moderator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $key = $input->getArgument('key');
        $reviewerEmail = $input->getOption('reviewer');

        if (!\is_string($key) || !\is_string($reviewerEmail) || '' === trim($reviewerEmail)) {
            $io->error('Please provide key and --reviewer=<email>.');

            return Command::FAILURE;
        }

        $fact = $this->facts->findOneByKey(trim($key));

        if (!$fact instanceof DailyFact) {
            $io->error(\sprintf('Fact "%s" not found.', $key));

            return Command::FAILURE;
        }

        $reviewer = $this->users->findOneByEmail(trim($reviewerEmail));

        if (!$reviewer instanceof User) {
            $io->error(\sprintf('Reviewer "%s" not found.', $reviewerEmail));

            return Command::FAILURE;
        }

        $roles = $reviewer->getRoles();

        if (!\in_array(User::ROLE_ADMIN, $roles, true) && !\in_array(User::ROLE_MODERATOR, $roles, true)) {
            $io->error('The reviewer must have ROLE_ADMIN or ROLE_MODERATOR.');

            return Command::FAILURE;
        }

        try {
            $this->workflow->publishFact($fact, $reviewer);
        } catch (InvalidContentTransitionException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf('Fact "%s" was published by %s (review recorded).', $fact->getKey(), $reviewer->getEmail()));

        return Command::SUCCESS;
    }
}
