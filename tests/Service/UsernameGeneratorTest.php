<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\OneTimePasswordGenerator;
use App\Service\UsernameGenerator;
use PHPUnit\Framework\TestCase;

final class UsernameGeneratorTest extends TestCase
{
    public function testSlugifyHandlesUmlautsAndSpecialCharacters(): void
    {
        $generator = new UsernameGenerator();

        self::assertSame('max-mustermann', $generator->slugify('Max Mustermann'));
        self::assertSame('juergen-mueller', $generator->slugify('Jürgen Müller'));
        self::assertSame('strasse', $generator->slugify('Straße'));
        self::assertSame('azubi', $generator->slugify('!!!'));
        self::assertSame('azubi', $generator->slugify('   '));
    }

    public function testGenerateAddsCollisionSuffix(): void
    {
        $generator = new UsernameGenerator();
        $taken = ['max-mustermann', 'max-mustermann-2'];

        $username = $generator->generate('Max Mustermann', static fn (string $candidate): bool => \in_array($candidate, $taken, true));

        self::assertSame('max-mustermann-3', $username);
    }

    public function testSlugifyLimitsLength(): void
    {
        $generator = new UsernameGenerator();
        $slug = $generator->slugify(str_repeat('a', 100));

        self::assertSame(40, \strlen($slug));
    }

    public function testOneTimePasswordIsStrongAndRandom(): void
    {
        $generator = new OneTimePasswordGenerator();
        $first = $generator->generate();
        $second = $generator->generate();

        self::assertSame(14, \strlen($first));
        self::assertMatchesRegularExpression('/[a-z]/', $first);
        self::assertMatchesRegularExpression('/[A-Z]/', $first);
        self::assertMatchesRegularExpression('/[0-9]/', $first);
        self::assertMatchesRegularExpression('/[^a-zA-Z0-9]/', $first);
        self::assertNotSame($first, $second);
    }
}
