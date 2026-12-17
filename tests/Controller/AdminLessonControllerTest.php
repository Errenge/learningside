<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Lesson;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\LessonRepository;
use App\Tests\Support\AdminWebTestCase;

final class AdminLessonControllerTest extends AdminWebTestCase
{
    public function testLessonIndexShowsAllAndFiltersByStatus(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $this->createLesson($topic, 'pending-lesson', 'Pending Lesson', ContentStatus::Submitted);
        $this->createLesson($topic, 'draft-lesson', 'Draft Lesson', ContentStatus::Draft);

        $client->request('GET', '/admin/lessons');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Pending Lesson');
        self::assertSelectorTextContains('body', 'Draft Lesson');

        $client->request('GET', '/admin/lessons?status=submitted');
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Pending Lesson', $content);
        self::assertStringNotContainsString('Draft Lesson', $content);

        $client->request('GET', '/admin/lessons?status=not-a-status');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Draft Lesson');
    }

    public function testLessonCanBeCreatedAsDraftAndSubmitted(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());

        $crawler = $client->request('GET', '/admin/lessons/new');
        $client->submit($crawler->filter('form[name="lesson_create"]')->form(), [
            'lesson_create[topic]' => $topic->getId()->toRfc4122(),
            'lesson_create[slug]' => 'neue-lektion',
            'lesson_create[title]' => 'Neue Lektion',
            'lesson_create[bodyMarkdown]' => "## Inhalt\n\nText.",
            'lesson_create[sortOrder]' => '5',
        ]);

        $this->entityManager()->clear();
        $lesson = $this->lessons()->findOneBy(['slug' => 'neue-lektion']);
        self::assertInstanceOf(Lesson::class, $lesson);
        $baseUrl = '/admin/lessons/'.$lesson->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';
        self::assertResponseRedirects($editUrl);

        self::assertSame(ContentStatus::Draft, $lesson->getStatus());
        self::assertSame(ContentSource::Human, $lesson->getSource());
        self::assertSame(5, $lesson->getSortOrder());
        self::assertNotNull($lesson->getCreatedBy());
        self::assertSame($staff->getEmail(), $lesson->getCreatedBy()->getEmail());

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson created as draft.');

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/submit"]')->form());

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson submitted for review.');

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($lesson->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
    }

    public function testDuplicateLessonSlugIsRejected(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $this->createLesson($topic, 'lektion', 'Bestehende Lektion');

        $crawler = $client->request('GET', '/admin/lessons/new');
        $client->submit($crawler->filter('form[name="lesson_create"]')->form(), [
            'lesson_create[topic]' => $topic->getId()->toRfc4122(),
            'lesson_create[slug]' => 'lektion',
            'lesson_create[title]' => 'Doppelt',
            'lesson_create[bodyMarkdown]' => 'Inhalt',
            'lesson_create[sortOrder]' => '0',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'already has a lesson');
        self::assertSame(1, $this->lessons()->count([]));
    }

    public function testLessonCanBePublishedAndRejectedWithReason(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $toPublish = $this->createLesson($topic, 'publish-me', 'Publish me', ContentStatus::Submitted);
        $toReject = $this->createLesson($topic, 'reject-me', 'Reject me', ContentStatus::Submitted);

        $publishBase = '/admin/lessons/'.$toPublish->getId()->toRfc4122();
        $publishUrl = $publishBase.'/edit';
        $crawler = $client->request('GET', $publishUrl);
        $client->submit($crawler->filter('form[action="'.$publishBase.'/publish"]')->form());

        self::assertResponseRedirects($publishUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson published.');

        $this->entityManager()->clear();
        $published = $this->lessons()->findOneById($toPublish->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $published);
        self::assertSame(ContentStatus::Published, $published->getStatus());
        self::assertNotNull($published->getReviewedBy());
        self::assertSame($staff->getEmail(), $published->getReviewedBy()->getEmail());
        self::assertNotNull($published->getReviewedAt());
        self::assertNull($published->getReviewNote());

        $rejectUrl = '/admin/lessons/'.$toReject->getId()->toRfc4122().'/edit';
        $crawler = $client->request('GET', $rejectUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => 'Bitte Beispiele ergänzen.',
        ]);

        self::assertResponseRedirects($rejectUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson rejected.');
        self::assertSelectorTextContains('body', 'Bitte Beispiele ergänzen.');

        $this->entityManager()->clear();
        $rejected = $this->lessons()->findOneById($toReject->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $rejected);
        self::assertSame(ContentStatus::Rejected, $rejected->getStatus());
        self::assertNotNull($rejected->getReviewedBy());
        self::assertNotNull($rejected->getReviewedAt());
        self::assertSame('Bitte Beispiele ergänzen.', $rejected->getReviewNote());
    }

    public function testRejectWithoutReasonShowsValidationError(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'reject-empty', 'Reject empty', ContentStatus::Submitted);
        $editUrl = '/admin/lessons/'.$lesson->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => '   ',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter a rejection reason.');

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($lesson->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewNote());
    }

    public function testLessonEditValidatesRequiredFields(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'edit-validation', 'Original', ContentStatus::Submitted);
        $editUrl = '/admin/lessons/'.$lesson->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="lesson_edit"]')->form(), [
            'lesson_edit[title]' => '',
            'lesson_edit[bodyMarkdown]' => 'Body',
            'lesson_edit[sortOrder]' => '0',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter a title.');

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($lesson->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame('Original', $reloaded->getTitle());
    }

