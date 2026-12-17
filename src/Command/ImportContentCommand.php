<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Service\ContentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Imports seed content from YAML (schema-validated, idempotent).
 *
 * New lessons are created as "AI-generated" and "submitted" and must be
 * reviewed by a human before publication (rule E28).
 */
#[AsCommand(
    name: 'app:content:import',
    description: 'Import structured YAML content (professions, topics, lessons)',
)]
final class ImportContentCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessionRepository $professions,
        private readonly TopicRepository $topics,
        private readonly LessonRepository $lessons,
        private readonly ContentWorkflow $workflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::OPTIONAL, 'YAML file or directory', 'content');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $path = $input->getArgument('path');
        if (!\is_string($path) || '' === trim($path)) {
            $io->error('Please provide a file or directory path.');

            return Command::FAILURE;
        }

        /** @var array<string, int> $stats */
        $stats = [
            'professions' => 0,
            'topics' => 0,
            'lessons_created' => 0,
            'lessons_updated' => 0,
            'review_required' => 0,
        ];

        try {
            $files = $this->collectFiles(trim($path));

            foreach ($files as $file) {
                $data = Yaml::parseFile($file);

                if (!\is_array($data)) {
                    throw new \InvalidArgumentException(\sprintf('%s: YAML must contain a mapping.', $file));
                }

                $this->importFile($data, $file, $stats);
            }

            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(
            ['Professions', 'Topics', 'Lessons created', 'Lessons updated', 'Review required'],
            [[
                $stats['professions'],
                $stats['topics'],
                $stats['lessons_created'],
                $stats['lessons_updated'],
                $stats['review_required'],
            ]],
        );

        $io->success(\sprintf(
            '%d file(s) imported. New/changed lessons are "submitted" and wait for review.',
            \count($files),
        ));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function collectFiles(string $path): array
    {
        if (is_file($path)) {
            $realPath = realpath($path);

            if (false === $realPath) {
                throw new \InvalidArgumentException(\sprintf('Path "%s" does not exist.', $path));
            }

            return [$realPath];
        }

        if (!is_dir($path)) {
            throw new \InvalidArgumentException(\sprintf('Path "%s" does not exist.', $path));
        }

        $finder = Finder::create()
            ->files()
            ->in($path)
            ->name('*.yaml')
            ->name('*.yml')
            ->sortByName();

        $files = [];
        foreach ($finder as $file) {
            $realPath = $file->getRealPath();

            if (false !== $realPath) {
                $files[] = $realPath;
            }
        }

        if ([] === $files) {
            throw new \InvalidArgumentException(\sprintf('No YAML files found in "%s".', $path));
        }

        return $files;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, int>      $stats
     */
    private function importFile(array $data, string $file, array &$stats): void
    {
        $professionData = $this->requireMap($data, 'profession', $file);
        $profession = $this->upsertProfession(
            $this->requireSlug($professionData, 'slug', $file, 'profession', 100),
            $this->requireString($professionData, 'name', $file, 'profession', 150),
            $this->optionalString($professionData, 'description', $file, 'profession'),
            $stats,
        );

        $areaValue = $this->requireString($data, 'area', $file, 'root');
        $area = TopicArea::tryFrom($areaValue);

        if (null === $area) {
            throw new \InvalidArgumentException(\sprintf('%s: unknown area "%s" (allowed: school, company).', $file, $areaValue));
        }

        $topic = $this->upsertTopic($profession, $area, $this->requireMap($data, 'topic', $file), $file, $stats);

        $lessons = $data['lessons'] ?? null;

        if (!\is_array($lessons) || [] === $lessons) {
            throw new \InvalidArgumentException(\sprintf('%s: "lessons" must be a non-empty list.', $file));
        }

        foreach ($lessons as $lessonData) {
            if (!\is_array($lessonData)) {
                throw new \InvalidArgumentException(\sprintf('%s: every lesson must be a mapping.', $file));
            }

            $this->upsertLesson($topic, $lessonData, $file, $stats);
        }
    }

    /**
     * @param array<string, int> $stats
     */
    private function upsertProfession(string $slug, string $name, ?string $description, array &$stats): Profession
    {
        $profession = $this->professions->findOneBySlug($slug);

        if (null === $profession) {
            $profession = new Profession($slug, $name);
            $this->entityManager->persist($profession);
            ++$stats['professions'];
        } else {
            $profession->setName($name);
        }

        $profession->setDescription($description);

        return $profession;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, int>      $stats
     */
    private function upsertTopic(Profession $profession, TopicArea $area, array $data, string $file, array &$stats): Topic
    {
        $slug = $this->requireSlug($data, 'slug', $file, 'topic', 100);
        $title = $this->requireString($data, 'title', $file, 'topic', 200);

        $topic = $this->topics->findOneByProfessionAndSlug($profession, $slug);

        if (null === $topic) {
            $topic = new Topic($profession, $area, $slug, $title);
            $this->entityManager->persist($topic);
            ++$stats['topics'];
        } else {
            $topic->setTitle($title);
            $topic->setArea($area);
        }

        $topic->setDescription($this->optionalString($data, 'description', $file, 'topic'));
        $topic->setLfNumber($this->optionalInt($data, 'lfNumber', $file, 'topic'));
        $topic->setSortOrder($this->optionalInt($data, 'sortOrder', $file, 'topic') ?? 0);

        return $topic;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, int>      $stats
     */
    private function upsertLesson(Topic $topic, array $data, string $file, array &$stats): void
    {
        $slug = $this->requireSlug($data, 'slug', $file, 'lesson', 120);
        $title = $this->requireString($data, 'title', $file, 'lesson', 200);
        $body = $this->requireString($data, 'body', $file, 'lesson');
        $sortOrder = $this->optionalInt($data, 'sortOrder', $file, 'lesson') ?? 0;

        $lesson = $this->lessons->findOneByTopicAndSlug($topic, $slug);

        if (null === $lesson) {
            $lesson = new Lesson($topic, $slug, $title, $body, ContentStatus::Submitted, ContentSource::Ai);
            $lesson->setSortOrder($sortOrder);
            $this->entityManager->persist($lesson);
            ++$stats['lessons_created'];

            return;
        }

        $lesson->setSortOrder($sortOrder);

        if (!$lesson->updateContent($title, $body)) {
            return;
        }

        ++$stats['lessons_updated'];

        if (ContentStatus::Published === $lesson->getStatus()) {
            $this->workflow->requireReviewAfterChange($lesson);
            ++$stats['review_required'];
        }
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function requireMap(array $data, string $key, string $file): array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" must be a mapping.', $file, $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function requireString(array $data, string $key, string $file, string $scope, ?int $maxLength = null): string
    {
        $value = $data[$key] ?? null;

        if (!\is_string($value) || '' === trim($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s.%s" must be a non-empty string.', $file, $scope, $key));
        }

        $value = trim($value);

        if (null !== $maxLength && mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s.%s" must not exceed %d characters.', $file, $scope, $key, $maxLength));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function requireSlug(array $data, string $key, string $file, string $scope, int $maxLength): string
    {
        $value = $this->requireString($data, $key, $file, $scope, $maxLength);

        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]*$/', $value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s.%s" must match [a-z0-9-].', $file, $scope, $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function optionalString(array $data, string $key, string $file, string $scope): ?string
    {
        $value = $data[$key] ?? null;

        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s.%s" must be a string.', $file, $scope, $key));
        }

        return trim($value);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function optionalInt(array $data, string $key, string $file, string $scope): ?int
    {
        $value = $data[$key] ?? null;

        if (null === $value) {
            return null;
        }

        if (!\is_int($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s.%s" must be an integer.', $file, $scope, $key));
        }

        return $value;
    }
}
