<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\DailyFact;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

abstract class AdminWebTestCase extends DatabaseWebTestCase
{
    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected function createStaff(string $role = User::ROLE_MODERATOR, string $email = 'staff@example.com'): User
    {
        $user = $this->createUser($email, 'SicheresPasswort1!');
        $user->addRole($role);
        $this->entityManager()->flush();

        return $user;
    }

    protected function actingAsStaff(KernelBrowser $client, string $role = User::ROLE_MODERATOR): User
    {
        $user = $this->createStaff($role);
        $email = $user->getEmail() ?? throw new \LogicException('Staff accounts must have an e-mail address.');
        $this->login($client, $email, 'SicheresPasswort1!');
        $client->followRedirect();

        $this->entityManager()->clear();
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $managed = $users->findOneByEmail($email);
        self::assertInstanceOf(User::class, $managed);

        return $managed;
    }

    protected function createProfession(string $slug = 'fachinformatiker-ae', string $name = 'FIAE'): Profession
    {
        $entityManager = $this->entityManager();
        $profession = new Profession($slug, $name);
        $entityManager->persist($profession);
        $entityManager->flush();

        return $profession;
    }

    protected function createTopic(Profession $profession, string $slug = 'lf-05', string $title = 'LF5'): Topic
    {
        $entityManager = $this->entityManager();
        $topic = new Topic($profession, TopicArea::School, $slug, $title);
        $topic->setLfNumber(5);
        $topic->setSortOrder(50);
        $entityManager->persist($topic);
        $entityManager->flush();

        return $topic;
    }

    protected function createLesson(
        Topic $topic,
        string $slug = 'lektion',
        string $title = 'Lektion',
        ContentStatus $status = ContentStatus::Submitted,
        ContentSource $source = ContentSource::Ai,
        string $body = 'Content of the lesson.',
    ): Lesson {
        $entityManager = $this->entityManager();
        $lesson = new Lesson($topic, $slug, $title, $body, $status, $source);
        $entityManager->persist($lesson);
        $entityManager->flush();

        return $lesson;
    }

    protected function createFact(
        string $key = 'php-1995',
        ContentStatus $status = ContentStatus::Submitted,
        ContentSource $origin = ContentSource::Ai,
    ): DailyFact {
        $entityManager = $this->entityManager();
        $fact = new DailyFact($key, 'Text '.$key, 'Source', $origin, $status);
        $entityManager->persist($fact);
        $entityManager->flush();

        return $fact;
    }
}
