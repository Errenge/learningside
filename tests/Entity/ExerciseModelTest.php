<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use PHPUnit\Framework\TestCase;

final class ExerciseModelTest extends TestCase
{
    private Topic $topic;

    protected function setUp(): void
    {
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
    }

    public function testExerciseDefaultsAndOptions(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01 10:00:00');
        $exercise = new Exercise(
            $this->topic,
            'lektion',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Because it is correct.',
            ContentStatus::Submitted,
            ContentSource::Ai,
            null,
            $createdAt,
        );

        self::assertSame($this->topic, $exercise->getTopic());
        self::assertSame('lektion', $exercise->getSlug());
        self::assertNull($exercise->getLesson());
        self::assertSame(ExerciseType::McSingle, $exercise->getType());
        self::assertSame(Difficulty::Easy, $exercise->getDifficulty());
        self::assertSame('Question?', $exercise->getQuestionMarkdown());
        self::assertSame('Because it is correct.', $exercise->getExplanationMarkdown());
        self::assertSame(ContentStatus::Submitted, $exercise->getStatus());
        self::assertSame(ContentSource::Ai, $exercise->getSource());
        self::assertNull($exercise->getCreatedBy());
        self::assertNull($exercise->getReviewedBy());
        self::assertNull($exercise->getReviewedAt());
        self::assertNull($exercise->getReviewNote());
        self::assertSame($createdAt, $exercise->getCreatedAt());
        self::assertSame($createdAt, $exercise->getUpdatedAt());
        self::assertCount(0, $exercise->getOptions());

        $wrong = $exercise->addOption('Wrong', false, 20);
        $correct = $exercise->addOption('Correct', true, 10);

        self::assertCount(2, $exercise->getOptions());
        self::assertSame($exercise, $correct->getExercise());
        self::assertTrue($correct->isCorrect());
        self::assertFalse($wrong->isCorrect());
        self::assertSame(10, $correct->getSortOrder());
        self::assertSame(20, $wrong->getSortOrder());
    }

    public function testUpdateContentDetectsChanges(): void
    {
        $exercise = $this->createExercise();
        $before = $exercise->getUpdatedAt();

        self::assertFalse($exercise->updateContent('Question?', 'Explanation.', Difficulty::Medium, null, null));

        self::assertTrue($exercise->updateContent('New question?', 'New explanation.', Difficulty::Hard, null, null));
        self::assertSame('New question?', $exercise->getQuestionMarkdown());
        self::assertSame('New explanation.', $exercise->getExplanationMarkdown());
        self::assertSame(Difficulty::Hard, $exercise->getDifficulty());
        self::assertGreaterThanOrEqual($before, $exercise->getUpdatedAt());

        self::assertTrue($exercise->updateContent('New question?', 'New explanation.', Difficulty::Hard, ExerciseType::McMultiple, null));
        self::assertSame(ExerciseType::McMultiple, $exercise->getType());

        self::assertTrue($exercise->updateContent('New question?', 'New explanation.', Difficulty::Hard, ExerciseType::Freetext, '  Sample solution.  '));
        self::assertSame(ExerciseType::Freetext, $exercise->getType());
        self::assertSame('Sample solution.', $exercise->getSampleSolutionMarkdown());
        self::assertFalse($exercise->updateContent('New question?', 'New explanation.', Difficulty::Hard, ExerciseType::Freetext, 'Sample solution.'));
        self::assertTrue($exercise->updateContent('New question?', 'New explanation.', Difficulty::Hard, ExerciseType::Freetext, 'Other sample solution.'));
        self::assertSame('Other sample solution.', $exercise->getSampleSolutionMarkdown());
    }

    public function testOptionChangesTouchExerciseUpdatedAt(): void
    {
        $exercise = $this->createExercise();
        $option = $exercise->addOption('Option', false, 0);
        $before = $exercise->getUpdatedAt();

        $option->setText('Changed option');
        $option->setCorrect(true);
        $option->setSortOrder(5);

        self::assertSame('Changed option', $option->getText());
        self::assertTrue($option->isCorrect());
        self::assertSame(5, $option->getSortOrder());
        self::assertGreaterThanOrEqual($before, $exercise->getUpdatedAt());
    }

