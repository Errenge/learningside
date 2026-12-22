<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Topic;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Repository\TopicRepository;
use App\Service\ExerciseRevisionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Stages an older published revision as a pending change. The live exercise
 * stays unchanged until the pending change is published.
 */
#[AsCommand(
    name: 'app:exercises:revert',
    description: 'Stage an older published revision of an exercise as a pending change',
)]
final class RevertExerciseCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ExerciseRepository $exercises,
        private readonly ExerciseRevisionRepository $revisions,
        private readonly ExerciseRevisionService $revisionService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('exercise', InputArgument::REQUIRED, 'Exercise slug (e.g. oop-basics)')
            ->addArgument('version', InputArgument::REQUIRED, 'Revision version number to restore');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $exerciseSlug = $input->getArgument('exercise');
        $versionValue = $input->getArgument('version');

        if (!\is_string($topicSlug) || !\is_string($exerciseSlug)
            || !\is_string($versionValue) || !ctype_digit(trim($versionValue))) {
            $io->error('Please provide topic, exercise and a numeric revision version.');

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

        $version = (int) trim($versionValue);
        $sourceRevision = $this->revisions->findOneByExerciseAndVersion($exercise, $version);

        if (null === $sourceRevision) {
            $io->error(\sprintf('Revision %d not found for exercise "%s".', $version, $exercise->getSlug()));

            return Command::FAILURE;
        }

        try {
            $this->revisionService->stageRevert($exercise, $sourceRevision);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf(
            'Revision %d of exercise "%s" was staged as a pending change. Review and publish it to make it live.',
            $version,
            $exercise->getSlug(),
        ));

        return Command::SUCCESS;
    }
}
