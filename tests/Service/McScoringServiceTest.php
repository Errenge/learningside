<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Service\McScoringService;
use PHPUnit\Framework\TestCase;

final class McScoringServiceTest extends TestCase
{
    private McScoringService $service;
    private Topic $topic;

    protected function setUp(): void
    {
        $this->service = new McScoringService();
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
    }

    public function testSingleChoiceCorrectAnswerIsPassed(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);

        $result = $this->service->score($exercise, [$ids[0]]);

        self::assertSame(100, $result->score);
        self::assertTrue($result->passed);
    }

    public function testSingleChoiceWrongAnswerScoresZero(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);

        $result = $this->service->score($exercise, [$ids[1]]);

        self::assertSame(0, $result->score);
        self::assertFalse($result->passed);
    }

    public function testSingleChoiceWithoutSelectionScoresZero(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);

        $result = $this->service->score($exercise, []);

        self::assertSame(0, $result->score);
        self::assertFalse($result->passed);
    }

    public function testSingleChoiceRejectsMultipleSelectedOptions(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);

        $result = $this->service->score($exercise, [$ids[0], $ids[1]]);

        self::assertSame(0, $result->score);
        self::assertFalse($result->passed);
    }

    public function testUnknownOptionIdsAreIgnored(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);

        self::assertSame(100, $this->service->score($exercise, [$ids[0], 'unknown-id'])->score);
        self::assertSame(0, $this->service->score($exercise, ['unknown-id'])->score);
    }

    public function testMultipleChoiceAllCorrectIsPassed(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Correct B', true],
            ['Wrong', false],
        ]);

        $result = $this->service->score($exercise, [$ids[0], $ids[1]]);

        self::assertSame(100, $result->score);
        self::assertTrue($result->passed);
    }

    public function testMultipleChoicePartialSelectionScoresPartialPoints(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Correct B', true],
        ]);

        $result = $this->service->score($exercise, [$ids[0]]);

        self::assertSame(50, $result->score);
        self::assertFalse($result->passed);
    }

    public function testMultipleChoiceRoundsPartialPoints(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Correct B', true],
            ['Correct C', true],
        ]);

        $result = $this->service->score($exercise, [$ids[0], $ids[1]]);

        self::assertSame(67, $result->score);
        self::assertFalse($result->passed);
    }

    public function testMultipleChoiceWrongSelectionIsClampedToZero(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Wrong', false],
        ]);

        $result = $this->service->score($exercise, [$ids[1]]);

        self::assertSame(0, $result->score);
        self::assertFalse($result->passed);
    }

    public function testMultipleChoiceOverSelectionIsPenalised(): void
    {
        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Correct B', true],
            ['Wrong', false],
        ]);

        $result = $this->service->score($exercise, [$ids[0], $ids[1], $ids[2]]);

        self::assertSame(50, $result->score);
        self::assertFalse($result->passed);
    }

    public function testMultipleChoiceWithoutSelectionScoresZero(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::McMultiple, [['Correct', true], ['Wrong', false]]);

        $result = $this->service->score($exercise, []);

        self::assertSame(0, $result->score);
        self::assertFalse($result->passed);
    }

    public function testDuplicateSelectedOptionIdsAreNotCountedTwice(): void
    {
        [$single, $singleIds] = $this->createExercise(ExerciseType::McSingle, [['Correct', true], ['Wrong', false]]);
        $singleResult = $this->service->score($single, [$singleIds[0], $singleIds[0]]);

        self::assertSame(100, $singleResult->score);
        self::assertTrue($singleResult->passed);

        [$multiple, $multipleIds] = $this->createExercise(ExerciseType::McMultiple, [
            ['Correct A', true],
            ['Correct B', true],
            ['Wrong', false],
        ]);
        $partialResult = $this->service->score($multiple, [$multipleIds[0], $multipleIds[0]]);
        $overSelectionResult = $this->service->score($multiple, [
            $multipleIds[0],
            $multipleIds[1],
            $multipleIds[2],
            $multipleIds[2],
        ]);

        self::assertSame(50, $partialResult->score);
        self::assertFalse($partialResult->passed);
        self::assertSame(50, $overSelectionResult->score);
        self::assertFalse($overSelectionResult->passed);
    }

    public function testRoundedScoreDoesNotPassIncompleteMultipleChoice(): void
    {
        $options = [];

        for ($index = 0; $index < 200; ++$index) {
            $options[] = ['Option '.$index, true];
        }

        [$exercise, $ids] = $this->createExercise(ExerciseType::McMultiple, $options);
        $result = $this->service->score($exercise, \array_slice($ids, 0, 199));

        self::assertSame(100, $result->score);
        self::assertFalse($result->passed);
    }

    public function testMultipleChoiceWithoutCorrectOptionThrows(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::McMultiple, [['Wrong', false]]);

        $this->expectException(\InvalidArgumentException::class);

        $this->service->score($exercise, []);
    }

    public function testExerciseWithoutOptionsThrows(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::McSingle, []);

        $this->expectException(\InvalidArgumentException::class);

        $this->service->score($exercise, []);
    }

    public function testFreeTextExerciseCannotBeAutoScored(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::Freetext, []);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Free text exercises are self-assessed');

        $this->service->score($exercise, []);
    }

    public function testFlashcardExerciseCannotBeAutoScored(): void
    {
        [$exercise] = $this->createExercise(ExerciseType::Flashcard, []);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Flashcard exercises are self-assessed');

        $this->service->score($exercise, []);
    }

    /**
     * @param list<array{string, bool}> $options
     *
     * @return array{Exercise, list<string>}
     */
    private function createExercise(ExerciseType $type, array $options): array
    {
        $exercise = new Exercise(
            $this->topic,
            'exercise',
            $type,
            Difficulty::Medium,
            'Question?',
            'Explanation.',
            ContentStatus::Submitted,
            ContentSource::Ai,
        );

        $ids = [];

        foreach ($options as [$text, $isCorrect]) {
            $option = $exercise->addOption($text, $isCorrect);
            $ids[] = $option->getId()->toRfc4122();
        }

        return [$exercise, $ids];
    }
}
