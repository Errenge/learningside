<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class DatabaseKernelTestCase extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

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

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    protected function createUser(string $email, string $password, bool $verified = true): User
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $passwordHasher = $this->service(UserPasswordHasherInterface::class);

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
