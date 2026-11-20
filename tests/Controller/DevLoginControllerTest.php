<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Command\SeedDemoDataCommand;
use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;

final class DevLoginControllerTest extends DatabaseWebTestCase
{
    public function testLoginPageShowsQuickLoginButtons(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/dev/schnell-anmelden"]');
        self::assertSelectorTextContains('body', 'Schnell-Anmeldung');
        self::assertSelectorTextContains('body', 'Admin (Demo)');
    }

    public function testQuickLoginLogsInDemoAdmin(): void
    {
        $client = self::createClient();
        $this->seedDemoAccounts();

        $this->performQuickLogin($client, 'admin@learningside.local');

        self::assertResponseRedirects('/');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Admin (Demo)');
    }

    public function testQuickLoginLogsInDemoApprentice(): void
    {
        $client = self::createClient();
        $this->seedDemoAccounts();

        $this->performQuickLogin($client, 'azubi@learningside.local');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Azubi (Demo)');
    }

    public function testQuickLoginRejectsNonDemoEmail(): void
    {
        $client = self::createClient();
        $this->performQuickLogin($client, 'someone@example.com');

        self::assertResponseStatusCodeSame(404);
    }

    public function testQuickLoginRejectsInvalidCsrfToken(): void
    {
        $client = self::createClient();
        $this->seedDemoAccounts();

        $client->request('POST', '/dev/schnell-anmelden', [
            '_token' => 'falsch',
            'email' => 'admin@learningside.local',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testQuickLoginShowsHintWhenDemoAccountsAreMissing(): void
    {
        $client = self::createClient();

        $this->performQuickLogin($client, 'admin@learningside.local');

        self::assertResponseRedirects('/login');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'app:demo:seed');
    }

    private function seedDemoAccounts(): void
    {
        $command = self::getContainer()->get(SeedDemoDataCommand::class);
        self::assertInstanceOf(SeedDemoDataCommand::class, $command);

        (new CommandTester($command))->execute([]);
    }

    private function performQuickLogin(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/login');

        $token = (string) $crawler->filter('form[action="/dev/schnell-anmelden"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/dev/schnell-anmelden', [
            '_token' => $token,
            'email' => $email,
        ]);
    }
}
