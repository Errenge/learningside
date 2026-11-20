<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testEmailIsStoredLowercase(): void
    {
        $user = new User('  Azubi@Example.COM ', 'Alex');

        self::assertSame('azubi@example.com', $user->getEmail());
        self::assertSame('azubi@example.com', $user->getUserIdentifier());
    }

    public function testNewUserHasUserRoleOnly(): void
    {
        $user = new User('azubi@example.com', 'Alex');

        self::assertSame([User::ROLE_USER], $user->getRoles());
    }

    public function testRolesCanBeAddedAndRemoved(): void
    {
        $user = new User('azubi@example.com', 'Alex');

        $user->addRole(User::ROLE_ADMIN);
        $user->addRole(User::ROLE_ADMIN);

        self::assertSame([User::ROLE_ADMIN, User::ROLE_USER], $user->getRoles());

        $user->removeRole(User::ROLE_ADMIN);

        self::assertSame([User::ROLE_USER], $user->getRoles());
    }

    public function testEmailVerificationIsIdempotent(): void
    {
        $user = new User('azubi@example.com', 'Alex');
        self::assertFalse($user->isEmailVerified());

        $first = new \DateTimeImmutable('2026-01-01 10:00:00');
        $user->markEmailVerified($first);

        self::assertTrue($user->isEmailVerified());
        self::assertSame($first, $user->getEmailVerifiedAt());

        $user->markEmailVerified(new \DateTimeImmutable('2026-02-01 10:00:00'));

        self::assertSame($first, $user->getEmailVerifiedAt());
    }

    public function testRecordLoginStoresTimestamp(): void
    {
        $user = new User('azubi@example.com', 'Alex');
        self::assertNull($user->getLastLoginAt());

        $login = new \DateTimeImmutable('2026-03-01 08:30:00');
        $user->recordLogin($login);

        self::assertSame($login, $user->getLastLoginAt());
    }

    public function testPasswordHashIsExposedAsPassword(): void
    {
        $user = new User('azubi@example.com', 'Alex');
        $user->setPasswordHash('$2y$04$hashed');

        self::assertSame('$2y$04$hashed', $user->getPassword());
    }

    public function testEraseCredentialsDoesNotBreakUser(): void
    {
        $user = new User('azubi@example.com', 'Alex');
        $user->eraseCredentials();

        self::assertSame('azubi@example.com', $user->getUserIdentifier());
    }
}
