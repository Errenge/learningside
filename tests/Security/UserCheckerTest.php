<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\DisabledException;

final class UserCheckerTest extends TestCase
{
    public function testInactiveUserIsRejectedWithDisabledException(): void
    {
        $user = new User('user@example.com', 'User');
        $user->deactivate();

        $this->expectException(DisabledException::class);
        (new UserChecker())->checkPreAuth($user);
    }

    public function testActiveUserPasses(): void
    {
        $user = new User('user@example.com', 'User');

        (new UserChecker())->checkPreAuth($user);
        $this->addToAssertionCount(1);
    }
}
