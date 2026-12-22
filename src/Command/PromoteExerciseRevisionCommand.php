<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Topic;
use App\Entity\User;
use App\Repository\ExerciseRepository;
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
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
 * Turns a pending change of an exercise into a new submitted exercise,
 * leaving the original exercise untouched.
 */
#[AsCommand(
    name: 'app:exercises:promote',
    description: 'Create a new exercise from a pending change, keeping the original exercise',
)]
final class PromoteExerciseRevisionCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ExerciseRepository $exercises,
        private readonly UserRepository $users,
        private readonly ExerciseRevisionService $revisionService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('exercise', InputArgument::REQUIRED, 'Exercise slug with the pending change')
            ->addArgument('new-slug', InputArgument::REQUIRED, 'Slug for the new exercise (unique per topic)')
            ->addOption('reviewer', null, InputOption::VALUE_REQUIRED, 'Optional E-mail address of the reviewing admin/moderator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $exerciseSlug = $input->getArgument('exercise');
        $newSlug = $input->getArgument('new-slug');
        $reviewerEmail = $input->getOption('reviewer');

        if (!\is_string($topicSlug) || !\is_string($exerciseSlug) || !\is_string($newSlug)
            || '' === trim($topicSlug) || '' === trim($exerciseSlug) || '' === trim($newSlug)
            || (null !== $reviewerEmail && !\is_string($reviewerEmail))) {
            $io->error('Please provide topic, exercise and new-slug.');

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

        $actor = null;

        if (\is_string($reviewerEmail) && '' !== trim($reviewerEmail)) {
            $actor = $this->users->findOneByEmail(trim($reviewerEmail));

            if (!$actor instanceof User) {
                $io->error(\sprintf('Reviewer "%s" not found.', $reviewerEmail));

                return Command::FAILURE;
            }

            $roles = $actor->getRoles();

            if (!\in_array(User::ROLE_ADMIN, $roles, true) && !\in_array(User::ROLE_MODERATOR, $roles, true)) {
                $io->error('The reviewer must have ROLE_ADMIN or ROLE_MODERATOR.');

                return Command::FAILURE;
            }
        }

        $pending = $this->revisionService->findPendingRevision($exercise);

        if (null === $pending) {
            $io->error(\sprintf('No pending revision exists for exercise "%s".', $exercise->getSlug()));

            return Command::FAILURE;
        }

        try {
            $newExercise = $this->revisionService->createNewExerciseFromRevision($pending, trim($newSlug), $actor);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf(
            'New exercise "%s" was created from the pending change of "%s" and submitted for review.',
            $newExercise->getSlug(),
            $exercise->getSlug(),
        ));

        return Command::SUCCESS;
    }
}
