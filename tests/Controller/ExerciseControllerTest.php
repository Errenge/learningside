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
        $optionIds[] = $exercise->addOption('Ein Bauplan für Objekte', true, 0)->getId()->toRfc4122();
        $optionIds[] = $exercise->addOption('Eine konkrete Instanz', false, 1)->getId()->toRfc4122();

        if (ExerciseType::McMultiple === $type) {
            $optionIds[] = $exercise->addOption('Eine Datenbanktabelle', true, 2)->getId()->toRfc4122();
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
