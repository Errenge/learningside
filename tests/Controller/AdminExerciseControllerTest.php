<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use App\Tests\Support\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class AdminExerciseControllerTest extends AdminWebTestCase
{
    public function testExerciseIndexShowsAllAndFiltersByStatus(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $this->createExercise($topic, $lesson, 'pending-exercise', ContentStatus::Submitted, 'Pending question?');
        $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Draft, 'Draft question?');

        $client->request('GET', '/admin/exercises');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Pending question?');
        self::assertSelectorTextContains('body', 'Draft question?');
        self::assertSelectorExists('a[href="/admin/exercises/new"]');

        $client->request('GET', '/admin/exercises?status=submitted');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('span[class*="bg-sky-100"]');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Pending question?', $content);
        self::assertStringNotContainsString('Draft question?', $content);

        $client->request('GET', '/admin/exercises?status=not-a-status');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Draft question?');
        self::assertSelectorTextContains('body', 'Lesson');
        self::assertSelectorExists('[title="Human-authored"]');
        self::assertSelectorExists('a[href^="/admin/exercises/"][href$="/history"]');
        self::assertSelectorExists('a[href^="/admin/exercises/"][href$="/edit"]');
    }

    public function testExerciseCanBeCreatedAsDraftWithRevisionAndSubmitted(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');

        $crawler = $client->request('GET', '/admin/exercises/new');
        $newPage = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('data-controller="exercise-options"', $newPage);
        self::assertStringContainsString('exercise_edit[options][__name__][text]', $newPage);
        self::assertStringContainsString('Simple formatting with text characters', $newPage);
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', '/admin/exercises/new', [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $lesson->getId()->toRfc4122(),
                'slug' => 'neue-uebung',
                'type' => ExerciseType::McMultiple->value,
                'difficulty' => Difficulty::Hard->value,
                'questionMarkdown' => 'Which statements are true?',
                'explanationMarkdown' => 'Because both statements are correct.',
                'options' => [
                    ['text' => 'Option A', 'isCorrect' => '1'],
                    ['text' => 'Option B', 'isCorrect' => '1'],
                    ['text' => 'Option C'],
                ],
            ],
        ]);

        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'neue-uebung');
        self::assertInstanceOf(Exercise::class, $exercise);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';
        self::assertResponseRedirects('/admin/exercises');

        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'neue-uebung');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame(ContentStatus::Draft, $exercise->getStatus());
        self::assertSame(ContentSource::Human, $exercise->getSource());
        self::assertSame(ExerciseType::McMultiple, $exercise->getType());
        self::assertSame(Difficulty::Hard, $exercise->getDifficulty());
        self::assertSame('Which statements are true?', $exercise->getQuestionMarkdown());
        self::assertSame('Because both statements are correct.', $exercise->getExplanationMarkdown());
        self::assertNotNull($exercise->getLesson());
        self::assertSame('lektion', $exercise->getLesson()->getSlug());
        self::assertNotNull($exercise->getCreatedBy());
        self::assertSame($staff->getEmail(), $exercise->getCreatedBy()->getEmail());
        $options = array_values($exercise->getOptions()->toArray());
        self::assertCount(3, $options);
        self::assertFalse($options[2]->isCorrect());

        $history = $this->revisions()->findHistory($exercise);
        self::assertCount(1, $history);
        self::assertSame(1, $history[0]->getVersionNumber());
        self::assertSame(ContentStatus::Draft, $history[0]->getStatus());
        self::assertCount(3, $history[0]->getOptions());

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise created as draft.');
        self::assertSelectorTextContains('body', 'Which statements are true?');
        self::assertSelectorTextContains('body', 'neue-uebung');

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/submit"]')->form());

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise submitted for review.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        $history = $this->revisions()->findHistory($reloaded);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());
    }

    public function testExerciseCreationValidatesOptionsAndDuplicateSlug(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $otherTopic = $this->createTopic($this->createProfession('other-profession', 'Other'), 'lf-06', 'LF6');
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $otherLesson = $this->createLesson($otherTopic, 'other-lesson', 'Other lesson');
        $this->createExercise($topic, $lesson, 'existing-exercise', ContentStatus::Published);

        $crawler = $client->request('GET', '/admin/exercises/new');
        $form = $crawler->filter('form[name="exercise_edit"]')->form();
        $client->submit($form, [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'existing-exercise',
            'exercise_edit[type]' => ExerciseType::McSingle->value,
            'exercise_edit[difficulty]' => Difficulty::Easy->value,
            'exercise_edit[questionMarkdown]' => 'Question?',
            'exercise_edit[explanationMarkdown]' => 'Explanation.',
            'exercise_edit[options][0][text]' => 'Correct',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Wrong',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="exercise_edit"]', 'already has an exercise with this slug');
        self::assertSame(1, $this->exercises()->count([]));

        $crawler = $client->request('GET', '/admin/exercises/new');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'two-correct-single',
            'exercise_edit[type]' => ExerciseType::McSingle->value,
            'exercise_edit[difficulty]' => Difficulty::Easy->value,
            'exercise_edit[questionMarkdown]' => 'Question?',
            'exercise_edit[explanationMarkdown]' => 'Explanation.',
            'exercise_edit[options][0][text]' => 'Correct A',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Correct B',
            'exercise_edit[options][1][isCorrect]' => '1',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'exactly one correct answer option');

        $crawler = $client->request('GET', '/admin/exercises/new');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'empty-option',
            'exercise_edit[type]' => ExerciseType::McSingle->value,
            'exercise_edit[difficulty]' => Difficulty::Easy->value,
            'exercise_edit[questionMarkdown]' => 'Question?',
            'exercise_edit[explanationMarkdown]' => 'Explanation.',
            'exercise_edit[options][0][text]' => 'Correct',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => '   ',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter a text for each answer option.');

        $crawler = $client->request('GET', '/admin/exercises/new');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $otherLesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'wrong-lesson',
            'exercise_edit[type]' => ExerciseType::McSingle->value,
            'exercise_edit[difficulty]' => Difficulty::Easy->value,
            'exercise_edit[questionMarkdown]' => 'Question?',
            'exercise_edit[explanationMarkdown]' => 'Explanation.',
            'exercise_edit[options][0][text]' => 'Correct',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Wrong',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="exercise_edit"]', 'does not belong to the selected topic');
        self::assertNull($this->exercises()->findOneByTopicAndSlug($topic, 'wrong-lesson'));
    }

    public function testSubmittedExerciseCanBePublishedAndRejectedWithReason(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $toPublish = $this->createExercise($topic, $lesson, 'publish-me', ContentStatus::Submitted);
        $toReject = $this->createExercise($topic, $lesson, 'reject-me', ContentStatus::Submitted);

        $publishBase = '/admin/exercises/'.$toPublish->getId()->toRfc4122();
        $publishUrl = $publishBase.'/edit';
        $crawler = $client->request('GET', $publishUrl);
        self::assertSelectorExists('form[action="'.$publishBase.'/publish"][data-controller="confirm"]');
        $client->submit($crawler->filter('form[action="'.$publishBase.'/publish"]')->form());

        self::assertResponseRedirects($publishUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise published.');

        $this->entityManager()->clear();
        $published = $this->exercises()->findOneById($toPublish->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $published);
        self::assertSame(ContentStatus::Published, $published->getStatus());
        self::assertNotNull($published->getReviewedBy());
        self::assertSame($staff->getEmail(), $published->getReviewedBy()->getEmail());
        self::assertNotNull($published->getReviewedAt());
        self::assertNull($published->getReviewNote());
        $history = $this->revisions()->findHistory($published);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());

        $rejectBase = '/admin/exercises/'.$toReject->getId()->toRfc4122();
        $rejectUrl = $rejectBase.'/edit';
        $crawler = $client->request('GET', $rejectUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => 'Please add more details.',
        ]);

        self::assertResponseRedirects($rejectUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise rejected.');
        self::assertSelectorTextContains('body', 'Please add more details.');

        $this->entityManager()->clear();
        $rejected = $this->exercises()->findOneById($toReject->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $rejected);
        self::assertSame(ContentStatus::Rejected, $rejected->getStatus());
        self::assertNotNull($rejected->getReviewedBy());
        self::assertNotNull($rejected->getReviewedAt());
        self::assertSame('Please add more details.', $rejected->getReviewNote());
        $history = $this->revisions()->findHistory($rejected);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertSame('Please add more details.', $history[0]->getReviewNote());
    }

    public function testRejectPendingRevisionKeepsLiveExercisePublished(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[questionMarkdown]' => 'Staged question?',
            'exercise_edit[explanationMarkdown]' => 'Staged explanation.',
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Change saved as pending revision.');

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => 'Please rephrase the question.',
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Pending change rejected.');

        $client->request('GET', $baseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Please rephrase the question.');
        self::assertSelectorTextContains('body', 'Rejected');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        self::assertNull($reloaded->getReviewNote());

        $history = $this->revisions()->findHistory($reloaded);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertSame('Please rephrase the question.', $history[0]->getReviewNote());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());
    }

    public function testPublishedExerciseEditStagesRevisionAndPublishAppliesIt(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $otherLesson = $this->createLesson($topic, 'other-lesson', 'Other lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';

        $crawler = $client->request('GET', $editUrl);
        self::assertSelectorTextContains('body', 'The topic cannot be changed while the exercise is published.');
        self::assertSelectorExists('select[name="exercise_edit[lesson]"]:not([disabled])');
        self::assertSelectorExists('select[name="exercise_edit[topic]"][disabled]');
        $form = $crawler->filter('form[name="exercise_edit"]')->form();
        $client->submit($form, [
            'exercise_edit[questionMarkdown]' => 'Staged question?',
            'exercise_edit[explanationMarkdown]' => 'Staged explanation.',
            'exercise_edit[difficulty]' => Difficulty::Hard->value,
            'exercise_edit[options][0][text]' => 'Staged correct',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Staged wrong',
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Change saved as pending revision.');
        self::assertSelectorTextContains('body', 'A change to this published exercise is waiting for review.');

        $this->entityManager()->clear();
        $live = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $live);
        self::assertSame('Was ist eine Klasse?', $live->getQuestionMarkdown());
        self::assertSame(Difficulty::Easy, $live->getDifficulty());
        self::assertCount(2, $live->getOptions());
        $history = $this->revisions()->findHistory($live);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());
        self::assertSame('Staged question?', $history[0]->getQuestionMarkdown());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());

        $crawler = $client->request('GET', $editUrl);
        self::assertSelectorExists('a[href="'.$baseUrl.'/history"]');
        self::assertSelectorExists('form[action="'.$baseUrl.'/publish"][data-controller="confirm"]');
        self::assertSelectorNotExists('form[action="'.$baseUrl.'/revert/1"]');
        self::assertStringContainsString('Staged question?', (string) $client->getResponse()->getContent());
        $crawler = $client->request('GET', $baseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="exercise_edit"]');
        self::assertSelectorExists('a[href="'.$baseUrl.'/edit"]');
        self::assertSelectorTextContains('ul[role="list"]', '-');
        $historyContent = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Version history', $historyContent);
        self::assertStringContainsString('Staged question?', $historyContent);
        self::assertStringContainsString('v1', $historyContent);
        self::assertStringContainsString('v2', $historyContent);
        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/publish"]')->form());
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise published.');

        $this->entityManager()->clear();
        $published = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $published);
        self::assertSame(ContentStatus::Published, $published->getStatus());
        self::assertSame('Staged question?', $published->getQuestionMarkdown());
        self::assertSame('Staged explanation.', $published->getExplanationMarkdown());
        self::assertSame(Difficulty::Hard, $published->getDifficulty());
        $options = array_values($published->getOptions()->toArray());
        self::assertSame('Staged correct', $options[0]->getText());
        self::assertNotNull($published->getReviewedBy());
        self::assertSame($staff->getEmail(), $published->getReviewedBy()->getEmail());
        self::assertNotNull($published->getLesson());
        self::assertSame('lektion', $published->getLesson()->getSlug());
        self::assertSame('other-lesson', $otherLesson->getSlug());
        $history = $this->revisions()->findHistory($published);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());

        // A lesson change is applied immediately, content changes stay a pending revision.
        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $otherLesson->getId()->toRfc4122(),
                'slug' => 'live-exercise',
                'type' => ExerciseType::McSingle->value,
                'difficulty' => Difficulty::Hard->value,
                'questionMarkdown' => 'Another question?',
                'explanationMarkdown' => 'Staged explanation.',
                'options' => [
                    ['text' => 'Staged correct', 'isCorrect' => '1'],
                    ['text' => 'Staged wrong'],
                ],
            ],
        ]);
        self::assertResponseRedirects($editUrl);
        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertNotNull($reloaded->getLesson());
        self::assertSame('other-lesson', $reloaded->getLesson()->getSlug());
        self::assertSame('Staged question?', $reloaded->getQuestionMarkdown());
        $pending = $this->revisions()->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame('Another question?', $pending->getQuestionMarkdown());
    }

    public function testLessonCanBeChangedOnPublishedExerciseWithoutContentRevision(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $otherLesson = $this->createLesson($topic, 'other-lesson', 'Other lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $withoutLesson = $this->createExercise($topic, null, 'no-lesson', ContentStatus::Published);
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[lesson]' => $otherLesson->getId()->toRfc4122(),
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson updated.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertNotNull($reloaded->getLesson());
        self::assertSame('other-lesson', $reloaded->getLesson()->getSlug());
        self::assertNull($this->revisions()->findPendingForExercise($reloaded));
        self::assertCount(0, $this->revisions()->findHistory($reloaded));

        // A published exercise without a lesson can be assigned to one as well.
        $noLessonUrl = '/admin/exercises/'.$withoutLesson->getId()->toRfc4122().'/edit';
        $crawler = $client->request('GET', $noLessonUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
        ]);
        self::assertResponseRedirects($noLessonUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson updated.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($withoutLesson->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertNotNull($reloaded->getLesson());
        self::assertSame('lektion', $reloaded->getLesson()->getSlug());
        self::assertNull($this->revisions()->findPendingForExercise($reloaded));
        self::assertCount(0, $this->revisions()->findHistory($reloaded));
    }

    public function testEditingDraftUpdatesOptionsAndValidatesMinimumCount(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $otherLesson = $this->createLesson($topic, 'other-lesson', 'Other lesson');
        $exercise = $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Draft);
        $exercise->addOption('Third option', false, 2);
        $this->entityManager()->flush();
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $otherLesson->getId()->toRfc4122(),
                'slug' => 'renamed-exercise',
                'type' => ExerciseType::McMultiple->value,
                'difficulty' => Difficulty::Medium->value,
                'questionMarkdown' => 'Updated draft question?',
                'explanationMarkdown' => 'Updated draft explanation.',
                'options' => [
                    ['text' => 'Updated A', 'isCorrect' => '1'],
                    ['text' => 'Updated B'],
                ],
            ],
        ]);

        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        self::assertResponseRedirects($baseUrl.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise updated.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('renamed-exercise', $reloaded->getSlug());
        self::assertSame('Updated draft question?', $reloaded->getQuestionMarkdown());
        self::assertSame('Updated draft explanation.', $reloaded->getExplanationMarkdown());
        self::assertSame(ExerciseType::McMultiple, $reloaded->getType());
        self::assertSame(Difficulty::Medium, $reloaded->getDifficulty());
        self::assertSame(ContentStatus::Draft, $reloaded->getStatus());
        self::assertNotNull($reloaded->getLesson());
        self::assertSame('other-lesson', $reloaded->getLesson()->getSlug());
        $options = array_values($reloaded->getOptions()->toArray());
        self::assertCount(2, $options);
        self::assertSame('Updated A', $options[0]->getText());
        self::assertTrue($options[0]->isCorrect());
        self::assertSame('Updated B', $options[1]->getText());
        self::assertFalse($options[1]->isCorrect());
        $history = $this->revisions()->findHistory($reloaded);
        self::assertCount(1, $history);
        self::assertSame('renamed-exercise', $history[0]->getSlug());
        self::assertCount(2, $history[0]->getOptions());

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $otherLesson->getId()->toRfc4122(),
                'slug' => 'renamed-exercise',
                'type' => ExerciseType::McMultiple->value,
                'difficulty' => Difficulty::Medium->value,
                'questionMarkdown' => 'Updated draft question?',
                'explanationMarkdown' => 'Updated draft explanation.',
                'options' => [
                    ['text' => 'Only one', 'isCorrect' => '1'],
                ],
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'at least two answer options');
    }

    public function testEditingDraftShowsInlineErrorsForDuplicateSlugAndForeignLesson(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $otherTopic = $this->createTopic($this->createProfession('other-profession', 'Other'), 'lf-06', 'LF6');
        $otherLesson = $this->createLesson($otherTopic, 'other-lesson', 'Other lesson');
        $draft = $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Draft);
        $this->createExercise($topic, $lesson, 'existing-exercise', ContentStatus::Draft);
        $draftId = $draft->getId()->toRfc4122();
        $editUrl = '/admin/exercises/'.$draftId.'/edit';

        $crawler = $client->request('GET', $editUrl);
        self::assertSelectorTextContains('select[name="exercise_edit[lesson]"]', 'Lesson');
        self::assertSelectorTextNotContains('select[name="exercise_edit[lesson]"]', 'LF5 – Lesson');
        self::assertSelectorTextNotContains('select[name="exercise_edit[lesson]"]', 'Other lesson');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[slug]' => 'existing-exercise',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="exercise_edit"]', 'already has an exercise with this slug');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($draftId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('draft-exercise', $reloaded->getSlug());

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $otherLesson->getId()->toRfc4122(),
                'slug' => 'draft-exercise',
                'type' => ExerciseType::McSingle->value,
                'difficulty' => Difficulty::Easy->value,
                'questionMarkdown' => 'Was ist eine Klasse?',
                'explanationMarkdown' => 'Eine Klasse ist der Bauplan.',
                'options' => [
                    ['text' => 'Ein Bauplan für Objekte', 'isCorrect' => '1'],
                    ['text' => 'Eine konkrete Instanz'],
                ],
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('form[name="exercise_edit"] .form-errors li');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($draftId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertNotNull($reloaded->getLesson());
        self::assertSame('lektion', $reloaded->getLesson()->getSlug());
    }

    public function testEditingPublishedExerciseBackToLiveContentDiscardsPendingRevision(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[questionMarkdown]' => 'Staged question?',
        ]);
        self::assertResponseRedirects($editUrl);

        $crawler = $client->request('GET', $editUrl);
        self::assertStringContainsString('Staged question?', (string) $client->getResponse()->getContent());
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[questionMarkdown]' => 'Was ist eine Klasse?',
            'exercise_edit[explanationMarkdown]' => 'Eine Klasse ist der Bauplan.',
            'exercise_edit[options][0][text]' => 'Ein Bauplan für Objekte',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Eine konkrete Instanz',
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Pending change discarded');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        self::assertCount(1, $this->revisions()->findHistory($reloaded));
    }

    public function testSavingPendingRevisionUnchangedShowsNoChangesAndKeepsRevision(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $revisionService->stagePublishedChange(
            $exercise,
            'live-exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Staged question?',
            'Eine Klasse ist der Bauplan.',
            [['text' => 'Ein Bauplan für Objekte', 'isCorrect' => true], ['text' => 'Eine konkrete Instanz', 'isCorrect' => false]],
            ContentSource::Human,
        );
        $this->entityManager()->flush();

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form());
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'No changes to save.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        $history = $this->revisions()->findHistory($reloaded);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());
        self::assertSame('Staged question?', $history[0]->getQuestionMarkdown());
    }

    public function testRejectingPublishedExerciseWithoutPendingRevisionFails(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $client->request('POST', $editUrl, [
            'reject_content' => [
                'reason' => 'Not allowed',
                '_token' => $this->csrfToken($client, 'reject_content'),
            ],
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewNote());
    }

    public function testRevertGuardsForNonPublishedUnknownUnpublishedAndSlugConflictVersions(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $workflow = self::getContainer()->get(ContentWorkflow::class);
        self::assertInstanceOf(ContentWorkflow::class, $workflow);

        $draft = $this->createExercise($topic, $lesson, 'draft-exercise', ContentStatus::Draft);
        $published = $this->createExercise($topic, $lesson, 'published-exercise', ContentStatus::Published);
        $revisionService->ensurePublishedRevision($published);
        $revisionService->stagePublishedChange(
            $published,
            'published-exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Pending question?',
            'Pending explanation.',
            [['text' => 'Pending correct', 'isCorrect' => true], ['text' => 'Pending wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        $conflict = $this->createExercise($topic, $lesson, 'old-slug', ContentStatus::Published);
        $revisionService->ensurePublishedRevision($conflict);
        $pending = $revisionService->stagePublishedChange(
            $conflict,
            'new-slug',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Updated question?',
            'Updated explanation.',
            [['text' => 'Updated correct', 'isCorrect' => true], ['text' => 'Updated wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $workflow->publishExerciseRevision($conflict, $pending, $staff);
        $this->entityManager()->flush();
        $this->createExercise($topic, $lesson, 'old-slug', ContentStatus::Draft);

        $draftBase = '/admin/exercises/'.$draft->getId()->toRfc4122();
        $client->request('POST', $draftBase.'/revert/1', [
            '_token' => $this->csrfToken($client, 'admin_exercise_revert_'.$draft->getId()->toRfc4122().'_1'),
        ]);
        self::assertResponseRedirects($draftBase.'/history');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'cannot be restored as a pending change');

        $publishedBase = '/admin/exercises/'.$published->getId()->toRfc4122();
        $client->request('POST', $publishedBase.'/revert/99', [
            '_token' => $this->csrfToken($client, 'admin_exercise_revert_'.$published->getId()->toRfc4122().'_99'),
        ]);
        self::assertResponseRedirects($publishedBase.'/history');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'selected version was not found');

        $client->request('POST', $publishedBase.'/revert/2', [
            '_token' => $this->csrfToken($client, 'admin_exercise_revert_'.$published->getId()->toRfc4122().'_2'),
        ]);
        self::assertResponseRedirects($publishedBase.'/history');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'cannot be restored as a pending change');

        $conflictBase = '/admin/exercises/'.$conflict->getId()->toRfc4122();
        $client->request('POST', $conflictBase.'/revert/1', [
            '_token' => $this->csrfToken($client, 'admin_exercise_revert_'.$conflict->getId()->toRfc4122().'_1'),
        ]);
        self::assertResponseRedirects($conflictBase.'/history');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'cannot be restored as a pending change');
    }

    public function testPromoteGuardsRejectNonPublishedAndMissingPendingRevision(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $submitted = $this->createExercise($topic, $lesson, 'submitted-exercise', ContentStatus::Submitted);
        $published = $this->createExercise($topic, $lesson, 'published-exercise', ContentStatus::Published);

        $submittedBase = '/admin/exercises/'.$submitted->getId()->toRfc4122();
        $client->request('POST', $submittedBase.'/promote', [
            '_token' => $this->csrfToken($client, 'admin_exercise_promote_'.$submitted->getId()->toRfc4122()),
            'new_slug' => 'new-from-submitted',
        ]);
        self::assertResponseRedirects($submittedBase.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        $publishedBase = '/admin/exercises/'.$published->getId()->toRfc4122();
        $client->request('POST', $publishedBase.'/promote', [
            '_token' => $this->csrfToken($client, 'admin_exercise_promote_'.$published->getId()->toRfc4122()),
            'new_slug' => 'new-from-published',
        ]);
        self::assertResponseRedirects($publishedBase.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        self::assertNull($this->exercises()->findOneBy(['slug' => 'new-from-submitted']));
        self::assertNull($this->exercises()->findOneBy(['slug' => 'new-from-published']));
    }

    public function testRevertStagesPreviousPublishedVersionAndPublishRestoresIt(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'revert-me', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';

        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $workflow = self::getContainer()->get(ContentWorkflow::class);
        self::assertInstanceOf(ContentWorkflow::class, $workflow);
        $revisionService->ensurePublishedRevision($exercise);
        $pending = $revisionService->stagePublishedChange(
            $exercise,
            'revert-me',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Updated question?',
            'Updated explanation.',
            [['text' => 'Updated correct', 'isCorrect' => true], ['text' => 'Updated wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $workflow->publishExerciseRevision($exercise, $pending, $staff);
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        $crawler = $client->request('GET', $baseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="exercise_edit"]');
        self::assertSelectorExists('form[action="'.$baseUrl.'/revert/1"]');
        self::assertSelectorNotExists('form[action="'.$baseUrl.'/revert/2"]');
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/revert/1"]')->form());

        self::assertResponseRedirects($baseUrl.'/history');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Previous version staged as pending change.');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Updated question?', $reloaded->getQuestionMarkdown());
        $history = $this->revisions()->findHistory($reloaded);
        self::assertCount(3, $history);
        self::assertSame(3, $history[0]->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());
        self::assertSame('Was ist eine Klasse?', $history[0]->getQuestionMarkdown());

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/publish"]')->form());
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise published.');

        $this->entityManager()->clear();
        $restored = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $restored);
        self::assertSame('Was ist eine Klasse?', $restored->getQuestionMarkdown());
        $options = array_values($restored->getOptions()->toArray());
        self::assertSame('Ein Bauplan für Objekte', $options[0]->getText());
        $history = $this->revisions()->findHistory($restored);
        self::assertCount(3, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());
    }

    public function testPromotePendingRevisionCreatesNewSubmittedExercise(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';

        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $revisionService->stagePublishedChange(
            $exercise,
            'live-exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Promoted question?',
            'Promoted explanation.',
            [['text' => 'Promoted correct', 'isCorrect' => true], ['text' => 'Promoted wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        $this->entityManager()->flush();

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/promote"]')->form(), [
            'new_slug' => 'promoted-exercise',
        ]);

        $newExercise = $this->exercises()->findOneByTopicAndSlug($topic, 'promoted-exercise');
        self::assertInstanceOf(Exercise::class, $newExercise);
        $newBaseUrl = '/admin/exercises/'.$newExercise->getId()->toRfc4122();
        self::assertResponseRedirects($newBaseUrl.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'New exercise created from the pending change.');
        self::assertSelectorExists('a[href="'.$baseUrl.'/edit"]');
        self::assertSelectorTextContains('body', 'Origin');

        $client->request('GET', $newBaseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.$baseUrl.'/edit"]');
        self::assertSelectorTextContains('body', 'Origin: created from');

        $client->request('GET', $baseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.$newBaseUrl.'/edit"]');
        self::assertSelectorTextContains('body', 'New exercise created from this one');

        $this->entityManager()->clear();
        $original = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $original);
        self::assertSame('Was ist eine Klasse?', $original->getQuestionMarkdown());
        self::assertNull($original->getSourceExercise());
        $history = $this->revisions()->findHistory($original);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Archived, $history[0]->getStatus());
        self::assertStringContainsString('promoted-exercise', (string) $history[0]->getReviewNote());

        $newExercise = $this->exercises()->findOneByTopicAndSlug($topic, 'promoted-exercise');
        self::assertInstanceOf(Exercise::class, $newExercise);
        self::assertSame(ContentStatus::Submitted, $newExercise->getStatus());
        self::assertSame('Promoted question?', $newExercise->getQuestionMarkdown());
        self::assertNotNull($newExercise->getCreatedBy());
        self::assertSame($staff->getEmail(), $newExercise->getCreatedBy()->getEmail());
        self::assertNotNull($newExercise->getLesson());
        self::assertSame('lektion', $newExercise->getLesson()->getSlug());
        self::assertNotNull($newExercise->getSourceExercise());
        self::assertSame($baseUrl, '/admin/exercises/'.$newExercise->getSourceExercise()->getId()->toRfc4122());
        self::assertSame('live-exercise', $newExercise->getSourceExercise()->getSlug());
        self::assertCount(1, $this->revisions()->findHistory($newExercise));
    }

    public function testPromoteValidatesNewSlugAndRequiresPendingRevision(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $revisionService->stagePublishedChange(
            $exercise,
            'live-exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Pending question?',
            'Pending explanation.',
            [['text' => 'Pending correct', 'isCorrect' => true], ['text' => 'Pending wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        $this->entityManager()->flush();

        $crawler = $client->request('GET', $baseUrl.'/edit');
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/promote"]')->form(), [
            'new_slug' => 'Invalid Slug!',
        ]);
        self::assertResponseRedirects($baseUrl.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'must contain only lowercase letters');

        $crawler = $client->request('GET', $baseUrl.'/edit');
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/promote"]')->form(), [
            'new_slug' => 'live-exercise',
        ]);
        self::assertResponseRedirects($baseUrl.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'already has an exercise with this slug');
        self::assertSame(1, $this->exercises()->count([]));
    }

    public function testExerciseCreateAndEditAllowGermanUmlautsInSlug(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');

        $crawler = $client->request('GET', '/admin/exercises/new');
        $token = $crawler->filter('form[name="exercise_edit"] input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', '/admin/exercises/new', [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $lesson->getId()->toRfc4122(),
                'slug' => 'übung-für-azubis',
                'type' => ExerciseType::McSingle->value,
                'difficulty' => Difficulty::Easy->value,
                'questionMarkdown' => 'Frage mit Umlaut-Slug?',
                'explanationMarkdown' => 'Erklärung.',
                'options' => [
                    ['text' => 'Richtig', 'isCorrect' => '1'],
                    ['text' => 'Falsch'],
                ],
            ],
        ]);
        self::assertResponseRedirects('/admin/exercises');

        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'übung-für-azubis');
        self::assertInstanceOf(Exercise::class, $exercise);
        $editUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[slug]' => 'übung-überarbeitet',
        ]);
        self::assertResponseRedirects($editUrl);

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('übung-überarbeitet', $reloaded->getSlug());
    }

    public function testPromoteAllowsGermanUmlautSlug(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'live-exercise', ContentStatus::Published);
        $baseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $revisionService = self::getContainer()->get(ExerciseRevisionService::class);
        self::assertInstanceOf(ExerciseRevisionService::class, $revisionService);
        $revisionService->stagePublishedChange(
            $exercise,
            'live-exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Umlaut question?',
            'Umlaut explanation.',
            [['text' => 'Umlaut correct', 'isCorrect' => true], ['text' => 'Umlaut wrong', 'isCorrect' => false]],
            ContentSource::Human,
        );
        $this->entityManager()->flush();

        $crawler = $client->request('GET', $baseUrl.'/edit');
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/promote"]')->form(), [
            'new_slug' => 'übung-neu-äöüß',
        ]);

        $newExercise = $this->exercises()->findOneByTopicAndSlug($topic, 'übung-neu-äöüß');
        self::assertInstanceOf(Exercise::class, $newExercise);
        self::assertResponseRedirects('/admin/exercises/'.$newExercise->getId()->toRfc4122().'/edit');
        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneByTopicAndSlug($topic, 'übung-neu-äöüß');
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertNotNull($reloaded->getCreatedBy());
        self::assertSame($staff->getEmail(), $reloaded->getCreatedBy()->getEmail());
    }

    public function testWorkflowActionsRequireCsrfPostAndValidTransition(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $draft = $this->createExercise($topic, $lesson, 'csrf-exercise', ContentStatus::Draft);
        $id = $draft->getId()->toRfc4122();
        $editUrl = '/admin/exercises/'.$id.'/edit';

        $client->request('POST', '/admin/exercises/'.$id.'/submit', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/exercises/'.$id.'/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/exercises/'.$id.'/revert/1', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/exercises/'.$id.'/promote', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/exercises/'.$id.'/publish');
        self::assertResponseStatusCodeSame(405);

        $client->request('POST', $editUrl, [
            'reject_content' => ['reason' => 'Invalid CSRF', '_token' => 'invalid'],
        ]);
        self::assertResponseStatusCodeSame(422);

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($id);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Draft, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewNote());

        $crawler = $client->request('GET', $editUrl);
        $submitToken = $crawler->filter('form[action="/admin/exercises/'.$id.'/submit"] input[name="_token"]')->attr('value');
        self::assertIsString($submitToken);
        $client->request('POST', '/admin/exercises/'.$id.'/submit', ['_token' => $submitToken]);
        self::assertResponseRedirects($editUrl);

        // Submitting an already submitted exercise is rejected by the workflow service.
        $client->request('POST', '/admin/exercises/'.$id.'/submit', ['_token' => $submitToken]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($id);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
    }

    public function testFreetextExerciseCanBeCreatedEditedPublishedAndStagedWithSampleSolution(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');

        $crawler = $client->request('GET', '/admin/exercises/new');
        self::assertSelectorExists('textarea[name="exercise_edit[sampleSolutionMarkdown]"]');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'freetext-missing',
            'exercise_edit[type]' => ExerciseType::Freetext->value,
            'exercise_edit[difficulty]' => Difficulty::Medium->value,
            'exercise_edit[questionMarkdown]' => 'Explain OOP.',
            'exercise_edit[explanationMarkdown]' => 'Because OOP bundles data and behaviour.',
            'exercise_edit[sampleSolutionMarkdown]' => '   ',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter the sample solution.');
        self::assertNull($this->exercises()->findOneByTopicAndSlug($topic, 'freetext-missing'));

        $crawler = $client->request('GET', '/admin/exercises/new');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'freetext-oop',
            'exercise_edit[type]' => ExerciseType::Freetext->value,
            'exercise_edit[difficulty]' => Difficulty::Medium->value,
            'exercise_edit[questionMarkdown]' => 'Explain OOP.',
            'exercise_edit[explanationMarkdown]' => 'Because OOP bundles data and behaviour.',
            'exercise_edit[sampleSolutionMarkdown]' => 'Sample solution v1.',
        ]);
        self::assertResponseRedirects('/admin/exercises');

        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        $exerciseId = $exercise->getId()->toRfc4122();
        $baseUrl = '/admin/exercises/'.$exerciseId;
        $editUrl = $baseUrl.'/edit';
        self::assertSame(ExerciseType::Freetext, $exercise->getType());
        self::assertSame('Sample solution v1.', $exercise->getSampleSolutionMarkdown());
        self::assertCount(0, $exercise->getOptions());
        $history = $this->revisions()->findHistory($exercise);
        self::assertCount(1, $history);
        self::assertSame('Sample solution v1.', $history[0]->getSampleSolutionMarkdown());

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[sampleSolutionMarkdown]' => 'Sample solution v2.',
        ]);
        self::assertResponseRedirects($editUrl);
        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame('Sample solution v2.', $exercise->getSampleSolutionMarkdown());

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/submit"]')->form());
        self::assertResponseRedirects($editUrl);
        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/publish"]')->form());
        self::assertResponseRedirects($editUrl);
        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame('published', $exercise->getStatus()->value);
        self::assertSame('Sample solution v2.', $exercise->getSampleSolutionMarkdown());

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[sampleSolutionMarkdown]' => 'Sample solution v3.',
        ]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Change saved as pending revision.');

        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame('Sample solution v2.', $exercise->getSampleSolutionMarkdown());
        $pending = $this->revisions()->findPendingForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame('Sample solution v3.', $pending->getSampleSolutionMarkdown());

        $client->request('GET', $baseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Sample solution v3.');
        self::assertSelectorTextContains('body', 'Sample solution v2.');

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/publish"]')->form());
        self::assertResponseRedirects($editUrl);
        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame('Sample solution v3.', $exercise->getSampleSolutionMarkdown());
    }

    public function testExerciseFormAdaptsSectionsToSelectedType(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');

        $freetext = new Exercise(
            $topic,
            'freetext-form',
            ExerciseType::Freetext,
            Difficulty::Easy,
            'Explain OOP.',
            'Explanation.',
            ContentStatus::Draft,
            ContentSource::Human,
            $lesson,
        );
        $freetext->setSampleSolutionMarkdown('Sample.');
        $flashcard = new Exercise(
            $topic,
            'flashcard-form',
            ExerciseType::Flashcard,
            Difficulty::Easy,
            'Front?',
            'Back.',
            ContentStatus::Draft,
            ContentSource::Human,
            $lesson,
        );
        $em = $this->entityManager();
        $em->persist($freetext);
        $em->persist($flashcard);
        $em->flush();
        $freetextUrl = '/admin/exercises/'.$freetext->getId()->toRfc4122().'/edit';
        $flashcardUrl = '/admin/exercises/'.$flashcard->getId()->toRfc4122().'/edit';

        $client->request('GET', '/admin/exercises/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-controller="exercise-type"]');
        self::assertSelectorExists('select[data-exercise-type-target="type"][data-action="change->exercise-type#update"]');
        self::assertSelectorExists('fieldset[data-exercise-type-target="options"]:not([hidden])');
        self::assertSelectorExists('input[name="exercise_edit[options][0][text]"]:not([required])');
        self::assertSelectorExists('[data-exercise-type-target="sampleSolution"][hidden]');
        self::assertSelectorExists('[data-exercise-type-target="flashcardHint"][hidden]');

        $client->request('GET', $freetextUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('fieldset[data-exercise-type-target="options"][hidden]');
        self::assertSelectorExists('[data-exercise-type-target="sampleSolution"]:not([hidden])');
        self::assertSelectorExists('[data-exercise-type-target="flashcardHint"][hidden]');

        $client->request('GET', $flashcardUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('fieldset[data-exercise-type-target="options"][hidden]');
        self::assertSelectorExists('[data-exercise-type-target="sampleSolution"][hidden]');
        self::assertSelectorExists('[data-exercise-type-target="flashcardHint"]:not([hidden])');
    }

    public function testFlashcardExerciseCanBeCreatedWithoutOptionsOrSampleSolution(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');

        $crawler = $client->request('GET', '/admin/exercises/new');
        $client->submit($crawler->filter('form[name="exercise_edit"]')->form(), [
            'exercise_edit[topic]' => $topic->getId()->toRfc4122(),
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'flashcard-oop',
            'exercise_edit[type]' => ExerciseType::Flashcard->value,
            'exercise_edit[difficulty]' => Difficulty::Easy->value,
            'exercise_edit[questionMarkdown]' => 'Was ist eine Klasse?',
            'exercise_edit[explanationMarkdown]' => 'Eine Klasse ist der Bauplan für Objekte.',
            'exercise_edit[sampleSolutionMarkdown]' => 'Ignored sample.',
            'exercise_edit[options]' => [
                ['text' => 'Ignored option', 'isCorrect' => '1'],
            ],
        ]);
        self::assertResponseRedirects('/admin/exercises');

        $this->entityManager()->clear();
        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'flashcard-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame(ExerciseType::Flashcard, $exercise->getType());
        self::assertSame('Was ist eine Klasse?', $exercise->getQuestionMarkdown());
        self::assertSame('Eine Klasse ist der Bauplan für Objekte.', $exercise->getExplanationMarkdown());
        self::assertNull($exercise->getSampleSolutionMarkdown());
        self::assertCount(0, $exercise->getOptions());
        $history = $this->revisions()->findHistory($exercise);
        self::assertCount(1, $history);
        self::assertSame(ExerciseType::Flashcard, $history[0]->getType());
        self::assertNull($history[0]->getSampleSolutionMarkdown());
    }

    public function testChangingExerciseTypeClearsIrrelevantFields(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = $this->createExercise($topic, $lesson, 'type-switch', ContentStatus::Draft);
        $exerciseId = $exercise->getId()->toRfc4122();
        $editUrl = '/admin/exercises/'.$exerciseId.'/edit';

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $lesson->getId()->toRfc4122(),
                'slug' => 'type-switch',
                'type' => ExerciseType::Freetext->value,
                'difficulty' => Difficulty::Medium->value,
                'questionMarkdown' => 'Explain OOP.',
                'explanationMarkdown' => 'Explanation.',
                'sampleSolutionMarkdown' => 'Sample solution.',
                'options' => [
                    ['text' => 'Ignored A', 'isCorrect' => '1'],
                    ['text' => 'Ignored B'],
                ],
            ],
        ]);
        self::assertResponseRedirects($editUrl);

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ExerciseType::Freetext, $reloaded->getType());
        self::assertSame('Sample solution.', $reloaded->getSampleSolutionMarkdown());
        self::assertCount(0, $reloaded->getOptions());

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('input[name="exercise_edit[_token]"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', $editUrl, [
            'exercise_edit' => [
                '_token' => $token,
                'topic' => $topic->getId()->toRfc4122(),
                'lesson' => $lesson->getId()->toRfc4122(),
                'slug' => 'type-switch',
                'type' => ExerciseType::McSingle->value,
                'difficulty' => Difficulty::Medium->value,
                'questionMarkdown' => 'Explain OOP.',
                'explanationMarkdown' => 'Explanation.',
                'sampleSolutionMarkdown' => 'Sample solution.',
                'options' => [
                    ['text' => 'Option A', 'isCorrect' => '1'],
                    ['text' => 'Option B'],
                ],
            ],
        ]);
        self::assertResponseRedirects($editUrl);

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ExerciseType::McSingle, $reloaded->getType());
        self::assertNull($reloaded->getSampleSolutionMarkdown());
        self::assertCount(2, $reloaded->getOptions());
    }

    public function testUnknownExerciseReturnsNotFound(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);

        $client->request('GET', '/admin/exercises/not-a-uuid/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/exercises/not-a-uuid/history');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/exercises/00000000-0000-4000-8000-000000000000/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/exercises/00000000-0000-4000-8000-000000000000/history');
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', '/admin/exercises/not-a-uuid/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(404);
    }

    private function createExercise(
        Topic $topic,
        ?Lesson $lesson,
        string $slug,
        ContentStatus $status,
        string $question = 'Was ist eine Klasse?',
    ): Exercise {
        $exercise = new Exercise(
            $topic,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Easy,
            $question,
            'Eine Klasse ist der Bauplan.',
            $status,
            ContentSource::Human,
            $lesson,
        );
        $exercise->addOption('Ein Bauplan für Objekte', true, 0);
        $exercise->addOption('Eine konkrete Instanz', false, 1);

        $this->entityManager()->persist($exercise);
        $this->entityManager()->flush();

        return $exercise;
    }

    private function exercises(): ExerciseRepository
    {
        $repository = self::getContainer()->get(ExerciseRepository::class);
        self::assertInstanceOf(ExerciseRepository::class, $repository);

        return $repository;
    }

    private function revisions(): ExerciseRevisionRepository
    {
        $repository = self::getContainer()->get(ExerciseRevisionRepository::class);
        self::assertInstanceOf(ExerciseRevisionRepository::class, $repository);

        return $repository;
    }

    private function csrfToken(KernelBrowser $client, string $tokenId): string
    {
        $request = $client->getRequest();
        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);

        try {
            $manager = self::getContainer()->get('security.csrf.token_manager');
            self::assertInstanceOf(CsrfTokenManagerInterface::class, $manager);
            $token = $manager->getToken($tokenId)->getValue();
            $request->getSession()->save();

            return $token;
        } finally {
            $requestStack->pop();
        }
    }
}
