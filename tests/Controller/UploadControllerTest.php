<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Upload;
use App\Entity\User;
use App\Enum\UploadStatus;
use App\Repository\UploadRepository;
use App\Service\UploadStorage;
use App\Tests\Support\DatabaseWebTestCase;
use App\Tests\Support\UploadFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;

final class UploadControllerTest extends DatabaseWebTestCase
{
    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/uploads');
        self::assertResponseRedirects('/login');

        $client->request('GET', '/uploads/new');
        self::assertResponseRedirects('/login');

        $client->request('GET', '/uploads/00000000-0000-4000-8000-000000000000/preview');
        self::assertResponseRedirects('/login');
    }

    public function testUserCanUploadFileAndDownloadOwnFileWithMetadataStripped(): void
    {
        $client = self::createClient();
        $this->createUser('user@example.com', 'SicheresPasswort1!');
        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $sourcePath = UploadFixtures::tempFile('klausur.png', UploadFixtures::png('GPS-Geheim'));
        $crawler = $client->request('GET', '/uploads/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $sourcePath);
        $form['upload_file[note]'] = 'Bitte Aufgabe zu SQL';
        $this->tickField($form, 'upload_file[rightsConfirmed]');
        $client->submit($form);
        @unlink($sourcePath);

        self::assertResponseRedirects('/uploads');
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'File uploaded.');
        self::assertSelectorTextContains('body', 'klausur.png');
        self::assertSelectorTextContains('body', 'New');

        $entityManager = $this->entityManager();
        $uploads = self::getContainer()->get(UploadRepository::class);
        self::assertInstanceOf(UploadRepository::class, $uploads);
        $upload = $uploads->findOneBy([]);
        self::assertInstanceOf(Upload::class, $upload);
        self::assertSame('Bitte Aufgabe zu SQL', $upload->getNote());
        self::assertSame(UploadStatus::New, $upload->getStatus());
        self::assertSame('image/png', $upload->getMimeType());
        self::assertNotSame('', $upload->getRightsConfirmedAt()->format('Y-m-d H:i:s'));
        $storedPath = $this->uploadDir().'/'.$upload->getStoredPath();
        self::assertFileExists($storedPath);
        $storedContent = (string) file_get_contents($storedPath);
        self::assertStringNotContainsString('GPS-Geheim', $storedContent);

        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/file');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertStringContainsString('attachment', (string) $client->getResponse()->headers->get('Content-Disposition'));
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $client->getResponse());
        self::assertSame($storedContent, (string) file_get_contents($client->getResponse()->getFile()->getPathname()));

        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/preview');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertStringContainsString('inline', (string) $client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $client->getResponse());
        self::assertSame($storedContent, (string) file_get_contents($client->getResponse()->getFile()->getPathname()));

        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/view');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('img[src="/uploads/'.$upload->getId()->toRfc4122().'/preview"]');
        self::assertSelectorTextContains('h1', 'klausur.png');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));

        $client->request('GET', '/uploads');
        self::assertSelectorExists('a[href="/uploads/'.$upload->getId()->toRfc4122().'/view"][target="_blank"]');
        self::assertSelectorTextContains('a[href="/uploads/'.$upload->getId()->toRfc4122().'/view"][target="_blank"]', 'Open in new tab');

        // Another user must not access the file, preview or view page.
        $client->request('POST', '/logout', ['_csrf_token' => (string) $crawler->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value')]);
        $this->createUser('other@example.com', 'SicheresPasswort1!');
        $this->login($client, 'other@example.com', 'SicheresPasswort1!');
        $client->followRedirect();
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/file');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/preview');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/view');
        self::assertResponseStatusCodeSame(403);

        // Moderator/group manager may access download, preview and view page.
        $client->request('GET', '/');
        $logoutToken = (string) $client->getCrawler()->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/logout', ['_csrf_token' => $logoutToken]);
        $staff = $this->createUser('staff@example.com', 'SicheresPasswort1!');
        $staff->addRole(User::ROLE_GROUP_MANAGER);
        $entityManager->flush();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $client->followRedirect();
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/file');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/preview');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/uploads/'.$upload->getId()->toRfc4122().'/view');
        self::assertResponseIsSuccessful();
    }

    public function testPreviewSupportsPdfAndRejectsUnsupportedTypes(): void
    {
        $client = self::createClient();
        $user = $this->createUser('user@example.com', 'SicheresPasswort1!');

        $storage = self::getContainer()->get(UploadStorage::class);
        self::assertInstanceOf(UploadStorage::class, $storage);
        $entityManager = $this->entityManager();
        $pdfUpload = new Upload(
            $user,
            'klausur.pdf',
            $storage->store(UploadFixtures::pdf()),
            'application/pdf',
            100,
            null,
            new \DateTimeImmutable(),
        );
        $htmlUpload = new Upload(
            $user,
            'x.html',
            $storage->store('<script>alert(1)</script>'),
            'text/html',
            100,
            null,
            new \DateTimeImmutable(),
        );
        $entityManager->persist($pdfUpload);
        $entityManager->persist($htmlUpload);
        $entityManager->flush();

        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/uploads/'.$pdfUpload->getId()->toRfc4122().'/preview');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('inline', (string) $client->getResponse()->headers->get('Content-Disposition'));
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $client->getResponse());
        self::assertStringContainsString('%PDF-1.4', (string) file_get_contents($client->getResponse()->getFile()->getPathname()));

        $client->request('GET', '/uploads/'.$pdfUpload->getId()->toRfc4122().'/view');
        self::assertResponseRedirects('/uploads/'.$pdfUpload->getId()->toRfc4122().'/preview');

        $client->request('GET', '/uploads/'.$htmlUpload->getId()->toRfc4122().'/preview');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/uploads/'.$htmlUpload->getId()->toRfc4122().'/view');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/uploads/00000000-0000-4000-8000-000000000000/preview');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/uploads/00000000-0000-4000-8000-000000000000/view');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUploadValidationErrors(): void
    {
        $client = self::createClient();
        $this->createUser('user@example.com', 'SicheresPasswort1!');
        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $client->submit($form);
        self::assertSelectorTextContains('body', 'Please choose a file.');

        $pdfPath = UploadFixtures::tempFile('klausur.pdf', UploadFixtures::pdf());
        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $pdfPath);
        $this->tickField($form, 'upload_file[rightsConfirmed]');
        $client->submit($form);
        @unlink($pdfPath);
        self::assertResponseRedirects('/uploads');

        $wrongPath = UploadFixtures::tempFile('bild.jpg', UploadFixtures::png());
        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $wrongPath);
        $this->tickField($form, 'upload_file[rightsConfirmed]');
        $client->submit($form);
        @unlink($wrongPath);
        self::assertSelectorTextContains('body', 'Only JPG, PNG, WebP and PDF files are allowed.');

        $pngPath = UploadFixtures::tempFile('klausur.png', UploadFixtures::png());
        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $pngPath);
        $client->submit($form);
        @unlink($pngPath);
        self::assertSelectorTextContains('body', 'Please confirm that you have the rights to this material and that it contains no personal data of third parties.');

        self::assertSame(1, $this->uploads()->count([]));
    }

    public function testUploadQuotaIsEnforced(): void
    {
        $client = self::createClient();
        $user = $this->createUser('user@example.com', 'SicheresPasswort1!');
        $entityManager = $this->entityManager();

        for ($i = 0; $i < 20; ++$i) {
            $entityManager->persist(new Upload(
                $user,
                'datei-'.$i.'.png',
                'stored-'.uniqid(),
                'image/png',
                100,
                null,
                new \DateTimeImmutable(),
            ));
        }
        $entityManager->flush();

        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();
        $pngPath = UploadFixtures::tempFile('klausur.png', UploadFixtures::png());
        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $pngPath);
        $this->tickField($form, 'upload_file[rightsConfirmed]');
        $client->submit($form);
        @unlink($pngPath);

        self::assertSelectorTextContains('body', 'You have reached the upload quota (max. 20 active uploads).');
        self::assertSame(20, $this->uploads()->count([]));
    }

    public function testUploadIsRateLimited(): void
    {
        $client = self::createClient();
        $this->createUser('user@example.com', 'SicheresPasswort1!');
        $this->login($client, 'user@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            $pngPath = UploadFixtures::tempFile('klausur'.$attempt.'.png', UploadFixtures::png());
            $crawler = $client->request('GET', '/uploads/new');
            $form = $crawler->selectButton('Upload')->form();
            $this->uploadFile($form, $pngPath);
            $this->tickField($form, 'upload_file[rightsConfirmed]');
            $client->submit($form);
            @unlink($pngPath);
            self::assertResponseRedirects('/uploads');
        }

        $pngPath = UploadFixtures::tempFile('too-many.png', UploadFixtures::png());
        $crawler = $client->request('GET', '/uploads/new');
        $form = $crawler->selectButton('Upload')->form();
        $this->uploadFile($form, $pngPath);
        $this->tickField($form, 'upload_file[rightsConfirmed]');
        $client->submit($form);
        @unlink($pngPath);
        self::assertResponseStatusCodeSame(429);
    }

    private function uploads(): UploadRepository
    {
        $uploads = self::getContainer()->get(UploadRepository::class);
        self::assertInstanceOf(UploadRepository::class, $uploads);

        return $uploads;
    }

    private function uploadFile(Form $form, string $path): void
    {
        $field = $form['upload_file[file]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
    }

    private function tickField(Form $form, string $name): void
    {
        $field = $form[$name];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->tick();
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function uploadDir(): string
    {
        return self::getContainer()->getParameter('app.upload_dir');
    }
}
