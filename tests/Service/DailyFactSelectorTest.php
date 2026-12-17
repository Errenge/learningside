<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\DailyFact;
use App\Entity\Profession;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Service\DailyFactSelector;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DailyFactSelectorTest extends DatabaseKernelTestCase
{
    public function testIndexForDateIsStableAndInRange(): void
    {
        self::assertSame(
            DailyFactSelector::indexForDate('2026-12-16', 5),
            DailyFactSelector::indexForDate('2026-12-16', 5),
        );
        self::assertSame(
            DailyFactSelector::indexForDate('2026-12-16', 5, 'fachinformatiker-ae'),
            DailyFactSelector::indexForDate('2026-12-16', 5, 'fachinformatiker-ae'),
        );

        foreach (['2026-01-01', '2026-06-15', '2026-12-16', '2027-03-09'] as $date) {
            $index = DailyFactSelector::indexForDate($date, 7, 'fachinformatiker-ae');
            self::assertGreaterThanOrEqual(0, $index);
            self::assertLessThan(7, $index);
        }
    }

    public function testIndexForDateRejectsNonPositiveCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DailyFactSelector::indexForDate('2026-12-16', 0);
    }

    public function testReturnsNullWhenNoFactsExist(): void
    {
        $selector = $this->service(DailyFactSelector::class);

        self::assertNull($selector->forDate(new \DateTimeImmutable('2026-12-16')));
    }

    public function testSameDateReturnsSameFactAndOnlyPublishedActiveFactsAreUsed(): void
    {
        $this->createFact('alpha', ContentStatus::Published);
        $this->createFact('beta', ContentStatus::Published);
        $this->createFact('gamma', ContentStatus::Published);
        $this->createFact('submitted', ContentStatus::Submitted);
        $this->createFact('inactive', ContentStatus::Published, false);

        $selector = $this->service(DailyFactSelector::class);
        $date = new \DateTimeImmutable('2026-12-16');

        $first = $selector->forDate($date);
        $second = $selector->forDate($date);

        $expectedKeys = ['alpha', 'beta', 'gamma'];
        $expectedKey = $expectedKeys[DailyFactSelector::indexForDate('2026-12-16', 3)];

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame($expectedKey, $first->getKey());
        self::assertSame($expectedKey, $second->getKey());
    }

    public function testSinglePublishedFactIsAlwaysTheFactOfTheDay(): void
    {
        $this->createFact('only-one', ContentStatus::Published);

        $selector = $this->service(DailyFactSelector::class);

        foreach (['2026-01-01', '2026-04-12', '2026-12-16'] as $day) {
            $fact = $selector->forDate(new \DateTimeImmutable($day));
            self::assertNotNull($fact);
            self::assertSame('only-one', $fact->getKey());
        }
    }

    public function testProfessionFilterIncludesOwnAndGlobalFactsOnly(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $professionA = new Profession('fachinformatiker-ae', 'FIAE');
        $professionB = new Profession('other-profession', 'Other');
        $entityManager->persist($professionA);
        $entityManager->persist($professionB);
        $entityManager->flush();

        $this->createFact('aaa-own-a', ContentStatus::Published, true, $professionA);
        $this->createFact('ggg-global', ContentStatus::Published);
        $this->createFact('zzz-own-b', ContentStatus::Published, true, $professionB);

        $repository = $this->service(DailyFactRepository::class);

        $keysA = array_map(static fn (DailyFact $fact): string => $fact->getKey(), $repository->findActivePublished($professionA));
        $keysB = array_map(static fn (DailyFact $fact): string => $fact->getKey(), $repository->findActivePublished($professionB));
        $keysGlobal = array_map(static fn (DailyFact $fact): string => $fact->getKey(), $repository->findActivePublished(null));

        self::assertSame(['aaa-own-a', 'ggg-global'], $keysA);
        self::assertSame(['ggg-global', 'zzz-own-b'], $keysB);
        self::assertSame(['ggg-global'], $keysGlobal);
    }

    private function createFact(
        string $key,
        ContentStatus $status,
        bool $active = true,
        ?Profession $profession = null,
    ): DailyFact {
        $entityManager = $this->service(EntityManagerInterface::class);

        $fact = new DailyFact($key, 'Text '.$key, 'Source', ContentSource::Ai, $status);
        $fact->setActive($active);
        $fact->setProfession($profession);
        $entityManager->persist($fact);
        $entityManager->flush();

        // Sanity check: repository sees the same dataset.
        self::assertNotNull($this->service(DailyFactRepository::class)->findOneByKey($key));

        return $fact;
    }
}
