<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Command\SeedDemoDataCommand;
use App\Controller\DevLoginController;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class DevLoginControllerTest extends DatabaseWebTestCase
{
    public function testLoginPageShowsQuickLoginButtons(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/dev/quick-login"]');
        self::assertSelectorTextContains('body', 'Quick login');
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

        $tokenStorage = $this->service(TokenStorageInterface::class);
        $token = $tokenStorage->getToken();
        self::assertNotNull($token);
        self::assertContains(User::ROLE_ADMIN, $token->getRoleNames());
    }

    public function testQuickLoginIsNotAvailableOutsideDevAndTest(): void
    {
        $controller = new DevLoginController(
            $this->service(Security::class),
            $this->service(UserRepository::class),
            $this->service(TranslatorInterface::class),
            'prod',
        );

        $this->expectException(NotFoundHttpException::class);

        $controller->login(Request::create('/dev/quick-login', 'POST'));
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

        $client->request('POST', '/dev/quick-login', [
            '_token' => 'wrong',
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
        self::assertSelectorTextContains('body', 'not available');
    }

    private function seedDemoAccounts(): void
    {
        $command = self::getContainer()->get(SeedDemoDataCommand::class);
        self::assertInstanceOf(SeedDemoDataCommand::class, $command);

        (new CommandTester($command))->execute([]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    private function performQuickLogin(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/login');

        $token = (string) $crawler->filter('form[action="/dev/quick-login"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/dev/quick-login', [
            '_token' => $token,
            'email' => $email,
        ]);
    }
}
