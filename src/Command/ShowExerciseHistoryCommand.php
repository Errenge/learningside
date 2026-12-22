<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Topic;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Repository\TopicRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists all recorded revisions of an exercise (history/audit trail).
 */
#[AsCommand(
    name: 'app:exercises:history',
    description: 'Show the revision history of an exercise',
)]
final class ShowExerciseHistoryCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ExerciseRepository $exercises,
        private readonly ExerciseRevisionRepository $revisions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('exercise', InputArgument::REQUIRED, 'Exercise slug (e.g. oop-basics)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $exerciseSlug = $input->getArgument('exercise');

        if (!\is_string($topicSlug) || !\is_string($exerciseSlug)) {
            $io->error('Please provide topic and exercise.');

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

        $history = $this->revisions->findHistory($exercise);

        if ([] === $history) {
            $io->warning(\sprintf('No revisions recorded for exercise "%s".', $exercise->getSlug()));

            return Command::SUCCESS;
        }

        $rows = [];

        foreach ($history as $revision) {
            $rows[] = [
                $revision->getVersionNumber(),
                $revision->getStatus()->value,
                $revision->getSlug(),
                $revision->getReviewedBy()?->getEmail() ?? '-',
                $revision->getCreatedAt()->format('Y-m-d H:i'),
                $revision->getReviewNote() ?? '',
            ];
        }

        $io->table(['Version', 'Status', 'Slug', 'Reviewed by', 'Created at', 'Review note'], $rows);

        return Command::SUCCESS;
    }
}
