<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class DatabaseWebTestCase extends WebTestCase
{
    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $server
     */
    protected static function createClient(array $options = [], array $server = []): KernelBrowser
    {
        $client = parent::createClient($options, $server);

        // One kernel per test: mailer assertions read from the message logger.
        $client->disableReboot();

        self::resetDatabase();
        self::resetRateLimiters();

        return $client;
    }

    protected static function resetDatabase(): void
    {
        $registry = self::getContainer()->get(ManagerRegistry::class);
        self::assertInstanceOf(ManagerRegistry::class, $registry);

        $connection = $registry->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM attempt');
        $connection->executeStatement('DELETE FROM exercise_option');
        $connection->executeStatement('DELETE FROM exercise_revision');
        $connection->executeStatement('DELETE FROM exercise');
        $connection->executeStatement('DELETE FROM daily_fact');
        $connection->executeStatement('DELETE FROM lesson');
        $connection->executeStatement('DELETE FROM topic');
        $connection->executeStatement('DELETE FROM profession');
        $connection->executeStatement('DELETE FROM reset_password_request');
        $connection->executeStatement('DELETE FROM upload');
        $connection->executeStatement('DELETE FROM invite');
        $connection->executeStatement('DELETE FROM learning_group');
        $connection->executeStatement('DELETE FROM app_user');

        $uploadDir = self::getContainer()->getParameter('app.upload_dir');

        if (is_dir($uploadDir)) {
            foreach (new \FilesystemIterator($uploadDir) as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    @unlink($file->getPathname());
                }
            }
        }
    }

    protected static function resetRateLimiters(): void
    {
        $cache = self::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    protected function login(KernelBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/login');

        $client->submit($crawler->selectButton('Log in')->form([
            '_username' => $email,
            '_password' => $password,
        ]));
    }

    protected function createUser(string $email, string $password, bool $verified = true): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $passwordHasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $passwordHasher);

        $user = new User($email, 'Testnutzer');
        $user->setPasswordHash($passwordHasher->hashPassword($user, $password));

        if ($verified) {
            $user->markEmailVerified();
        }

        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }
}
