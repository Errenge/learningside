<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ScoringResult;
use App\Entity\Exercise;
use App\Entity\ExerciseOption;
use App\Enum\ExerciseType;

/**
 * Server-side scoring for multiple-choice exercises (see docs/04-datenmodell.md).
 *
 * The client only submits selected option IDs; the result is always computed
 * from the persisted exercise options. Unknown IDs are ignored. A score of
 * exactly 100 counts as passed.
 */
final class McScoringService
{
    /**
     * @param list<string> $selectedOptionIds
     */
    public function score(Exercise $exercise, array $selectedOptionIds): ScoringResult
    {
        $type = $exercise->getType();

        if (ExerciseType::Freetext === $type) {
            throw new \InvalidArgumentException('Free text exercises are self-assessed and cannot be scored automatically.');
        }

        if (ExerciseType::Flashcard === $type) {
            throw new \InvalidArgumentException('Flashcard exercises are self-assessed and cannot be scored automatically.');
        }

        /** @var array<string, ExerciseOption> $optionsById */
        $optionsById = [];

        foreach ($exercise->getOptions() as $option) {
            $optionsById[$option->getId()->toRfc4122()] = $option;
        }

        if ([] === $optionsById) {
            throw new \InvalidArgumentException('Exercise has no options.');
        }

        /** @var array<string, ExerciseOption> $selected */
        $selected = [];

        foreach ($selectedOptionIds as $selectedOptionId) {
            if (isset($optionsById[$selectedOptionId])) {
                $selected[$selectedOptionId] = $optionsById[$selectedOptionId];
            }
        }

        return match ($type) {
            ExerciseType::McSingle => $this->scoreSingleChoice($selected),
            ExerciseType::McMultiple => $this->scoreMultipleChoice($optionsById, $selected),
        };
    }

    /**
     * @param array<string, ExerciseOption> $selected
     */
    private function scoreSingleChoice(array $selected): ScoringResult
    {
        $score = 0;

        if (1 === \count($selected)) {
            $selectedOption = array_values($selected)[0];

            if ($selectedOption->isCorrect()) {
                $score = 100;
            }
        }

        return new ScoringResult($score, 100 === $score);
    }

    /**
     * @param array<string, ExerciseOption> $optionsById
     * @param array<string, ExerciseOption> $selected
     */
    private function scoreMultipleChoice(array $optionsById, array $selected): ScoringResult
    {
        $correctCount = 0;

        foreach ($optionsById as $option) {
            if ($option->isCorrect()) {
                ++$correctCount;
            }
        }

        if (0 === $correctCount) {
            throw new \InvalidArgumentException('Multiple choice exercise has no correct option.');
        }

        $correctSelected = 0;
        $wrongSelected = 0;

        foreach ($selected as $option) {
            if ($option->isCorrect()) {
                ++$correctSelected;
            } else {
                ++$wrongSelected;
            }
        }

        $score = (int) round((($correctSelected - $wrongSelected) / $correctCount) * 100);
        $score = max(0, min(100, $score));
        $passed = 0 === $wrongSelected && $correctSelected === $correctCount;

        return new ScoringResult($score, $passed);
    }
}
