<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Topic;

final readonly class TopicProgress
{
    /**
     * @param list<ExerciseProgress> $exercises
     */
    public function __construct(
        public Topic $topic,
        public array $exercises,
    ) {
    }

    public function getTotal(): int
    {
        return \count($this->exercises);
    }

    public function getAttempted(): int
    {
        return \count(array_filter($this->exercises, static fn (ExerciseProgress $item): bool => $item->attempts > 0));
    }

    public function getPassed(): int
    {
        return \count(array_filter($this->exercises, static fn (ExerciseProgress $item): bool => $item->passed));
    }

    public function getOpen(): int
    {
        return $this->getTotal() - $this->getPassed();
    }
}
