<?php

declare(strict_types=1);

namespace App\Dev;

use App\Entity\User;

/**
 * Demo accounts for local development and tests (dev/test only).
 *
 * The credentials are intentionally fixed and documented - they must never
 * exist or be usable in production.
 */
final class DemoAccounts
{
    /**
     * @var list<array{email: string, name: string, password: string, role: string|null}>
     */
    public const array ACCOUNTS = [
        [
            'email' => 'admin@learningside.local',
            'name' => 'Admin (Demo)',
            'password' => 'Admin!Test2026',
            'role' => User::ROLE_ADMIN,
        ],
        [
            'email' => 'azubi@learningside.local',
            'name' => 'Azubi (Demo)',
            'password' => 'Azubi!Test2026',
            'role' => null,
        ],
        [
            'email' => 'lehrer@learningside.local',
            'name' => 'Lehrer (Demo)',
            'password' => 'Lehrer!Test2026',
            'role' => User::ROLE_GROUP_MANAGER,
        ],
    ];

    /**
     * Demo features (seeder, quick login) are only allowed in dev/test.
     */
    public static function isAllowedEnvironment(string $environment): bool
    {
        return \in_array($environment, ['dev', 'test'], true);
    }

    /**
     * @return list<string>
     */
    public static function emails(): array
    {
        return array_map(static fn (array $account): string => $account['email'], self::ACCOUNTS);
    }
}
