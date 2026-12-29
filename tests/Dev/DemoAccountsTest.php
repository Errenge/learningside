<?php

declare(strict_types=1);

namespace App\Tests\Dev;

use App\Dev\DemoAccounts;
use PHPUnit\Framework\TestCase;

final class DemoAccountsTest extends TestCase
{
    public function testDemoFunctionsAreOnlyAllowedInDevAndTest(): void
    {
        self::assertTrue(DemoAccounts::isAllowedEnvironment('dev'));
        self::assertTrue(DemoAccounts::isAllowedEnvironment('test'));
        self::assertFalse(DemoAccounts::isAllowedEnvironment('prod'));
        self::assertFalse(DemoAccounts::isAllowedEnvironment('staging'));
        self::assertFalse(DemoAccounts::isAllowedEnvironment(''));
    }

    public function testEmailsMatchAccounts(): void
    {
        self::assertSame(
            ['admin@learningside.local', 'azubi@learningside.local', 'lehrer@learningside.local'],
            DemoAccounts::emails(),
        );
        self::assertNotContains('ADMIN@learningside.local', DemoAccounts::emails());
        self::assertNotContains('Admin@learningside.local', DemoAccounts::emails());
    }

    public function testAdminAccountHasAdminRoleAndAllAccountsAreComplete(): void
    {
        foreach (DemoAccounts::ACCOUNTS as $account) {
            self::assertNotSame('', $account['email']);
            self::assertNotSame('', $account['name']);
            self::assertNotSame('', $account['password']);
        }

        self::assertSame('admin@learningside.local', DemoAccounts::ACCOUNTS[0]['email']);
        self::assertSame('ROLE_ADMIN', DemoAccounts::ACCOUNTS[0]['role']);
        self::assertSame('lehrer@learningside.local', DemoAccounts::ACCOUNTS[2]['email']);
        self::assertSame('ROLE_GROUP_MANAGER', DemoAccounts::ACCOUNTS[2]['role']);
    }
}
