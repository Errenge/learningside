<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\UploadStatus;
use App\Repository\ExerciseRepository;
use App\Repository\UploadRepository;
use App\Tests\Support\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Field\FormField;
use Symfony\Component\DomCrawler\Form;

final class AdminUploadControllerTest extends AdminWebTestCase
{
    public function testAnonymousAndRegularUsersAreBlocked(): void
    {
        $client = self::createClient();

        $client->request('GET', '/admin/uploads');
        self::assertResponseRedirects('/login');

        $this->createUser('user@example.com', 'SicheresPasswort1!');
        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/admin/uploads');
        self::assertResponseStatusCodeSame(403);
    }

    public function testGroupManagerCanReviewUploadsButCannotOpenExerciseEditor(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client, User::ROLE_GROUP_MANAGER);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $uploader->setDisplayName('Azubi Eins');
        $this->entityManager()->flush();
        $upload = $this->createUpload($uploader);
        $profession = $this->createProfession();
        $topic = $this->createTopic($profession);
        $exercise = new Exercise(
            $topic,
            'gm-exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Secret moderator draft?',
            'Explanation.',
            ContentStatus::Draft,
            ContentSource::Human,
        );
        $exercise->addOption('A', true);
        $exercise->addOption('B', false);
        $exercise->setCreatedFromUpload($upload);
        $this->entityManager()->persist($exercise);
        $this->entityManager()->flush();

