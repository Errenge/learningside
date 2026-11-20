<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Lesson;
use App\Entity\Topic;
use App\Entity\User;
use App\Exception\InvalidContentTransitionException;
use App\Repository\LessonRepository;
use App\Repository\TopicRepository;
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
 * Veröffentlicht eine eingereichte Lektion nach menschlichem Review.
 * Dokumentiert Reviewer + Zeitpunkt (Regel E28). Die Admin-UI folgt in 1e.
 */
#[AsCommand(
    name: 'app:content:publish',
    description: 'Publish a submitted lesson after human review (records reviewer and date)',
)]
final class PublishContentCommand extends Command
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly LessonRepository $lessons,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('topic', InputArgument::REQUIRED, 'Topic slug (e.g. lf-05)')
            ->addArgument('lesson', InputArgument::REQUIRED, 'Lesson slug (e.g. einstieg-oop)')
            ->addOption('reviewer', null, InputOption::VALUE_REQUIRED, 'E-mail address of the reviewing admin/moderator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $topicSlug = $input->getArgument('topic');
        $lessonSlug = $input->getArgument('lesson');
        $reviewerEmail = $input->getOption('reviewer');

        if (!\is_string($topicSlug) || !\is_string($lessonSlug)
            || !\is_string($reviewerEmail) || '' === trim($reviewerEmail)) {
            $io->error('Please provide topic, lesson and --reviewer=<email>.');

            return Command::FAILURE;
        }

        $topic = $this->topics->findOneBySlug(trim($topicSlug));

        if (!$topic instanceof Topic) {
            $io->error(\sprintf('Topic "%s" not found.', $topicSlug));

            return Command::FAILURE;
        }

        $lesson = $this->lessons->findOneByTopicAndSlug($topic, trim($lessonSlug));

        if (!$lesson instanceof Lesson) {
            $io->error(\sprintf('Lesson "%s" not found in topic "%s".', $lessonSlug, $topicSlug));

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
            $this->workflow->publish($lesson, $reviewer);
        } catch (InvalidContentTransitionException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->entityManager->flush();

        $io->success(\sprintf(
            'Lektion "%s" wurde von %s veröffentlicht (Review dokumentiert).',
            $lesson->getTitle(),
            $reviewer->getEmail(),
        ));

        return Command::SUCCESS;
    }
}
