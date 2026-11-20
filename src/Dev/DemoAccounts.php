<?php

declare(strict_types=1);

namespace App\Dev;

/**
 * Demo-Konten für lokale Entwicklung und Tests.
 *
 * Diese Zugangsdaten sind absichtlich fest und öffentlich dokumentiert -
 * deshalb dürfen sie niemals in Produktion existieren oder nutzbar sein.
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
            'role' => 'ROLE_ADMIN',
        ],
        [
            'email' => 'azubi@learningside.local',
            'name' => 'Azubi (Demo)',
            'password' => 'Azubi!Test2026',
            'role' => null,
        ],
    ];

    /**
     * Demo-Funktionen (Seeder, Schnell-Anmeldung) sind nur hier erlaubt.
     *
     * @param string $environment Wert von %kernel.environment%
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