    public function testEditingPublishedLessonRequiresNewReview(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'published-edit', 'Alt', ContentStatus::Published);
        $lesson->setReviewedBy($staff);
        $lesson->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $lesson->setReviewNote('Old note');
        $this->entityManager()->flush();
        $editUrl = '/admin/lessons/'.$lesson->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="lesson_edit"]')->form(), [
            'lesson_edit[title]' => 'Neu',
            'lesson_edit[bodyMarkdown]' => 'Neuer Inhalt',
            'lesson_edit[sortOrder]' => '7',
        ]);

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Lesson updated.');
        self::assertSelectorTextContains('body', 'must be reviewed again');

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($lesson->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertSame('Neu', $reloaded->getTitle());
        self::assertSame('Neuer Inhalt', $reloaded->getBodyMarkdown());
        self::assertSame(7, $reloaded->getSortOrder());
        self::assertNull($reloaded->getReviewedBy());
        self::assertNull($reloaded->getReviewedAt());
        self::assertNull($reloaded->getReviewNote());
    }

    public function testChangingOnlySortOrderKeepsPublishedLessonPublished(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'published-sort', 'Titel', ContentStatus::Published);
        $lesson->setReviewedBy($staff);
        $lesson->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $this->entityManager()->flush();
        $editUrl = '/admin/lessons/'.$lesson->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="lesson_edit"]')->form(), [
            'lesson_edit[title]' => 'Titel',
            'lesson_edit[bodyMarkdown]' => 'Content of the lesson.',
            'lesson_edit[sortOrder]' => '12',
        ]);

        self::assertResponseRedirects($editUrl);

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($lesson->getId()->toRfc4122());
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame(12, $reloaded->getSortOrder());
        self::assertNotNull($reloaded->getReviewedBy());
    }

    public function testWorkflowActionsRequireCsrfPostAndValidTransition(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $topic = $this->createTopic($this->createProfession());
        $lesson = $this->createLesson($topic, 'csrf-lesson', 'CSRF', ContentStatus::Submitted);
        $id = $lesson->getId()->toRfc4122();
        $baseUrl = '/admin/lessons/'.$id;
        $editUrl = $baseUrl.'/edit';

        $client->request('POST', '/admin/lessons/'.$id.'/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/lessons/'.$id.'/submit', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/lessons/'.$id.'/publish');
        self::assertResponseStatusCodeSame(405);

        $client->request('POST', $editUrl, [
            'reject_content' => ['reason' => 'Invalid CSRF', '_token' => 'invalid'],
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->entityManager()->clear();
        $stillSubmitted = $this->lessons()->findOneById($id);
        self::assertInstanceOf(Lesson::class, $stillSubmitted);
        self::assertSame(ContentStatus::Submitted, $stillSubmitted->getStatus());

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[action="'.$baseUrl.'/publish"] input[name="_token"]')->attr('value');
        self::assertIsString($token);

        $client->request('POST', '/admin/lessons/'.$id.'/publish', ['_token' => $token]);
        self::assertResponseRedirects($editUrl);

        // Re-publishing an already published lesson is rejected by the workflow service.
        $client->request('POST', '/admin/lessons/'.$id.'/publish', ['_token' => $token]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        $this->entityManager()->clear();
        $reloaded = $this->lessons()->findOneById($id);
        self::assertInstanceOf(Lesson::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
    }

    public function testUnknownLessonReturnsNotFound(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);

        $client->request('GET', '/admin/lessons/not-a-uuid/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/lessons/00000000-0000-4000-8000-000000000000/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', '/admin/lessons/not-a-uuid/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(404);
    }

    private function lessons(): LessonRepository
    {
        $repository = self::getContainer()->get(LessonRepository::class);
        self::assertInstanceOf(LessonRepository::class, $repository);

        return $repository;
    }
}
