<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\LearningGroupKind;
use App\Security\Voter\InviteVoter;
use App\Security\Voter\LearningGroupVoter;
use App\Security\Voter\ManagedAccountVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class GroupAccessVoterTest extends TestCase
{
    public function testGroupManagerCanViewAndManageOwnGroup(): void
    {
        $manager = new User('manager@example.com', 'Manager');
        $group = new LearningGroup('FIAE 2026A', LearningGroupKind::School, $manager);
        $voter = new LearningGroupVoter();
        $token = new UsernamePasswordToken($manager, 'main', $manager->getRoles());

        self::assertGreaterThan(0, $voter->vote($token, $group, [LearningGroupVoter::VIEW]));
        self::assertGreaterThan(0, $voter->vote($token, $group, [LearningGroupVoter::MANAGE]));
    }

    public function testOtherManagerCannotAccessGroup(): void
    {
        $manager = new User('manager@example.com', 'Manager');
        $other = new User('other@example.com', 'Other');
        $group = new LearningGroup('FIAE 2026A', LearningGroupKind::School, $manager);
        $voter = new LearningGroupVoter();
        $token = new UsernamePasswordToken($other, 'main', $other->getRoles());

        self::assertLessThan(0, $voter->vote($token, $group, [LearningGroupVoter::MANAGE]));
    }

    public function testAdminCanAccessAnyGroup(): void
    {
        $manager = new User('manager@example.com', 'Manager');
        $admin = new User('admin@example.com', 'Admin');
        $admin->addRole(User::ROLE_ADMIN);
        $group = new LearningGroup('FIAE 2026A', LearningGroupKind::School, $manager);
        $voter = new LearningGroupVoter();
        $token = new UsernamePasswordToken($admin, 'main', $admin->getRoles());

        self::assertGreaterThan(0, $voter->vote($token, $group, [LearningGroupVoter::MANAGE]));
    }

    public function testManagedAccountCanOnlyBeManagedByItsManagerOrAdmin(): void
    {
        $manager = new User('manager@example.com', 'Manager');
        $other = new User('other@example.com', 'Other');
        $admin = new User('admin@example.com', 'Admin');
        $admin->addRole(User::ROLE_ADMIN);
        $account = User::createManaged('max-mustermann', 'Max Mustermann', $manager);
        $voter = new ManagedAccountVoter();

        self::assertGreaterThan(0, $voter->vote(new UsernamePasswordToken($manager, 'main', $manager->getRoles()), $account, [ManagedAccountVoter::MANAGE]));
        self::assertLessThan(0, $voter->vote(new UsernamePasswordToken($other, 'main', $other->getRoles()), $account, [ManagedAccountVoter::MANAGE]));
        self::assertGreaterThan(0, $voter->vote(new UsernamePasswordToken($admin, 'main', $admin->getRoles()), $account, [ManagedAccountVoter::MANAGE]));
    }

    public function testInvitationCanOnlyBeManagedByInviterOrAdmin(): void
    {
        $manager = new User('manager@example.com', 'Manager');
        $other = new User('other@example.com', 'Other');
        $admin = new User('admin@example.com', 'Admin');
        $admin->addRole(User::ROLE_ADMIN);
        $invite = new Invite('schueler@example.com', $manager, str_repeat('a', 64), new \DateTimeImmutable('+7 days'));
        $voter = new InviteVoter();

        self::assertGreaterThan(0, $voter->vote(new UsernamePasswordToken($manager, 'main', $manager->getRoles()), $invite, [InviteVoter::MANAGE]));
        self::assertLessThan(0, $voter->vote(new UsernamePasswordToken($other, 'main', $other->getRoles()), $invite, [InviteVoter::MANAGE]));
        self::assertGreaterThan(0, $voter->vote(new UsernamePasswordToken($admin, 'main', $admin->getRoles()), $invite, [InviteVoter::MANAGE]));
    }
}
