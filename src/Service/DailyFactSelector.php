<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DailyFact;
use App\Entity\Profession;
use App\Repository\DailyFactRepository;

/**
 * Picks the "fact of the day": deterministic per date and profession (same fact
 * for everyone on the same day), cycling through all active published facts.
 */
final class DailyFactSelector
{
    public function __construct(private readonly DailyFactRepository $facts)
    {
    }

    public function forDate(\DateTimeImmutable $date, ?Profession $profession = null): ?DailyFact
    {
        $facts = $this->facts->findActivePublished($profession);

        if ([] === $facts) {
            return null;
        }

        $index = self::indexForDate(
            $date->format('Y-m-d'),
            \count($facts),
            $profession?->getSlug() ?? '',
        );

        return $facts[$index];
    }

    /**
     * Stable index in [0, count).
     */
    public static function indexForDate(string $isoDate, int $count, string $professionSlug = ''): int
    {
        if ($count <= 0) {
            throw new \InvalidArgumentException('Count must be positive.');
        }

        return (int) (hexdec(substr(hash('sha256', $isoDate.'|'.$professionSlug), 0, 8)) % $count);
    }
}
