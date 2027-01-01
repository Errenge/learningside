<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Topic;
use App\Entity\User;
use App\Exception\InvalidContentTransitionException;
use App\Exception\InvalidUploadTransitionException;
use App\Repository\ExerciseRepository;
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use App\Service\UploadWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Publishes a submitted exercise after human review and records reviewer + date.
 * The workflow service is shared with future admin/UI actions.
 */
#[AsCommand(
    name: 'app:exercises:publish',
    description: 'Publish a submitted exercise after human review (records reviewer and date)',
)]
final class PublishExerciseCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ExerciseRepository $exercises,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
        private readonly ExerciseRevisionService $revisionService,
        private readonly UploadWorkflow $uploadWorkflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('exercise', InputArgument::REQUIRED, 'Exercise slug (e.g. oop-basics)')
            ->addOption('reviewer', null, InputOption::VALUE_REQUIRED, 'E-mail address of the reviewing admin/moderator')
            ->addOption('slug', null, InputOption::VALUE_REQUIRED, 'Optional new slug for a pending revision before publishing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $exerciseSlug = $input->getArgument('exercise');
        $reviewerEmail = $input->getOption('reviewer');
        $newSlug = $input->getOption('slug');

        if (!\is_string($topicSlug) || !\is_string($exerciseSlug)
            || !\is_string($reviewerEmail) || '' === trim($reviewerEmail)
            || (null !== $newSlug && !\is_string($newSlug))) {
            $io->error('Please provide topic, exercise and --reviewer=<email>.');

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
        $slugOption = \is_string($newSlug) && '' !== trim($newSlug) ? trim($newSlug) : null;

        if (null === $pending && null !== $slugOption) {
            $io->error('No pending revision exists to change the slug for.');

            return Command::FAILURE;
        }

        if (null !== $pending && null !== $slugOption) {
            try {
                $this->revisionService->changePendingRevisionSlug($pending, $slugOption);
            } catch (\InvalidArgumentException $exception) {
                $io->error($exception->getMessage());

                return Command::FAILURE;
            }
        }

        try {
            if (null !== $pending) {
                $this->revisionService->assertRevisionSlugAvailable($pending);
                $this->workflow->publishExerciseRevision($exercise, $pending, $reviewer);
            } else {
                $this->workflow->publishExercise($exercise, $reviewer);
                $this->revisionService->ensurePublishedRevision($exercise);
            }

            $upload = $exercise->getCreatedFromUpload();

            if (null !== $upload) {
                $this->uploadWorkflow->markConverted($upload);
            }
        } catch (InvalidContentTransitionException|InvalidUploadTransitionException|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf(
            'Exercise "%s" was published by %s (review recorded).',
            $exercise->getSlug(),
            $reviewer->getEmail(),
        ));

        return Command::SUCCESS;
    }
}
