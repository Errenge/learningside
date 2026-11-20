<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use App\Security\Voter\LessonVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class LessonVoterTest extends TestCase
{
    private LessonVoter $voter;
    private Topic $topic;

    protected function setUp(): void
    {
        $this->voter = new LessonVoter();

        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
    }

    public function testPublishedLessonIsVisibleToAnonymous(): void
    {
        $lesson = $this->createLesson(ContentStatus::Published);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($lesson, $this->anonymousToken()));
    }

    public function testSubmittedLessonIsHiddenFromAnonymous(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_DENIED, $this->vote($lesson, $this->anonymousToken()));
    }

    public function testSubmittedLessonIsVisibleToItsAuthor(): void
    {
        $author = new User('autor@example.com', 'Autor');
        $lesson = $this->createLesson(ContentStatus::Submitted);
        $lesson->setCreatedBy($author);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($lesson, $this->tokenFor($author)));
    }

    public function testSubmittedLessonIsVisibleToAdmin(): void
    {
        $admin = new User('admin@example.com', 'Admin');
        $admin->addRole(User::ROLE_ADMIN);
        $lesson = $this->createLesson(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($lesson, $this->tokenFor($admin)));
    }

    public function testSubmittedLessonIsVisibleToModerator(): void
    {
        $moderator = new User('mod@example.com', 'Moderator');
        $moderator->addRole(User::ROLE_MODERATOR);
        $lesson = $this->createLesson(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($lesson, $this->tokenFor($moderator)));
    }

    public function testSubmittedLessonIsHiddenFromOtherUsers(): void
    {
        $other = new User('other@example.com', 'Andere');
        $lesson = $this->createLesson(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_DENIED, $this->vote($lesson, $this->tokenFor($other)));
    }

    public function testVoterAbstainsOnOtherAttributes(): void
    {
        $lesson = $this->createLesson(ContentStatus::Published);

        self::assertSame(Voter::ACCESS_ABSTAIN, $this->voter->vote($this->anonymousToken(), $lesson, ['EDIT']));
    }

    private function createLesson(ContentStatus $status): Lesson
    {
        return new Lesson($this->topic, 'lektion', 'Lektion', 'Text', $status, ContentSource::Ai);
    }

    private function vote(Lesson $lesson, NullToken|UsernamePasswordToken $token): int
    {
        return $this->voter->vote($token, $lesson, [LessonVoter::VIEW]);
    }

    private function anonymousToken(): NullToken
    {
        return new NullToken();
    }

    private function tokenFor(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
