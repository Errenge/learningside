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
        $client->request('GET', '/register');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Create account');
        self::assertSelectorExists('input#registration_form_plainPassword_first.w-full');
        self::assertSelectorExists('input#registration_form_plainPassword_second.w-full');
    }

    public function testRegistrationRejectsMismatchedPasswords(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/register');

        $client->submit($crawler->selectButton('Register')->form([
            'registration_form[email]' => 'mismatch@example.com',
            'registration_form[displayName]' => 'Alex Azubi',
            'registration_form[plainPassword][first]' => 'SicheresPasswort1!',
            'registration_form[plainPassword][second]' => 'AnderesPasswort2!',
            'registration_form[acceptLegal]' => '1',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'The passwords do not match.');
        self::assertNull($this->findUser('mismatch@example.com'));
    }

    public function testRegistrationCreatesUnverifiedUserAndSendsEmail(): void
    {
        $client = self::createClient();

        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        self::assertResponseRedirects('/register/check-email');
        self::assertEmailCount(1);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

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
        self::assertSelectorTextContains('body', 'already registered');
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

        $client->request('GET', $this->extractUrlFromLastEmail());

        self::assertResponseRedirects('/');

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertTrue($user->isEmailVerified());
    }

    public function testTamperedVerificationLinkIsRejected(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        $verificationUrl = $this->extractUrlFromLastEmail();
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

        $url = $router->generate('app_verify_email', ['id' => Uuid::v7()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        $client->request('GET', $signer->sign($url));

        self::assertResponseStatusCodeSame(404);
    }

    public function testVerificationIsIdempotent(): void
    {
        $client = self::createClient();
        $this->submitRegistration($client, 'azubi@example.com', 'SicheresPasswort1!');

        $verificationUrl = $this->extractUrlFromLastEmail();

        $client->request('GET', $verificationUrl);
        $client->request('GET', $verificationUrl);

        self::assertResponseRedirects('/');
        self::assertTrue($this->findUser('azubi@example.com')?->isEmailVerified() ?? false);
    }

    public function testUnverifiedLoggedInUserCanResendVerificationEmail(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!', false);

        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();
        self::assertEmailCount(0);

        $this->resendVerification($client);

        self::assertResponseRedirects('/');
        self::assertEmailCount(1);

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'new confirmation e-mail');
    }

    public function testResendVerificationEmailIsRateLimited(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!', false);
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        for ($i = 0; $i < 3; ++$i) {
            $this->resendVerification($client);
            self::assertResponseRedirects('/');
            self::assertEmailCount(1);
        }

        $this->resendVerification($client);

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
    }

    public function testVerifiedUserDoesNotGetResendButtonAndNoMail(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!', false);
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('form[action="/email/resend"] input[name="_token"]')->attr('value');

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        $user->markEmailVerified();
        $entityManager = self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        self::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $entityManager);
        $entityManager->flush();

        $client->request('POST', '/email/resend', ['_token' => $token]);

        self::assertResponseRedirects('/');
        self::assertEmailCount(0);
    }

    public function testResendVerificationEmailRequiresLogin(): void
    {
        $client = self::createClient();
        $client->request('POST', '/email/resend');

        self::assertResponseRedirects('/login');
    }

    public function testResendVerificationEmailRejectsInvalidCsrfToken(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!', false);
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('POST', '/email/resend', ['_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
    }

    private function resendVerification(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/');
        $client->submit($crawler->filter('form[action="/email/resend"]')->form());
    }

    public function testRegistrationRequiresAcceptingTermsAndPrivacy(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/register');

        $client->submit($crawler->selectButton('Register')->form([
            'registration_form[email]' => 'legal@example.com',
            'registration_form[displayName]' => 'Alex Azubi',
            'registration_form[plainPassword][first]' => 'SicheresPasswort1!',
            'registration_form[plainPassword][second]' => 'SicheresPasswort1!',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please accept the Terms of Use and acknowledge the Privacy Policy.');
        self::assertNull($this->findUser('legal@example.com'));
    }

    private function submitRegistration(KernelBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/register');

        $client->submit($crawler->selectButton('Register')->form([
            'registration_form[email]' => $email,
            'registration_form[displayName]' => 'Alex Azubi',
            'registration_form[plainPassword][first]' => $password,
            'registration_form[plainPassword][second]' => $password,
            'registration_form[acceptLegal]' => '1',
        ]));
    }

    private function findUser(string $email): ?User
    {
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);

        return $users->findOneByEmail($email);
    }

    private function extractUrlFromLastEmail(): string
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        $body = (string) $message->getTextBody();

        if (1 !== preg_match('#https?://[^\s]+/email/verify[^\s]*#', $body, $matches)) {
            self::fail('No verification URL found in the e-mail body.');
        }

        return $matches[0];
    }
}