        $client->request('GET', '/admin/uploads');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'klausur.pdf');
        self::assertSelectorTextContains('body', 'Azubi Eins');
        self::assertSelectorTextNotContains('body', 'Review uploads');
        self::assertSelectorTextNotContains('body', 'Uploads prüfen');
        self::assertSelectorExists('nav[aria-label="Main navigation"] a[href="/admin/uploads"]');
        self::assertSelectorExists('a[href="/admin/uploads/'.$upload->getId()->toRfc4122().'"]');

        $client->request('GET', '/admin/uploads/'.$upload->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'klausur.pdf');
        self::assertSelectorExists('a[href="/uploads/'.$upload->getId()->toRfc4122().'/file"]');
        self::assertSelectorExists('a[href="/uploads/'.$upload->getId()->toRfc4122().'/preview"][target="_blank"]');
        self::assertSelectorNotExists('a[href^="/admin/exercises"]');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('gm-exercise', $content);
        self::assertStringNotContainsString('Secret moderator draft?', $content);

        $client->request('GET', '/admin/exercises');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/exercises/new?upload='.$upload->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(403);
    }

    public function testModeratorIndexListsUploadsAndFiltersByStatus(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $staff->setDisplayName('Staff Eins');
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $uploader->setDisplayName('Azubi Eins');
        $this->entityManager()->flush();
        $profession = $this->createProfession();
        $topic = $this->createTopic($profession);
        $newUpload = $this->createUpload($uploader, UploadStatus::New, $profession, $topic, $staff, 'Bitte Aufgabe zu SQL');
        $rejectedUpload = $this->createUpload($uploader, UploadStatus::Rejected, note: 'Ungeeignet', reviewNote: 'Enthält Namen.');

        $client->request('GET', '/admin/uploads');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Bitte Aufgabe zu SQL');
        self::assertSelectorTextContains('body', 'FIAE');
        self::assertSelectorTextContains('body', 'LF5');
        self::assertSelectorTextContains('body', 'Staff Eins');
        self::assertSelectorExists('a[href="/admin/uploads?status=new"]');
        self::assertSelectorExists('a[href="/uploads/'.$newUpload->getId()->toRfc4122().'/preview"][target="_blank"]');
        self::assertSelectorExists('a[href="/admin/uploads?status=rejected"]');

        $client->request('GET', '/admin/uploads?status=rejected');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ungeeignet');
        self::assertSelectorTextNotContains('body', 'Bitte Aufgabe zu SQL');
        self::assertStringContainsString($rejectedUpload->getId()->toRfc4122(), (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString($newUpload->getId()->toRfc4122(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/admin/uploads?status=not-a-status');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Bitte Aufgabe zu SQL');
        self::assertSelectorTextContains('body', 'Ungeeignet');
    }

    public function testStartReviewAndArchiveWithCsrfProtection(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader);
        $id = $upload->getId()->toRfc4122();
        $showUrl = '/admin/uploads/'.$id;

        $crawler = $client->request('GET', $showUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="'.$showUrl.'/start-review"]');
        $startForm = $crawler->filter('form[action="'.$showUrl.'/start-review"]')->form();
        $startToken = $this->formField($startForm, '_token')->getValue();
        self::assertIsString($startToken);

        $client->request('POST', $showUrl.'/start-review', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $showUrl.'/start-review');
        self::assertResponseStatusCodeSame(405);

        $client->submit($startForm);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Review started.');

        $this->entityManager()->clear();
        $reloaded = $this->reloadUpload($id);
        self::assertSame(UploadStatus::InReview, $reloaded->getStatus());
        self::assertNotNull($reloaded->getAssignedTo());
        self::assertTrue($reloaded->getAssignedTo()->getId()->equals($staff->getId()));

        // Starting review twice is rejected by the workflow.
        $client->request('POST', $showUrl.'/start-review', ['_token' => $startToken]);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');

        $crawler = $client->request('GET', $showUrl);
        self::assertSelectorNotExists('form[action="'.$showUrl.'/start-review"]');
        self::assertSelectorExists('form[action="'.$showUrl.'/archive"]');
        $archiveForm = $crawler->filter('form[action="'.$showUrl.'/archive"]')->form();

        $client->request('POST', $showUrl.'/archive', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->submit($archiveForm);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Upload archived.');

        $this->entityManager()->clear();
        self::assertSame(UploadStatus::Archived, $this->reloadUpload($id)->getStatus());
    }

    public function testRejectRequiresReasonAndUploaderSeesReason(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader);
        $id = $upload->getId()->toRfc4122();
        $showUrl = '/admin/uploads/'.$id;

        $crawler = $client->request('GET', $showUrl);
        $rejectForm = $crawler->filter('form[name="reject_content"]')->form();

        $client->submit($rejectForm, ['reject_content[reason]' => '   ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter a rejection reason.');

        $this->entityManager()->clear();
        self::assertSame(UploadStatus::New, $this->reloadUpload($id)->getStatus());

        $crawler = $client->request('GET', $showUrl);
        $rejectForm = $crawler->filter('form[name="reject_content"]')->form();
        $client->submit($rejectForm, ['reject_content[reason]' => 'Enthält personenbezogene Daten.']);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Upload rejected.');
        self::assertSelectorTextContains('body', 'Enthält personenbezogene Daten.');

        $this->entityManager()->clear();
        $rejected = $this->reloadUpload($id);
        self::assertSame(UploadStatus::Rejected, $rejected->getStatus());
        self::assertSame('Enthält personenbezogene Daten.', $rejected->getReviewNote());
        self::assertSelectorNotExists('form[action="'.$showUrl.'/archive"]');
        self::assertSelectorNotExists('a[href="/admin/exercises/new?upload='.$id.'"]');

        $client->request('GET', '/admin/exercises/new?upload='.$id);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercises cannot be created from rejected or archived uploads.');

        // The uploader sees the status and reason in their own upload list.
        $this->logout($client);
        $this->login($client, 'uploader@example.com', 'SicheresPasswort1!');
        $client->followRedirect();
        $client->request('GET', '/uploads');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Rejected');
        self::assertSelectorTextContains('body', 'Enthält personenbezogene Daten.');
    }

    public function testCategorizationCanBeSavedAndValidated(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $otherStaff = $this->createStaff(User::ROLE_MODERATOR, 'staff2@example.com');
        $otherStaff->setDisplayName('Staff Zwei');
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $this->entityManager()->flush();
        $professionA = $this->createProfession();
        $topicA = $this->createTopic($professionA);
        $professionB = new Profession('other-profession', 'Other');
        $this->entityManager()->persist($professionB);
        $this->entityManager()->flush();
        $upload = $this->createUpload($uploader);
        $id = $upload->getId()->toRfc4122();
        $showUrl = '/admin/uploads/'.$id;

        $crawler = $client->request('GET', $showUrl);
        $form = $crawler->filter('form[name="upload_categorize"]')->form();
        $client->submit($form, [
            'upload_categorize[profession]' => $professionA->getId()->toRfc4122(),
            'upload_categorize[topic]' => $topicA->getId()->toRfc4122(),
            'upload_categorize[assignedTo]' => $otherStaff->getId()->toRfc4122(),
        ]);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Categorisation saved.');

        $this->entityManager()->clear();
        $reloaded = $this->reloadUpload($id);
        self::assertNotNull($reloaded->getProfession());
        self::assertSame('fachinformatiker-ae', $reloaded->getProfession()->getSlug());
        self::assertNotNull($reloaded->getTopic());
        self::assertSame('lf-05', $reloaded->getTopic()->getSlug());
        self::assertNotNull($reloaded->getAssignedTo());
        self::assertSame('staff2@example.com', $reloaded->getAssignedTo()->getEmail());

        $crawler = $client->request('GET', $showUrl);
        $form = $crawler->filter('form[name="upload_categorize"]')->form();
        $client->submit($form, [
            'upload_categorize[profession]' => $professionB->getId()->toRfc4122(),
            'upload_categorize[topic]' => $topicA->getId()->toRfc4122(),
            'upload_categorize[assignedTo]' => $otherStaff->getId()->toRfc4122(),
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="upload_categorize"]', 'does not belong to the selected profession');

        $this->entityManager()->clear();
        $reloaded = $this->reloadUpload($id);
        self::assertNotNull($reloaded->getProfession());
        self::assertSame('fachinformatiker-ae', $reloaded->getProfession()->getSlug());

        $crawler = $client->request('GET', $showUrl);
        $form = $crawler->filter('form[name="upload_categorize"]')->form();
        $this->formField($form, 'upload_categorize[_token]')->setValue('invalid');
        $client->submit($form, [
            'upload_categorize[profession]' => $professionB->getId()->toRfc4122(),
            'upload_categorize[topic]' => $topicA->getId()->toRfc4122(),
            'upload_categorize[assignedTo]' => $staff->getId()->toRfc4122(),
        ]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testCreateExerciseFromUploadPrefillsLinksAndPublishingMarksConverted(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $profession = $this->createProfession();
        $topic = $this->createTopic($profession);
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $upload = $this->createUpload($uploader, UploadStatus::New, $profession, $topic, note: 'Aufgabe zu OOP');
        $uploadId = $upload->getId()->toRfc4122();

        $client->request('GET', '/admin/uploads/'.$uploadId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/uploads/'.$uploadId.'/preview"][target="_blank"]');
        self::assertSelectorTextContains('a[href="/uploads/'.$uploadId.'/preview"][target="_blank"]', 'Open in new tab');
        self::assertSelectorExists('a[href="/admin/exercises/new?upload='.$uploadId.'"]');

        $crawler = $client->request('GET', '/admin/exercises/new?upload='.$uploadId);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Creating exercise from upload');
        self::assertSelectorTextContains('body', 'klausur.pdf');
        $form = $crawler->filter('form[name="exercise_edit"]')->form();
        self::assertSame($topic->getId()->toRfc4122(), $this->formField($form, 'exercise_edit[topic]')->getValue());

        $client->submit($form, [
            'exercise_edit[lesson]' => $lesson->getId()->toRfc4122(),
            'exercise_edit[slug]' => 'upload-aufgabe',
            'exercise_edit[questionMarkdown]' => 'Was ist eine Klasse?',
            'exercise_edit[explanationMarkdown]' => 'Eine Klasse ist ein Bauplan.',
            'exercise_edit[options][0][text]' => 'Bauplan',
            'exercise_edit[options][0][isCorrect]' => '1',
            'exercise_edit[options][1][text]' => 'Instanz',
        ]);
        self::assertResponseRedirects('/admin/exercises');

        $exercise = $this->exercises()->findOneByTopicAndSlug($topic, 'upload-aufgabe');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertNotNull($exercise->getCreatedFromUpload());
        self::assertSame($uploadId, $exercise->getCreatedFromUpload()->getId()->toRfc4122());

        $this->entityManager()->clear();
        self::assertSame(UploadStatus::InReview, $this->reloadUpload($uploadId)->getStatus());

        $client->request('GET', '/admin/uploads/'.$uploadId);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'upload-aufgabe');
        self::assertSelectorTextContains('body', 'Draft');

        $exerciseUrl = '/admin/exercises/'.$exercise->getId()->toRfc4122();
        $client->request('GET', $exerciseUrl.'/edit');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Created from upload');
        self::assertSelectorExists('a[href="/admin/uploads/'.$uploadId.'"]');

        $crawler = $client->request('GET', $exerciseUrl.'/edit');
        $client->submit($crawler->filter('form[action="'.$exerciseUrl.'/submit"]')->form());
        self::assertResponseRedirects($exerciseUrl.'/edit');

        $crawler = $client->request('GET', $exerciseUrl.'/edit');
        $client->submit($crawler->filter('form[action="'.$exerciseUrl.'/publish"]')->form());
        self::assertResponseRedirects($exerciseUrl.'/edit');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Exercise published.');

        $this->entityManager()->clear();
        self::assertSame(UploadStatus::Converted, $this->reloadUpload($uploadId)->getStatus());
        $published = $this->exercises()->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $published);
        self::assertSame('published', $published->getStatus()->value);

        $client->request('GET', '/admin/uploads/'.$uploadId);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Used in exercise');

        $client->request('GET', $exerciseUrl.'/history');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'klausur.pdf');
    }

    public function testImageUploadDetailOpensPreviewInModal(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader, originalName: 'foto.png', mimeType: 'image/png');
        $id = $upload->getId()->toRfc4122();

        $client->request('GET', '/admin/uploads/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="preview-modal"] button[data-action="preview-modal#open"]');
        self::assertSelectorTextContains('[data-action="preview-modal#open"]', 'Preview');
        self::assertSelectorExists('a[href="/uploads/'.$id.'/view"][target="_blank"]');
        self::assertSelectorTextContains('a[href="/uploads/'.$id.'/view"][target="_blank"]', 'Open in new tab');
        self::assertSelectorExists('dialog[data-preview-modal-target="dialog"]:not([open])');
        self::assertSelectorExists('img[data-preview-modal-target="image"][data-src="/uploads/'.$id.'/preview"]');
        self::assertSelectorNotExists('img[src="/uploads/'.$id.'/preview"]');
        self::assertStringContainsString('alt="Preview of foto.png"', (string) $client->getResponse()->getContent());

        $client->request('GET', '/admin/uploads');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/uploads/'.$id.'/view"][target="_blank"]');
    }

    public function testInactiveAssignedPersonRemainsInFormChoices(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $inactiveStaff = $this->createUser('inactive@example.com', 'SicheresPasswort1!');
        $inactiveStaff->addRole(User::ROLE_MODERATOR);
        $inactiveStaff->deactivate();
        $this->entityManager()->flush();
        $upload = $this->createUpload($uploader, assignedTo: $inactiveStaff);
        $id = $upload->getId()->toRfc4122();
        $showUrl = '/admin/uploads/'.$id;

        $crawler = $client->request('GET', $showUrl);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="upload_categorize"]')->form();
        self::assertSame($inactiveStaff->getId()->toRfc4122(), $this->formField($form, 'upload_categorize[assignedTo]')->getValue());

        $client->submit($form);
        self::assertResponseRedirects($showUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Categorisation saved.');

        $this->entityManager()->clear();
        $reloaded = $this->reloadUpload($id);
        self::assertNotNull($reloaded->getAssignedTo());
        self::assertSame('inactive@example.com', $reloaded->getAssignedTo()->getEmail());
    }

    public function testExercisePublishIsBlockedWhenSourceUploadWasRejected(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader, UploadStatus::Rejected, reviewNote: 'Rejected source.');
        $profession = $this->createProfession();
        $topic = $this->createTopic($profession);
        $lesson = $this->createLesson($topic, 'lektion', 'Lesson');
        $exercise = new Exercise(
            $topic,
            'blocked-exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            ContentStatus::Submitted,
            ContentSource::Human,
            $lesson,
        );
        $exercise->addOption('A', true);
        $exercise->addOption('B', false);
        $exercise->setCreatedFromUpload($upload);
        $this->entityManager()->persist($exercise);
        $this->entityManager()->flush();
        $exerciseId = $exercise->getId()->toRfc4122();
        $editUrl = '/admin/exercises/'.$exerciseId.'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="/admin/exercises/'.$exerciseId.'/publish"]')->form());
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'cannot be published because its source upload is rejected or archived');

        $this->entityManager()->clear();
        $reloaded = $this->exercises()->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        $uploadId = $upload->getId()->toRfc4122();
        $reloadedUpload = $this->reloadUpload($uploadId);
        self::assertSame(UploadStatus::Rejected, $reloadedUpload->getStatus());
        self::assertSame('Rejected source.', $reloadedUpload->getReviewNote());
    }

    public function testRejectedOrArchivedUploadCannotCreateExerciseAndUnknownUploadIsNotFound(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');

        $rejected = $this->createUpload($uploader, UploadStatus::Rejected);
        $archived = $this->createUpload($uploader, UploadStatus::Archived);

        foreach ([$rejected, $archived] as $upload) {
            $id = $upload->getId()->toRfc4122();

            $client->request('GET', '/admin/exercises/new?upload='.$id);
            self::assertResponseRedirects('/admin/uploads/'.$id);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'Exercises cannot be created from rejected or archived uploads.');
        }

        $client->request('GET', '/admin/exercises/new?upload=not-a-uuid');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/admin/uploads/not-a-uuid');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/admin/uploads/00000000-0000-4000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    private function createUpload(
        User $uploader,
        UploadStatus $status = UploadStatus::New,
        ?Profession $profession = null,
        ?Topic $topic = null,
        ?User $assignedTo = null,
        ?string $note = 'Notiz',
        ?string $reviewNote = null,
        string $originalName = 'klausur.pdf',
        string $mimeType = 'application/pdf',
    ): Upload {
        $upload = new Upload(
            $uploader,
            $originalName,
            '00000000-0000-4000-8000-000000000000',
            $mimeType,
            2048,
            $note,
            new \DateTimeImmutable(),
        );

        if (null !== $profession) {
            $upload->setProfession($profession);
        }

        if (null !== $topic) {
            $upload->setTopic($topic);
        }

        if (null !== $assignedTo) {
            $upload->setAssignedTo($assignedTo);
        }

        if (UploadStatus::New !== $status) {
            $upload->setStatus($status);
        }

        if (null !== $reviewNote) {
            $upload->setReviewNote($reviewNote);
        }

        $this->entityManager()->persist($upload);
        $this->entityManager()->flush();

        return $upload;
    }

    private function reloadUpload(string $id): Upload
    {
        $uploads = self::getContainer()->get(UploadRepository::class);
        self::assertInstanceOf(UploadRepository::class, $uploads);
        $upload = $uploads->findOneById($id);
        self::assertInstanceOf(Upload::class, $upload);

        return $upload;
    }

    private function exercises(): ExerciseRepository
    {
        $repository = self::getContainer()->get(ExerciseRepository::class);
        self::assertInstanceOf(ExerciseRepository::class, $repository);

        return $repository;
    }

    private function formField(Form $form, string $name): FormField
    {
        $field = $form->get($name);
        self::assertInstanceOf(FormField::class, $field);

        return $field;
    }

    private function logout(KernelBrowser $client): void
    {
        $crawler = $client->getCrawler();

        if (0 === $crawler->filter('form[action="/logout"] input[name="_csrf_token"]')->count()) {
            $client->request('GET', '/');
            $crawler = $client->getCrawler();
        }

        $token = $crawler->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value');
        self::assertIsString($token);
        $client->request('POST', '/logout', ['_csrf_token' => $token]);
    }
}
