<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Generates readable, unique usernames for managed accounts from a display name.
 */
final class UsernameGenerator
{
    /**
     * @param callable(string): bool $exists returns true if the username is already taken
     */
    public function generate(string $displayName, callable $exists): string
    {
        $base = $this->slugify($displayName);
        $candidate = $base;
        $suffix = 2;

        while ($exists($candidate)) {
            $candidate = \sprintf('%s-%d', $base, $suffix);
            ++$suffix;
        }

        return $candidate;
    }

    public function slugify(string $displayName): string
    {
        $value = mb_strtolower(trim($displayName));
        $value = strtr($value, [
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
            'á' => 'a',
            'à' => 'a',
            'â' => 'a',
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            'í' => 'i',
            'ì' => 'i',
            'î' => 'i',
            'ó' => 'o',
            'ò' => 'o',
            'ô' => 'o',
            'ú' => 'u',
            'ù' => 'u',
            'û' => 'u',
            'ñ' => 'n',
            'ç' => 'c',
        ]);
        $value = (string) preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');

        if ('' === $value) {
            $value = 'azubi';
        }

        if (\strlen($value) > 40) {
            $value = rtrim(substr($value, 0, 40), '-');
        }

        return '' === $value ? 'azubi' : $value;
    }
}