    public function testStatusChangeTouchesUpdatedAt(): void
    {
        $exercise = $this->createExercise();
        $before = $exercise->getUpdatedAt();

        $exercise->setStatus(ContentStatus::Published);

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertGreaterThanOrEqual($before, $exercise->getUpdatedAt());
    }

    public function testSyncOptionsUpdatesExistingOptionsAndPreservesIds(): void
    {
        $exercise = $this->createExercise();
        $first = $exercise->addOption('First', true, 0);
        $second = $exercise->addOption('Second', false, 1);
        $firstId = $first->getId()->toRfc4122();
        $secondId = $second->getId()->toRfc4122();

        self::assertTrue($exercise->syncOptions([
            ['text' => 'First changed', 'isCorrect' => false],
            ['text' => 'Second', 'isCorrect' => true],
            ['text' => 'Third', 'isCorrect' => false],
        ]));

        $options = array_values($exercise->getOptions()->toArray());

        self::assertCount(3, $options);
        self::assertSame($firstId, $options[0]->getId()->toRfc4122());
        self::assertSame('First changed', $options[0]->getText());
        self::assertFalse($options[0]->isCorrect());
        self::assertSame($secondId, $options[1]->getId()->toRfc4122());
        self::assertTrue($options[1]->isCorrect());
        self::assertSame('Third', $options[2]->getText());
        self::assertSame(2, $options[2]->getSortOrder());

        self::assertFalse($exercise->syncOptions([
            ['text' => 'First changed', 'isCorrect' => false],
            ['text' => 'Second', 'isCorrect' => true],
            ['text' => 'Third', 'isCorrect' => false],
        ]));

        self::assertTrue($exercise->syncOptions([
            ['text' => 'First changed', 'isCorrect' => false],
        ]));
        self::assertCount(1, $exercise->getOptions());
    }

    public function testAttemptDerivesPassedFromScore(): void
    {
        $user = new User('azubi@example.com', 'Azubi');
        $exercise = $this->createExercise();
        $createdAt = new \DateTimeImmutable('2026-02-01 09:00:00');
        $answer = ['selectedOptionIds' => ['option-1']];

        $passed = new Attempt($user, $exercise, $answer, 100, $createdAt);
        self::assertSame($user, $passed->getUser());
        self::assertSame($exercise, $passed->getExercise());
        self::assertSame($answer, $passed->getAnswer());
        self::assertSame(100, $passed->getScore());
        self::assertTrue($passed->isPassed());
        self::assertSame($createdAt, $passed->getCreatedAt());

        $notPassed = new Attempt($user, $exercise, $answer, 99);
        self::assertFalse($notPassed->isPassed());
        self::assertSame(99, $notPassed->getScore());
        self::assertNotSame($createdAt, $notPassed->getCreatedAt());
    }

    public function testFreeTextAttemptCanBeSelfAssessedOnce(): void
    {
        $user = new User('azubi@example.com', 'Azubi');
        $exercise = new Exercise(
            $this->topic,
            'freetext',
            ExerciseType::Freetext,
            Difficulty::Medium,
            'Explain OOP.',
            'Explanation.',
            ContentStatus::Published,
            ContentSource::Human,
        );
        $attempt = new Attempt($user, $exercise, ['kind' => Attempt::KIND_FREETEXT, 'text' => 'My answer', 'selfAssessed' => false], 0);

        self::assertSame('My answer', $attempt->getAnswerText());
        self::assertTrue($attempt->isFreetext());
        self::assertTrue($attempt->matchesExerciseType());
        self::assertFalse($attempt->isSelfAssessed());
        self::assertSame(0, $attempt->getScore());
        self::assertFalse($attempt->isPassed());

        $attempt->selfAssess(true);
        self::assertTrue($attempt->isSelfAssessed());
        self::assertSame(100, $attempt->getScore());
        self::assertTrue($attempt->isPassed());
        self::assertSame(['kind' => Attempt::KIND_FREETEXT, 'text' => 'My answer', 'selfAssessed' => true, 'correct' => true], $attempt->getAnswer());

        $incorrect = new Attempt($user, $exercise, ['kind' => Attempt::KIND_FREETEXT, 'text' => 'Wrong', 'selfAssessed' => false], 0);
        $incorrect->selfAssess(false);
        self::assertTrue($incorrect->isSelfAssessed());
        self::assertSame(0, $incorrect->getScore());
        self::assertFalse($incorrect->isPassed());
        self::assertSame(['kind' => Attempt::KIND_FREETEXT, 'text' => 'Wrong', 'selfAssessed' => true, 'correct' => false], $incorrect->getAnswer());

        $this->expectException(\LogicException::class);
        $attempt->selfAssess(false);
    }

