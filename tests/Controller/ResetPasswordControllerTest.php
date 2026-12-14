<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email;

final class ResetPasswordControllerTest extends DatabaseWebTestCase
{
    use MailerAssertionsTrait;

    public function testRequestForUnknownEmailSendsNoMail(): void
    {
        $client = self::createClient();
        $this->requestReset($client, 'unbekannt@example.com');

        self::assertResponseRedirects('/passwort-vergessen/email-pruefen');
        self::assertEmailCount(0);
    }

    public function testRequestForKnownEmailSendsResetMail(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'AltesPasswort1!');

        $this->requestReset($client, 'azubi@example.com');

        self::assertResponseRedirects('/passwort-vergessen/email-pruefen');
        self::assertEmailCount(1);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertStringContainsString('password', (string) $message->getSubject());
    }

    public function testResetLinkChangesPasswordAndIsSingleUse(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'AltesPasswort1!');

        $this->requestReset($client, 'azubi@example.com');
        $resetUrl = $this->extractResetUrl();

        $crawler = $client->request('GET', $resetUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Set new password');

        $client->submit($crawler->selectButton('Save password')->form([
            'reset_password_form[plainPassword][first]' => 'NeuesPasswort2!',
            'reset_password_form[plainPassword][second]' => 'NeuesPasswort2!',
        ]));

        self::assertResponseRedirects('/login');

        // Token ist einmalig.
        $client->request('GET', $resetUrl);
        self::assertResponseRedirects('/passwort-vergessen');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'invalid');

        // Set new password funktioniert.
        $this->login($client, 'azubi@example.com', 'NeuesPasswort2!');
        self::assertResponseRedirects('/');
    }

    public function testOldPasswordNoLongerWorksAfterReset(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'AltesPasswort1!');

        $this->requestReset($client, 'azubi@example.com');

        $crawler = $client->request('GET', $this->extractResetUrl());
        $client->submit($crawler->selectButton('Save password')->form([
            'reset_password_form[plainPassword][first]' => 'NeuesPasswort2!',
            'reset_password_form[plainPassword][second]' => 'NeuesPasswort2!',
        ]));

        $this->login($client, 'azubi@example.com', 'AltesPasswort1!');
        $client->followRedirect();

        self::assertSelectorTextContains('body', 'Invalid credentials');
    }

    public function testInvalidTokenRedirectsToRequestPage(): void
    {
        $client = self::createClient();
        $client->request('GET', '/passwort-zuruecksetzen/ungueltiger-token');

        self::assertResponseRedirects('/passwort-vergessen');
    }

    public function testWeakPasswordIsRejectedAndOldPasswordStillWorks(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'AltesPasswort1!');

        $this->requestReset($client, 'azubi@example.com');

        $crawler = $client->request('GET', $this->extractResetUrl());
        $client->submit($crawler->selectButton('Save password')->form([
            'reset_password_form[plainPassword][first]' => 'kurz',
            'reset_password_form[plainPassword][second]' => 'kurz',
        ]));

        self::assertResponseStatusCodeSame(422);

        $this->login($client, 'azubi@example.com', 'AltesPasswort1!');
        self::assertResponseRedirects('/');
    }

    public function testLoginPageLinksToPasswordReset(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/login');

        self::assertCount(1, $crawler->selectLink('Forgot password?'));
    }

    private function requestReset(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/passwort-vergessen');

        $client->submit($crawler->selectButton('Request link')->form([
            'reset_password_request_form[email]' => $email,
        ]));
    }

    private function extractResetUrl(): string
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        $body = (string) $message->getTextBody();

        if (1 !== preg_match('#https?://[^\s]+/passwort-zuruecksetzen/[^\s]+#', $body, $matches)) {
            self::fail('No reset URL found in the e-mail body.');
        }

        return $matches[0];
    }
}
