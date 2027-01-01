<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Service\GroupProgressService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class GroupProgressServiceTest extends DatabaseKernelTestCase
{
    public function testAggregatesProgressForPublishedPoolOnly(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $hasher = $this->service(UserPasswordHasherInterface::class);

        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'einstieg', 'Einstieg', 'Inhalt', ContentStatus::Published, ContentSource::Human);
        $publishedOne = new Exercise($topic, 'ex-1', ExerciseType::McSingle, Difficulty::Easy, 'Q1', 'E1', ContentStatus::Published, ContentSource::Human, $lesson);
        $publishedTwo = new Exercise($topic, 'ex-2', ExerciseType::McSingle, Difficulty::Easy, 'Q2', 'E2', ContentStatus::Published, ContentSource::Human, $lesson);
        $draft = new Exercise($topic, 'ex-3', ExerciseType::McSingle, Difficulty::Easy, 'Q3', 'E3', ContentStatus::Draft, ContentSource::Human, $lesson);

        $member = new User('member@example.com', 'Member');
        $member->setPasswordHash($hasher->hashPassword($member, 'SicheresPasswort1!'));
        $other = new User('other@example.com', 'Other');
        $other->setPasswordHash($hasher->hashPassword($other, 'SicheresPasswort1!'));
        $other->recordLogin(new \DateTimeImmutable('2026-12-28 09:00:00'));
        $inactive = new User('inactive@example.com', 'Inactive');
        $inactive->setPasswordHash($hasher->hashPassword($inactive, 'SicheresPasswort1!'));

        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->persist($lesson);
        $entityManager->persist($publishedOne);
        $entityManager->persist($publishedTwo);
        $entityManager->persist($draft);
        $entityManager->persist($member);
        $entityManager->persist($other);
        $entityManager->persist($inactive);
        $entityManager->flush();

        $entityManager->persist(new Attempt($member, $publishedOne, [], 100, new \DateTimeImmutable('2026-12-29 10:00:00')));
        $entityManager->persist(new Attempt($member, $publishedTwo, [], 0, new \DateTimeImmutable('2026-12-29 11:00:00')));
        $entityManager->persist(new Attempt($member, $draft, [], 100, new \DateTimeImmutable('2026-12-29 12:00:00')));
        $entityManager->flush();

        $progress = $this->service(GroupProgressService::class)->forMembers([$member, $other, $inactive]);

        self::assertCount(3, $progress);
        self::assertSame(2, $progress[0]->attempts);
        self::assertSame(2, $progress[0]->attempted);
        self::assertSame(1, $progress[0]->passed);
        self::assertSame(1, $progress[0]->open);
        self::assertNotNull($progress[0]->lastActivityAt);
        self::assertSame('2026-12-29 11:00:00', $progress[0]->lastActivityAt->format('Y-m-d H:i:s'));

        self::assertSame(0, $progress[1]->attempts);
        self::assertSame(0, $progress[1]->attempted);
        self::assertSame(0, $progress[1]->passed);
        self::assertSame(2, $progress[1]->open);
        self::assertNotNull($progress[1]->lastActivityAt);
        self::assertSame('2026-12-28 09:00:00', $progress[1]->lastActivityAt->format('Y-m-d H:i:s'));

        self::assertSame(0, $progress[2]->attempts);
        self::assertSame(2, $progress[2]->open);
        self::assertNull($progress[2]->lastActivityAt);
    }

    public function testIgnoresAttemptsOfMismatchedExerciseType(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $hasher = $this->service(UserPasswordHasherInterface::class);
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'einstieg', 'Einstieg', 'Inhalt', ContentStatus::Published, ContentSource::Human);
        $flashcard = new Exercise($topic, 'flashcard', ExerciseType::Flashcard, Difficulty::Easy, 'Front?', 'Back.', ContentStatus::Published, ContentSource::Human, $lesson);
        $member = new User('member@example.com', 'Member');
        $member->setPasswordHash($hasher->hashPassword($member, 'SicheresPasswort1!'));
        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->persist($lesson);
        $entityManager->persist($flashcard);
        $entityManager->persist($member);
        $entityManager->flush();
        $entityManager->persist(new Attempt($member, $flashcard, ['selectedOptionIds' => []], 100));
        $entityManager->flush();

        $progress = $this->service(GroupProgressService::class)->forMembers([$member]);

        self::assertCount(1, $progress);
        self::assertSame(0, $progress[0]->attempts);
        self::assertSame(0, $progress[0]->attempted);
        self::assertSame(0, $progress[0]->passed);
        self::assertSame(1, $progress[0]->open);
    }

    public function testReturnsEmptyListForNoMembers(): void
    {
        self::assertSame([], $this->service(GroupProgressService::class)->forMembers([]));
    }
}