    public function testMcAttemptCannotBeSelfAssessedAndDoesNotMatchFreetextExerciseType(): void
    {
        $user = new User('azubi@example.com', 'Azubi');
        $mcExercise = $this->createExercise();
        $mcAttempt = new Attempt($user, $mcExercise, ['selectedOptionIds' => []], 0);
        self::assertFalse($mcAttempt->isFreetext());
        self::assertTrue($mcAttempt->matchesExerciseType());

        $freetextExercise = new Exercise(
            $this->topic,
            'freetext-2',
            ExerciseType::Freetext,
            Difficulty::Medium,
            'Explain OOP.',
            'Explanation.',
            ContentStatus::Published,
            ContentSource::Human,
        );
        $mcAttemptOnFreetext = new Attempt($user, $freetextExercise, ['selectedOptionIds' => []], 100);
        self::assertFalse($mcAttemptOnFreetext->matchesExerciseType());

        $flashcardExercise = new Exercise(
            $this->topic,
            'flashcard',
            ExerciseType::Flashcard,
            Difficulty::Medium,
            'Front?',
            'Back.',
            ContentStatus::Published,
            ContentSource::Human,
        );
        $mcAttemptOnFlashcard = new Attempt($user, $flashcardExercise, ['selectedOptionIds' => []], 0);
        self::assertFalse($mcAttemptOnFlashcard->matchesExerciseType());

        $flashcardAttemptOnMc = new Attempt($user, $mcExercise, ['kind' => Attempt::KIND_FLASHCARD, 'known' => true], 100);
        self::assertTrue($flashcardAttemptOnMc->isFlashcard());
        self::assertFalse($flashcardAttemptOnMc->matchesExerciseType());

        $flashcardAttempt = new Attempt($user, $flashcardExercise, ['kind' => Attempt::KIND_FLASHCARD, 'known' => true], 100);
        self::assertTrue($flashcardAttempt->isFlashcard());
        self::assertTrue($flashcardAttempt->matchesExerciseType());
        self::assertTrue($flashcardAttempt->isPassed());

        $this->expectException(\LogicException::class);
        $mcAttemptOnFreetext->selfAssess(true);
    }

    public function testAttemptRejectsNegativeScore(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Attempt(new User('azubi@example.com', 'Azubi'), $this->createExercise(), [], -1);
    }

    public function testAttemptRejectsScoreAboveOneHundred(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Attempt(new User('azubi@example.com', 'Azubi'), $this->createExercise(), [], 101);
    }

    public function testEnumLabelsAreTranslationKeys(): void
    {
        self::assertSame('exercise.type.mc_single', ExerciseType::McSingle->labelKey());
        self::assertSame('exercise.type.mc_multiple', ExerciseType::McMultiple->labelKey());
        self::assertSame('exercise.type.freetext', ExerciseType::Freetext->labelKey());
        self::assertSame('exercise.type.flashcard', ExerciseType::Flashcard->labelKey());
        self::assertSame('exercise.difficulty.hard', Difficulty::Hard->labelKey());
    }

    private function createExercise(): Exercise
    {
        return new Exercise(
            $this->topic,
            'lektion',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Question?',
            'Explanation.',
            ContentStatus::Submitted,
            ContentSource::Ai,
        );
    }
}
