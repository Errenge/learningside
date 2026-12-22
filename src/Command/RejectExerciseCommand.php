<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Topic;
use App\Entity\User;
use App\Exception\InvalidContentTransitionException;
use App\Repository\ExerciseRepository;
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rejects a submitted exercise or a pending change of a published exercise.
 * For a published exercise the live version stays untouched.
 */
#[AsCommand(
    name: 'app:exercises:reject',
    description: 'Reject a submitted exercise or a pending change (reason required)',
)]
final class RejectExerciseCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ExerciseRepository $exercises,
        private readonly UserRepository $users,
        private readonly ExerciseRevisionService $revisionService,
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('exercise', InputArgument::REQUIRED, 'Exercise slug (e.g. oop-basics)')
            ->addOption('reviewer', null, InputOption::VALUE_REQUIRED, 'E-mail address of the reviewing admin/moderator')
            ->addOption('reason', null, InputOption::VALUE_REQUIRED, 'Rejection reason (required)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $exerciseSlug = $input->getArgument('exercise');
        $reviewerEmail = $input->getOption('reviewer');
        $reason = $input->getOption('reason');

        if (!\is_string($topicSlug) || !\is_string($exerciseSlug)
            || !\is_string($reviewerEmail) || '' === trim($reviewerEmail)
            || !\is_string($reason) || '' === trim($reason)) {
            $io->error('Please provide topic, exercise, --reviewer=<email> and --reason=<reason>.');

            return Command::FAILURE;
        }

        $topic = $this->topics->findOneBySlug(trim($topicSlug));

        if (!$topic instanceof Topic) {
            $io->error(\sprintf('Topic "%s" not found.', $topicSlug));

            return Command::FAILURE;
        }

        $exercise = $this->exercises->findOneByTopicAndSlug($topic, trim($exerciseSlug));

        if (!$exercise instanceof Exercise) {
            $io->error(\sprintf('Exercise "%s" not found in topic "%s".', $exerciseSlug, $topicSlug));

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

        $pending = $this->revisionService->findPendingRevision($exercise);

        try {
            if (null !== $pending) {
                $this->workflow->rejectExerciseRevision($exercise, $pending, $reviewer, $reason);
            } else {
                $this->workflow->rejectExercise($exercise, $reviewer, $reason);
                $this->revisionService->syncCurrentRevision($exercise);
            }
        } catch (InvalidContentTransitionException|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf(
            'Exercise "%s" was rejected by %s.',
            $exercise->getSlug(),
            $reviewer->getEmail(),
        ));

        return Command::SUCCESS;
    }
}
