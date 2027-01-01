<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\AttemptRepository;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ExerciseControllerTest extends DatabaseWebTestCase
{
    private const string PATH = '/learn/fachinformatiker-ae/lf-05/lektion/exercises/';

    public function testLessonPageListsPublishedExercisesOnly(): void
    {
        $client = self::createClient();
        [$profession, $topic, $lesson] = $this->createBaseContent();
        $published = $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Submitted);

        $client->request('GET', '/learn/'.$profession->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.self::PATH.'oop-basics"]');
        self::assertSelectorNotExists('a[href="'.self::PATH.'draft-exercise"]');
        self::assertStringContainsString('Was ist eine Klasse?', (string) $client->getResponse()->getContent());
    }

    public function testLessonPoolHidesPassedExercisesByDefault(): void
    {
        $client = self::createClient();
        [$profession, $topic, $lesson] = $this->createBaseContent();
        [$passedExercise] = $this->createExercise($topic, $lesson, 'passed-exercise', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'open-exercise', ContentStatus::Published);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $attempt = new Attempt($user, $passedExercise, ['selectedOptionIds' => []], 100);
        $em = $this->entityManager();
        $em->persist($attempt);
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $lessonPath = '/learn/'.$profession->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug();
        $client->request('GET', $lessonPath);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.self::PATH.'open-exercise"]');
        self::assertSelectorNotExists('a[href="'.self::PATH.'passed-exercise"]');
        self::assertSelectorTextContains('body', 'Show passed exercises');

        $client->request('GET', $lessonPath.'?show_passed=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.self::PATH.'passed-exercise"]');
        self::assertSelectorTextContains('body', 'Passed · 100 / 100');
        self::assertSelectorTextContains('body', 'Hide passed exercises');
    }

    public function testLessonShowsAllPassedMessageWhenOnlyPassedExercisesExist(): void
    {
        $client = self::createClient();
        [$profession, $topic, $lesson] = $this->createBaseContent();
        [$passedExercise] = $this->createExercise($topic, $lesson, 'passed-exercise', ContentStatus::Published);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $attempt = new Attempt($user, $passedExercise, ['selectedOptionIds' => []], 100);
        $em = $this->entityManager();
        $em->persist($attempt);
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $lessonPath = '/learn/'.$profession->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug();
        $client->request('GET', $lessonPath);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="'.self::PATH.'passed-exercise"]');
        self::assertSelectorTextContains('body', 'All exercises passed.');
        self::assertSelectorTextContains('body', 'Show passed exercises');

        $client->request('GET', $lessonPath.'?show_passed=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.self::PATH.'passed-exercise"]');
        self::assertSelectorTextContains('body', 'Passed · 100 / 100');
        self::assertSelectorTextContains('body', 'Hide passed exercises');
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);

        $client->request('GET', self::PATH.'oop-basics');

        self::assertResponseRedirects('/login');
    }

    public function testSingleChoiceCorrectAnswerStoresAttemptAndShowsResult(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exercise, $optionIds] = $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'oop-basics');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Was ist eine Klasse?', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', (string) $client->getResponse()->getContent());

        $client->submit($crawler->filter('form[action="'.self::PATH.'oop-basics"]')->form(), [
            'exercise_answer[selectedOptions]' => $optionIds[0],
        ]);

        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::PATH.'oop-basics?attempt=', $location);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Correct! You passed this exercise.');
        self::assertSelectorTextContains('body', 'Score: 100 / 100');
        self::assertSelectorTextContains('body', 'Eine Klasse ist der Bauplan für Objekte.');

        $attempts = $this->attemptRepository()->findByUserAndExercise(
            $this->findUser(),
            $exercise,
        );
        self::assertCount(1, $attempts);
        self::assertSame(100, $attempts[0]->getScore());
        self::assertTrue($attempts[0]->isPassed());
        self::assertSame(['selectedOptionIds' => [$optionIds[0]]], $attempts[0]->getAnswer());
    }

    public function testSingleChoiceWrongAnswerShowsExplanationAndNotPassed(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [, $optionIds] = $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'oop-basics');
        $client->submit($crawler->filter('form[action="'.self::PATH.'oop-basics"]')->form(), [
            'exercise_answer[selectedOptions]' => $optionIds[1],
        ]);
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Not passed yet. Read the explanation and try again.');
        self::assertSelectorTextContains('body', 'Score: 0 / 100');
        self::assertSelectorTextContains('body', 'Eine Klasse ist der Bauplan für Objekte.');
        self::assertSelectorTextContains('body', 'Try again');
    }

    public function testMultipleChoicePartialAnswerScoresPartialPoints(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exercise, $optionIds] = $this->createExercise($topic, $lesson, 'oop-multiple', ContentStatus::Published, ExerciseType::McMultiple);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'oop-multiple');
        $client->submit($crawler->filter('form[action="'.self::PATH.'oop-multiple"]')->form(), [
            'exercise_answer[selectedOptions]' => [$optionIds[0]],
        ]);
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Score: 50 / 100');
        self::assertSelectorTextContains('body', 'Not passed yet.');

        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        self::assertSame(50, $attempts[0]->getScore());
        self::assertFalse($attempts[0]->isPassed());
    }

    public function testInvalidAnswerShowsErrorAndStoresNoAttempt(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'oop-basics');
        $token = $crawler->filter('input[name="exercise_answer[_token]"]')->attr('value');
        self::assertIsString($token);

        $client->request('POST', self::PATH.'oop-basics', [
            'exercise_answer' => ['_token' => $token],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please select at least one answer.');
        self::assertSame(0, $this->attemptRepository()->count([]));
    }

    public function testFreetextExerciseShowsSampleSolutionOnlyAfterSubmissionAndSelfAssessment(): void
    {
        $client = self::createClient();
        [$profession, $topic, $lesson] = $this->createBaseContent();
        [$exercise] = $this->createExercise($topic, $lesson, 'freetext-oop', ContentStatus::Published, ExerciseType::Freetext);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'freetext-oop');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Was ist eine Klasse?');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Musterlösung: Eine Klasse ist der Bauplan, ein Objekt eine Instanz.', $content);
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', $content);
        self::assertSelectorExists('form[name="exercise_answer"] textarea[name="exercise_answer[answerText]"]');

        $client->submit($crawler->filter('form[action="'.self::PATH.'freetext-oop"]')->form(), [
            'exercise_answer[answerText]' => '   ',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter your answer.');
        self::assertSame(0, $this->attemptRepository()->count([]));

        $crawler = $client->request('GET', self::PATH.'freetext-oop');
        $client->submit($crawler->filter('form[action="'.self::PATH.'freetext-oop"]')->form(), [
            'exercise_answer[answerText]' => 'Eine Klasse ist ein Bauplan.',
        ]);
        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::PATH.'freetext-oop?attempt=', $location);
        $crawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Compare your answer with the sample solution');
        self::assertSelectorTextContains('body', 'Eine Klasse ist ein Bauplan.');
        self::assertSelectorTextContains('body', 'Musterlösung: Eine Klasse ist der Bauplan, ein Objekt eine Instanz.');
        self::assertSelectorTextContains('body', 'Eine Klasse ist der Bauplan für Objekte.');
        self::assertStringNotContainsString('Score:', (string) $client->getResponse()->getContent());

        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        $attempt = $attempts[0];
        self::assertSame(0, $attempt->getScore());
        self::assertFalse($attempt->isPassed());
        self::assertFalse($attempt->isSelfAssessed());
        self::assertSame('Eine Klasse ist ein Bauplan.', $attempt->getAnswerText());

        $token = $crawler->filter('form[action*="/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$attempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '1',
        ]);
        self::assertResponseRedirects(self::PATH.'freetext-oop?attempt='.$attempt->getId()->toRfc4122());
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Correct! You passed this exercise.');
        self::assertSelectorTextContains('body', 'Score: 100 / 100');
        self::assertSelectorNotExists('form[action*="/assess"]');
        self::assertSelectorTextContains('body', 'Try again');

        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        self::assertSame(100, $attempts[0]->getScore());
        self::assertTrue($attempts[0]->isPassed());
        self::assertTrue($attempts[0]->isSelfAssessed());
        self::assertTrue($attempts[0]->isFreetext());

        // A second self-assessment must not change the result.
        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$attempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '0',
        ]);
        self::assertResponseRedirects(self::PATH.'freetext-oop?attempt='.$attempt->getId()->toRfc4122());
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Correct! You passed this exercise.');
        self::assertSelectorTextContains('body', 'Score: 100 / 100');
        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        self::assertSame(100, $attempts[0]->getScore());
        self::assertTrue($attempts[0]->isPassed());

        $client->request('GET', '/learn/'.$profession->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug());
        self::assertSelectorNotExists('a[href="'.self::PATH.'freetext-oop"]');
    }

    public function testFreetextIncorrectSelfAssessmentCanBeRetried(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exercise] = $this->createExercise($topic, $lesson, 'freetext-oop', ContentStatus::Published, ExerciseType::Freetext);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'freetext-oop');
        $client->submit($crawler->filter('form[action="'.self::PATH.'freetext-oop"]')->form(), [
            'exercise_answer[answerText]' => 'First attempt.',
        ]);
        $crawler = $client->followRedirect();
        $token = $crawler->filter('form[action*="/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $attempt = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise)[0];
        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$attempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '0',
        ]);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'Not passed yet. Read the explanation and try again.');
        self::assertSelectorTextContains('body', 'Score: 0 / 100');
        self::assertSelectorExists('form[action="'.self::PATH.'freetext-oop"] textarea[name="exercise_answer[answerText]"]');

        $client->submit($crawler->filter('form[action="'.self::PATH.'freetext-oop"]')->form(), [
            'exercise_answer[answerText]' => 'Second attempt.',
        ]);
        $crawler = $client->followRedirect();
        $token = $crawler->filter('form[action*="/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(2, $attempts);
        $pendingAttempts = array_values(array_filter($attempts, static fn (Attempt $attempt): bool => !$attempt->isSelfAssessed()));
        self::assertCount(1, $pendingAttempts);
        $secondAttempt = $pendingAttempts[0];
        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$secondAttempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '1',
        ]);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Correct! You passed this exercise.');
    }

    public function testMismatchedAttemptAfterTypeSwitchIsHiddenAndNotAssessable(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$freetext] = $this->createExercise($topic, $lesson, 'freetext-oop', ContentStatus::Published, ExerciseType::Freetext);
        [$mc] = $this->createExercise($topic, $lesson, 'mc-oop', ContentStatus::Published);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $em = $this->entityManager();
        $oldMcAttempt = new Attempt($user, $freetext, ['selectedOptionIds' => []], 100);
        $oldFreetextAttempt = new Attempt($user, $mc, ['kind' => Attempt::KIND_FREETEXT, 'text' => 'Old answer', 'selfAssessed' => false], 0);
        $em->persist($oldMcAttempt);
        $em->persist($oldFreetextAttempt);
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'freetext-oop?attempt='.$oldMcAttempt->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Musterlösung: Eine Klasse ist der Bauplan, ein Objekt eine Instanz.', $content);
        self::assertSelectorNotExists('form[action*="/assess"]');
        self::assertSelectorNotExists('button[name="correct"]');

        $client->request('GET', self::PATH.'mc-oop?attempt='.$oldFreetextAttempt->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', (string) $client->getResponse()->getContent());
        self::assertSelectorNotExists('form[action*="/assess"]');

        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$oldMcAttempt->getId()->toRfc4122().'/assess', [
            '_token' => 'invalid',
            'correct' => '0',
        ]);
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', self::PATH.'mc-oop/attempts/'.$oldFreetextAttempt->getId()->toRfc4122().'/assess', [
            '_token' => 'invalid',
            'correct' => '1',
        ]);
        self::assertResponseStatusCodeSame(404);

        $this->entityManager()->clear();
        $mcAttempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $freetext);
        self::assertCount(1, $mcAttempts);
        self::assertSame(100, $mcAttempts[0]->getScore());
        self::assertTrue($mcAttempts[0]->isPassed());
        self::assertSame(['selectedOptionIds' => []], $mcAttempts[0]->getAnswer());

        $freetextAttempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $mc);
        self::assertCount(1, $freetextAttempts);
        self::assertFalse($freetextAttempts[0]->isSelfAssessed());
        self::assertSame(0, $freetextAttempts[0]->getScore());
    }

    public function testAssessRejectsInvalidCsrfForeignAttemptInvalidValueAndNonFreetext(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$freetext] = $this->createExercise($topic, $lesson, 'freetext-oop', ContentStatus::Published, ExerciseType::Freetext);
        [$mc] = $this->createExercise($topic, $lesson, 'mc-oop', ContentStatus::Published);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $other = $this->createUser('other@example.com', 'SicheresPasswort1!');
        $em = $this->entityManager();
        $ownAttempt = new Attempt($user, $freetext, ['kind' => Attempt::KIND_FREETEXT, 'text' => 'Answer', 'selfAssessed' => false], 0);
        $foreignAttempt = new Attempt($other, $freetext, ['kind' => Attempt::KIND_FREETEXT, 'text' => 'Other', 'selfAssessed' => false], 0);
        $mcAttempt = new Attempt($user, $mc, ['selectedOptionIds' => []], 0);
        $em->persist($ownAttempt);
        $em->persist($foreignAttempt);
        $em->persist($mcAttempt);
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$ownAttempt->getId()->toRfc4122().'/assess', [
            '_token' => 'invalid',
            'correct' => '1',
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', self::PATH.'freetext-oop?attempt='.$ownAttempt->getId()->toRfc4122());
        $token = $client->getCrawler()->filter('form[action*="/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$ownAttempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => 'maybe',
        ]);
        self::assertResponseStatusCodeSame(400);

        $client->request('POST', self::PATH.'freetext-oop/attempts/'.$foreignAttempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '1',
        ]);
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', self::PATH.'mc-oop/attempts/'.$mcAttempt->getId()->toRfc4122().'/assess', [
            '_token' => $token,
            'correct' => '1',
        ]);
        self::assertResponseStatusCodeSame(404);

        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $freetext);
        self::assertCount(1, $attempts);
        self::assertFalse($attempts[0]->isSelfAssessed());
        self::assertSame(0, $attempts[0]->getScore());
    }

    public function testFlashcardRevealsBackOnlyOnRequestAndStoresPassedAssessment(): void
    {
        $client = self::createClient();
        [$profession, $topic, $lesson] = $this->createBaseContent();
        [$exercise] = $this->createExercise($topic, $lesson, 'flashcard-oop', ContentStatus::Published, ExerciseType::Flashcard);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'flashcard-oop');
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Was ist eine Klasse?', $content);
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', $content);
        self::assertSelectorExists('a[href*="reveal=1"]');
        self::assertSelectorNotExists('form[action*="/flashcard/assess"]');

        $crawler = $client->request('GET', self::PATH.'flashcard-oop?reveal=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Eine Klasse ist der Bauplan für Objekte.');
        self::assertSelectorExists('form[action*="/flashcard/assess"]');
        self::assertSelectorExists('button[name="known"][value="1"]');
        self::assertSelectorExists('button[name="known"][value="0"]');

        $token = $crawler->filter('form[action*="/flashcard/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);

        $client->request('POST', self::PATH.'flashcard-oop/flashcard/assess', [
            '_token' => 'invalid',
            'known' => '1',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->attemptRepository()->count([]));

        $client->request('POST', self::PATH.'flashcard-oop/flashcard/assess', [
            '_token' => $token,
            'known' => '1',
        ]);
        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::PATH.'flashcard-oop?attempt=', $location);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Known!');
        self::assertSelectorTextContains('body', 'Score: 100 / 100');
        self::assertSelectorTextContains('body', 'Eine Klasse ist der Bauplan für Objekte.');

        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        self::assertSame(100, $attempts[0]->getScore());
        self::assertTrue($attempts[0]->isPassed());
        self::assertTrue($attempts[0]->isFlashcard());
        self::assertSame(['kind' => Attempt::KIND_FLASHCARD, 'known' => true], $attempts[0]->getAnswer());

        $client->request('GET', '/learn/'.$profession->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug());
        self::assertSelectorNotExists('a[href="'.self::PATH.'flashcard-oop"]');
    }

    public function testFlashcardUnknownStoresFailedAttemptAndRetryCanPass(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exercise] = $this->createExercise($topic, $lesson, 'flashcard-oop', ContentStatus::Published, ExerciseType::Flashcard);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'flashcard-oop?reveal=1');
        $token = $crawler->filter('form[action*="/flashcard/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', self::PATH.'flashcard-oop/flashcard/assess', [
            '_token' => $token,
            'known' => '0',
        ]);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'Not known yet.');
        self::assertSelectorTextContains('body', 'Score: 0 / 100');
        self::assertSelectorExists('a[href="'.self::PATH.'flashcard-oop"]');

        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(1, $attempts);
        self::assertSame(0, $attempts[0]->getScore());
        self::assertFalse($attempts[0]->isPassed());
        self::assertSame(['kind' => Attempt::KIND_FLASHCARD, 'known' => false], $attempts[0]->getAnswer());

        $client->request('GET', '/learn/'.$topic->getProfession()->getSlug().'/'.$topic->getSlug().'/'.$lesson->getSlug().'?show_passed=1');
        self::assertSelectorExists('a[href="'.self::PATH.'flashcard-oop"]');

        $crawler = $client->request('GET', self::PATH.'flashcard-oop?reveal=1');
        $token = $crawler->filter('form[action*="/flashcard/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', self::PATH.'flashcard-oop/flashcard/assess', [
            '_token' => $token,
            'known' => '1',
        ]);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Known!');
        $this->entityManager()->clear();
        $attempts = $this->attemptRepository()->findByUserAndExercise($this->findUser(), $exercise);
        self::assertCount(2, $attempts);
    }

    public function testFlashcardAssessRejectsInvalidInputAndWrongExerciseType(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'mc-oop', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'flashcard-oop', ContentStatus::Published, ExerciseType::Flashcard);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'flashcard-oop?reveal=1');
        $token = $crawler->filter('form[action*="/flashcard/assess"] input[name="_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', self::PATH.'flashcard-oop/flashcard/assess', [
            '_token' => $token,
            'known' => 'maybe',
        ]);
        self::assertResponseStatusCodeSame(400);

        $client->request('POST', self::PATH.'mc-oop/flashcard/assess', [
            '_token' => $token,
            'known' => '1',
        ]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->attemptRepository()->count([]));
    }

    public function testOldMcAttemptOnFlashcardAfterTypeSwitchIsNotShownAsResult(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$flashcard] = $this->createExercise($topic, $lesson, 'flashcard-oop', ContentStatus::Published, ExerciseType::Flashcard);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $attempt = new Attempt($user, $flashcard, ['selectedOptionIds' => []], 100);
        $this->entityManager()->persist($attempt);
        $this->entityManager()->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'flashcard-oop?attempt='.$attempt->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', $content);
        self::assertStringNotContainsString('Known!', $content);
        self::assertStringNotContainsString('Score:', $content);
    }

    public function testOwnAttemptFromOtherExerciseIsNotShown(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exerciseA, $optionIds] = $this->createExercise($topic, $lesson, 'exercise-a', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'exercise-b', ContentStatus::Published);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $attempt = new Attempt($user, $exerciseA, ['selectedOptionIds' => [$optionIds[0]]], 100);
        $em = $this->entityManager();
        $em->persist($attempt);
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'exercise-b?attempt='.$attempt->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Score:', $content);
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', $content);
    }

    public function testExerciseInUnpublishedLessonIsHiddenFromRegularUserButVisibleToAdmin(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $lesson->setStatus(ContentStatus::Submitted);
        $this->entityManager()->flush();
        $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'oop-basics');
        self::assertResponseStatusCodeSame(404);

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->filter('form[action="/logout"]')->form());
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $this->entityManager()->flush();
        $this->login($client, 'admin@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'oop-basics');
        self::assertResponseIsSuccessful();
    }

    public function testRejectsUnknownOptionAndEmptyMultipleSelection(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'oop-multiple', ContentStatus::Published, ExerciseType::McMultiple);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', self::PATH.'oop-basics');
        $singleToken = $crawler->filter('input[name="exercise_answer[_token]"]')->attr('value');
        self::assertIsString($singleToken);
        $client->request('POST', self::PATH.'oop-basics', [
            'exercise_answer' => [
                'selectedOptions' => 'unknown-option-id',
                '_token' => $singleToken,
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->attemptRepository()->count([]));

        $crawler = $client->request('GET', self::PATH.'oop-multiple');
        $multipleToken = $crawler->filter('input[name="exercise_answer[_token]"]')->attr('value');
        self::assertIsString($multipleToken);
        $client->request('POST', self::PATH.'oop-multiple', [
            'exercise_answer' => ['_token' => $multipleToken],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please select at least one answer.');
        self::assertSame(0, $this->attemptRepository()->count([]));
    }

    public function testForeignAttemptResultIsNotShown(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        [$exercise, $optionIds] = $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $other = $this->createUser('other@example.com', 'SicheresPasswort1!');
        $attempt = new Attempt($other, $exercise, ['selectedOptionIds' => [$optionIds[0]]], 100);
        $em = $this->entityManager();
        $em->persist($attempt);
        $em->flush();

        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->request('GET', self::PATH.'oop-basics?attempt='.$attempt->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Score:', $content);
        self::assertStringNotContainsString('Eine Klasse ist der Bauplan für Objekte.', $content);
    }

    public function testExerciseWithUmlautSlugCanBeOpened(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'übung-für-azubis', ContentStatus::Published);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.rawurlencode('übung-für-azubis'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Was ist eine Klasse?');
    }

    public function testUnpublishedOrUnknownExerciseIsNotFound(): void
    {
        $client = self::createClient();
        [, $topic, $lesson] = $this->createBaseContent();
        $this->createExercise($topic, $lesson, 'oop-basics', ContentStatus::Published);
        $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Submitted);
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', self::PATH.'draft-exercise');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', self::PATH.'unknown-exercise');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{Profession, Topic, Lesson}
     */
    private function createBaseContent(): array
    {
        $em = $this->entityManager();
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $topic->setLfNumber(5);
        $lesson = new Lesson($topic, 'lektion', 'Lektion', 'Inhalt.', ContentStatus::Published, ContentSource::Ai);
        $em->persist($profession);
        $em->persist($topic);
        $em->persist($lesson);
        $em->flush();

        return [$profession, $topic, $lesson];
    }

    /**
     * @return array{Exercise, list<string>}
     */
    private function createExercise(
        Topic $topic,
        Lesson $lesson,
        string $slug,
        ContentStatus $status,
        ExerciseType $type = ExerciseType::McSingle,
    ): array {
        $em = $this->entityManager();
        $exercise = new Exercise(
            $topic,
            $slug,
            $type,
            Difficulty::Easy,
            'Was ist eine Klasse?',
            'Eine Klasse ist der Bauplan für Objekte.',
            $status,
            ContentSource::Ai,
            $lesson,
        );
        $optionIds = [];

        if (ExerciseType::Freetext === $type) {
            $exercise->setSampleSolutionMarkdown('Musterlösung: Eine Klasse ist der Bauplan, ein Objekt eine Instanz.');
        } elseif (ExerciseType::Flashcard !== $type) {
            $optionIds[] = $exercise->addOption('Ein Bauplan für Objekte', true, 0)->getId()->toRfc4122();
            $optionIds[] = $exercise->addOption('Eine konkrete Instanz', false, 1)->getId()->toRfc4122();

            if (ExerciseType::McMultiple === $type) {
                $optionIds[] = $exercise->addOption('Eine Datenbanktabelle', true, 2)->getId()->toRfc4122();
            }
        }

        $em->persist($exercise);
        $em->flush();

        return [$exercise, $optionIds];
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function attemptRepository(): AttemptRepository
    {
        $repository = self::getContainer()->get(AttemptRepository::class);
        self::assertInstanceOf(AttemptRepository::class, $repository);

        return $repository;
    }

    private function findUser(): User
    {
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $user = $users->findOneByEmail('azubi@example.com');
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
