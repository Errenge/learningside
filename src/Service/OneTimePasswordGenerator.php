<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Generates cryptographically random one-time passwords for managed accounts.
 */
final class OneTimePasswordGenerator
{
    private const string LOWERCASE = 'abcdefghijkmnopqrstuvwxyz';
    private const string UPPERCASE = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const string DIGITS = '23456789';
    private const string SPECIAL = '!?-_#@';

    public function generate(int $length = 14): string
    {
        if ($length < 10) {
            throw new \InvalidArgumentException('One-time passwords must be at least 10 characters long.');
        }

        $all = self::LOWERCASE.self::UPPERCASE.self::DIGITS.self::SPECIAL;

        do {
            $password = '';

            for ($i = 0; $i < $length; ++$i) {
                $password .= $all[random_int(0, \strlen($all) - 1)];
            }
        } while (!$this->isStrong($password));

        return $password;
    }

    private function isStrong(string $password): bool
    {
        return 1 === preg_match('/[a-z]/', $password)
            && 1 === preg_match('/[A-Z]/', $password)
            && 1 === preg_match('/[0-9]/', $password)
            && 1 === preg_match('/[^a-zA-Z0-9]/', $password);
    }
}
