<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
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
 * New lessons and exercises are created as "AI-generated" and "submitted" and
 * must be reviewed by a human before publication (rule E28).
 */
#[AsCommand(
    name: 'app:content:import',
    description: 'Import structured YAML content (professions, topics, lessons, exercises)',
)]
final class ImportContentCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessionRepository $professions,
        private readonly TopicRepository $topics,
        private readonly LessonRepository $lessons,
        private readonly ExerciseRepository $exercises,
        private readonly ContentWorkflow $workflow,
        private readonly ExerciseRevisionService $revisions,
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
            'exercises_created' => 0,
            'exercises_updated' => 0,
            'exercise_review_required' => 0,
        ];
        /** @var array<string, true> $seenExercises */
        $seenExercises = [];

        try {
            $files = $this->collectFiles(trim($path));

            foreach ($files as $file) {
                $data = Yaml::parseFile($file);

                if (!\is_array($data)) {
                    throw new \InvalidArgumentException(\sprintf('%s: YAML must contain a mapping.', $file));
                }

                $this->importFile($data, $file, $stats, $seenExercises);
            }

            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            $this->entityManager->clear();
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(
            ['Professions', 'Topics', 'Lessons created', 'Lessons updated', 'Exercises created', 'Exercises updated', 'Review required'],
            [[
                $stats['professions'],
                $stats['topics'],
                $stats['lessons_created'],
                $stats['lessons_updated'],
                $stats['exercises_created'],
                $stats['exercises_updated'],
                $stats['review_required'] + $stats['exercise_review_required'],
            ]],
        );

        $io->success(\sprintf(
            '%d file(s) imported. New/changed lessons and exercises are "submitted" and wait for review.',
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
     * @param array<string, true>     $seenExercises
     */
    private function importFile(array $data, string $file, array &$stats, array &$seenExercises): void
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

            $this->upsertLesson($topic, $lessonData, $file, $stats, $seenExercises);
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
     * @param array<string, true>     $seenExercises
     */
    private function upsertLesson(Topic $topic, array $data, string $file, array &$stats, array &$seenExercises): void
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
        } else {
            $lesson->setSortOrder($sortOrder);

            if ($lesson->updateContent($title, $body)) {
                ++$stats['lessons_updated'];

                if (ContentStatus::Published === $lesson->getStatus()) {
                    $this->workflow->requireReviewAfterChange($lesson);
                    ++$stats['review_required'];
                }
            }
        }

        $this->upsertExercises($topic, $lesson, $data, $file, $stats, $seenExercises);
    }

    /**
     * @param array<array-key, mixed> $lessonData
     * @param array<string, int>      $stats
     * @param array<string, true>     $seenExercises
     */
    private function upsertExercises(Topic $topic, Lesson $lesson, array $lessonData, string $file, array &$stats, array &$seenExercises): void
    {
        if (!\array_key_exists('exercises', $lessonData)) {
            return;
        }

        $exercises = $lessonData['exercises'];

        if (!\is_array($exercises) || [] === $exercises) {
            throw new \InvalidArgumentException(\sprintf('%s: "lesson.exercises" must be a non-empty list.', $file));
        }

        foreach ($exercises as $exerciseData) {
            if (!\is_array($exerciseData)) {
                throw new \InvalidArgumentException(\sprintf('%s: every exercise must be a mapping.', $file));
            }

            $this->upsertExercise($topic, $lesson, $exerciseData, $file, $stats, $seenExercises);
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, int>      $stats
     * @param array<string, true>     $seenExercises
     */
    private function upsertExercise(
        Topic $topic,
        Lesson $lesson,
        array $data,
        string $file,
        array &$stats,
        array &$seenExercises,
    ): void {
        $slug = $this->requireSlug($data, 'slug', $file, 'exercise', 120);
        $seenKey = $topic->getId()->toRfc4122().'|'.$slug;

        if (isset($seenExercises[$seenKey])) {
            throw new \InvalidArgumentException(\sprintf('%s: duplicate exercise slug "%s" in topic "%s".', $file, $slug, $topic->getSlug()));
        }

        $seenExercises[$seenKey] = true;

        $question = $this->requireString($data, 'question', $file, 'exercise');
        $explanation = $this->requireString($data, 'explanation', $file, 'exercise');

        $typeValue = $this->requireString($data, 'type', $file, 'exercise');
        $type = ExerciseType::tryFrom($typeValue);

        if (null === $type) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" has unknown type "%s" (allowed: %s).', $file, $slug, $typeValue, implode(', ', array_map(static fn (ExerciseType $case): string => $case->value, ExerciseType::cases()))));
        }

        $difficultyValue = $this->requireString($data, 'difficulty', $file, 'exercise');
        $difficulty = Difficulty::tryFrom($difficultyValue);

        if (null === $difficulty) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" has unknown difficulty "%s" (allowed: %s).', $file, $slug, $difficultyValue, implode(', ', array_map(static fn (Difficulty $case): string => $case->value, Difficulty::cases()))));
        }

        if (ExerciseType::Freetext === $type) {
            $sampleSolution = $this->requireString($data, 'sampleSolution', $file, 'exercise');
            $options = [];
        } elseif (ExerciseType::Flashcard === $type) {
            $sampleSolution = null;
            $options = [];
        } else {
            $sampleSolution = null;
            $options = $this->parseExerciseOptions($data, $file, $slug, $type);
        }

        $exercise = $this->exercises->findOneByTopicAndSlug($topic, $slug);

        if (null === $exercise) {
            $exercise = new Exercise(
                $topic,
                $slug,
                $type,
                $difficulty,
                $question,
                $explanation,
                ContentStatus::Submitted,
                ContentSource::Ai,
                $lesson,
            );
            $exercise->setSampleSolutionMarkdown($sampleSolution);
            $exercise->syncOptions($options);
            $this->entityManager->persist($exercise);
            $this->revisions->recordInitialRevision($exercise);
            ++$stats['exercises_created'];

            return;
        }

        $existingLesson = $exercise->getLesson();

        if (null === $existingLesson || $existingLesson->getId()->toRfc4122() !== $lesson->getId()->toRfc4122()) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" already exists in another lesson of this topic.', $file, $slug));
        }

        if (ContentStatus::Published === $exercise->getStatus()) {
            $pending = $this->revisions->stagePublishedChange(
                $exercise,
                $slug,
                $type,
                $difficulty,
                $question,
                $explanation,
                $options,
                ContentSource::Ai,
                $sampleSolution,
            );

            if (null === $pending) {
                return;
            }

            ++$stats['exercises_updated'];
            ++$stats['exercise_review_required'];

            return;
        }

        $changed = $exercise->updateContent($question, $explanation, $difficulty, $type, $sampleSolution);

        if ($exercise->syncOptions($options)) {
            $changed = true;
        }

        if (!$changed) {
            return;
        }

        ++$stats['exercises_updated'];
        $this->revisions->syncCurrentRevision($exercise);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<array{text: string, isCorrect: bool}>
     */
    private function parseExerciseOptions(array $data, string $file, string $slug, ExerciseType $type): array
    {
        $optionsData = $data['options'] ?? null;

        if (!\is_array($optionsData) || [] === $optionsData) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" must have a non-empty "options" list.', $file, $slug));
        }

        $options = [];
        $correctCount = 0;

        foreach ($optionsData as $optionData) {
            if (!\is_array($optionData)) {
                throw new \InvalidArgumentException(\sprintf('%s: every option of exercise "%s" must be a mapping.', $file, $slug));
            }

            $text = $this->requireString($optionData, 'text', $file, 'exercise.option');
            $correct = $optionData['correct'] ?? null;

            if (!\is_bool($correct)) {
                throw new \InvalidArgumentException(\sprintf('%s: "exercise.option.correct" of exercise "%s" must be a boolean.', $file, $slug));
            }

            if ($correct) {
                ++$correctCount;
            }

            $options[] = ['text' => $text, 'isCorrect' => $correct];
        }

        if (\count($options) < 2) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" must have at least two options.', $file, $slug));
        }

        if (0 === $correctCount) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" must have at least one correct option.', $file, $slug));
        }

        if (ExerciseType::McSingle === $type && 1 !== $correctCount) {
            throw new \InvalidArgumentException(\sprintf('%s: exercise "%s" is single choice and must have exactly one correct option.', $file, $slug));
        }

        return $options;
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
