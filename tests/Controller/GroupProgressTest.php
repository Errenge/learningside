<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\LearningGroup;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\LearningGroupKind;
use App\Enum\TopicArea;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class GroupProgressTest extends DatabaseWebTestCase
{
    public function testGroupShowDisplaysMemberProgressForManager(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $member = $this->createMember($group);

        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'einstieg', 'Einstieg', 'Inhalt', ContentStatus::Published, ContentSource::Human);
        $exercise = new Exercise($topic, 'ex-1', ExerciseType::McSingle, Difficulty::Easy, 'Q1', 'E1', ContentStatus::Published, ContentSource::Human, $lesson);
        $entityManager = $this->entityManager();
        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->persist($lesson);
        $entityManager->persist($exercise);
        $entityManager->flush();
        $entityManager->persist(new Attempt($member, $exercise, [], 100, new \DateTimeImmutable('2026-12-29 10:00:00')));
        $entityManager->flush();

        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();
        $client->request('GET', '/groups/'.$group->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'FIAE 2026A');
        self::assertSelectorTextContains('body', 'Learning progress');
        self::assertSelectorTextContains('body', 'This overview shows only the learning progress of group members');
        self::assertSelectorTextContains('body', 'Max Mustermann');
        self::assertSelectorTextContains('body', 'Attempts');
        self::assertSelectorTextContains('body', '29.12.2026 10:00');
    }

    private function createManager(string $email = 'manager@example.com'): User
    {
        $user = $this->createUser($email, 'Manager!Pass2026');
        $user->addRole(User::ROLE_GROUP_MANAGER);
        $this->entityManager()->flush();

        return $user;
    }

    private function createGroup(User $manager): LearningGroup
    {
        $group = new LearningGroup('FIAE 2026A', LearningGroupKind::School, $manager, '2026');
        $this->entityManager()->persist($group);
        $this->entityManager()->flush();

        return $group;
    }

    private function createMember(LearningGroup $group): User
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $member = new User('schueler@example.com', 'Max Mustermann');
        $member->setPasswordHash($hasher->hashPassword($member, 'SicheresPasswort1!'));
        $member->markEmailVerified();
        $member->setLearningGroup($group);
        $this->entityManager()->persist($member);
        $this->entityManager()->flush();

        return $member;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
