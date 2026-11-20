<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;

final class RegistrationControllerTest extends DatabaseWebTestCase
{
    use MailerAssertionsTrait;

    public function testRegistrationPageIsAccessible(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrieren');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Konto erstellen');
    }

    public function testRegistrationCreatesUnverifiedUserAndSendsEmail(): void
    {
        $client = self::createClient();

        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        self::assertResponseRedirects('/registrieren/email-pruefen');
        self::assertEmailCount(1);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertStringContainsString('bestätige', (string) $message->getSubject());

        $recipient = $message->getTo()[0] ?? null;
        self::assertNotNull($recipient);
        self::assertSame('azubi@example.com', $recipient->getAddress());

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertFalse($user->isEmailVerified());
        self::assertNotSame('SicheresPasswort1!', $user->getPassword());
        self::assertSame([User::ROLE_USER], $user->getRoles());
    }

    public function testRegistrationRejectsDuplicateEmail(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'bereits registriert');
        self::assertEmailCount(0);
    }

    public function testRegistrationRejectsWeakPassword(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'zu kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertNull($this->findUser('azubi@example.com'));
    }

    public function testRegistrationIsRateLimited(): void
    {
        $client = self::createClient();

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->submitRegistration($client, \sprintf('test%d@example.com', $attempt), 'SicheresPasswort1!');
        }

        $this->submitRegistration($client, 'test6@example.com', 'SicheresPasswort1!');

        self::assertResponseStatusCodeSame(429);
        self::assertNull($this->findUser('test6@example.com'));
    }

    public function testVerificationLinkVerifiesUser(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', $this->extractUrlFromLastEmail('/email/bestaetigen'));

        self::assertResponseRedirects('/login');

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertTrue($user->isEmailVerified());
    }

    public function testTamperedVerificationLinkIsRejected(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        $verificationUrl = $this->extractUrlFromLastEmail('/email/bestaetigen');
        $lastCharacter = substr($verificationUrl, -1);
        $tamperedUrl = substr($verificationUrl, 0, -1).('a' === $lastCharacter ? 'b' : 'a');

        $client->request('GET', $tamperedUrl);

        self::assertResponseStatusCodeSame(403);

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertFalse($user->isEmailVerified());
    }

    public function testVerificationLinkForUnknownUserReturnsNotFound(): void
    {
        $client = self::createClient();

        $router = self::getContainer()->get(UrlGeneratorInterface::class);
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);

        $signer = self::getContainer()->get(UriSigner::class);
        self::assertInstanceOf(UriSigner::class, $signer);

        $url = $router->generate(
            'app_verify_email',
            ['id' => Uuid::v7()->toRfc4122()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $client->request('GET', $signer->sign($url));

        self::assertResponseStatusCodeSame(404);
    }

    public function testVerificationIsIdempotent(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        $verificationUrl = $this->extractUrlFromLastEmail('/email/bestaetigen');

        $client->request('GET', $verificationUrl);
        $client->request('GET', $verificationUrl);

        self::assertResponseRedirects('/login');
        self::assertTrue($this->findUser('azubi@example.com')?->isEmailVerified() ?? false);
    }

    public function testResendVerificationEmailRequiresLogin(): void
    {
        $client = self::createClient();
        $client->request('POST', '/email/erneut-senden');

        self::assertResponseRedirects('/login');
    }

    private function submitRegistration(KernelBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/registrieren');

        $client->submit($crawler->selectButton('Registrieren')->form([
            'registration_form[email]' => $email,
            'registration_form[displayName]' => 'Alex Azubi',
            'registration_form[plainPassword][first]' => $password,
            'registration_form[plainPassword][second]' => $password,
        ]));
    }

    private function findUser(string $email): ?User
    {
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);

        return $users->findOneByEmail($email);
    }

    private function extractUrlFromLastEmail(string $path): string
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        $body = (string) $message->getTextBody();

        if (1 !== preg_match('#https?://[^\s]+'.preg_quote($path, '#').'[^\s]*#', $body, $matches)) {
            self::fail('No verification URL found in the e-mail body.');
        }

        return $matches[0];
    }
}
