<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Exercise;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Security\Voter\ExerciseVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ExerciseVoterTest extends TestCase
{
    private ExerciseVoter $voter;
    private Topic $topic;

    protected function setUp(): void
    {
        $this->voter = new ExerciseVoter();

        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
    }

    public function testPublishedExerciseIsVisibleToAnonymous(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($exercise, $this->anonymousToken()));
    }

    public function testSubmittedExerciseIsHiddenFromAnonymous(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_DENIED, $this->vote($exercise, $this->anonymousToken()));
    }

    public function testSubmittedExerciseIsVisibleToItsAuthor(): void
    {
        $author = new User('autor@example.com', 'Autor');
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $exercise->setCreatedBy($author);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($exercise, $this->tokenFor($author)));
    }

    public function testSubmittedExerciseIsVisibleToAdminAndModerator(): void
    {
        $admin = new User('admin@example.com', 'Admin');
        $admin->addRole(User::ROLE_ADMIN);

        $moderator = new User('mod@example.com', 'Moderator');
        $moderator->addRole(User::ROLE_MODERATOR);

        $exercise = $this->createExercise(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($exercise, $this->tokenFor($admin)));
        self::assertSame(Voter::ACCESS_GRANTED, $this->vote($exercise, $this->tokenFor($moderator)));
    }

    public function testSubmittedExerciseIsHiddenFromOtherUsers(): void
    {
        $other = new User('other@example.com', 'Andere');
        $exercise = $this->createExercise(ContentStatus::Submitted);

        self::assertSame(Voter::ACCESS_DENIED, $this->vote($exercise, $this->tokenFor($other)));
    }

    public function testVoterAbstainsOnOtherAttributes(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);

        self::assertSame(Voter::ACCESS_ABSTAIN, $this->voter->vote($this->anonymousToken(), $exercise, ['EDIT']));
    }

    private function createExercise(ContentStatus $status): Exercise
    {
        return new Exercise(
            $this->topic,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            $status,
            ContentSource::Ai,
        );
    }

    private function vote(Exercise $exercise, NullToken|UsernamePasswordToken $token): int
    {
        return $this->voter->vote($token, $exercise, [ExerciseVoter::VIEW]);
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
