<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Lesson;
use App\Entity\Topic;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class ExerciseEditInput
{
    #[Assert\NotNull(message: 'admin.exercise.topic_required')]
    public ?Topic $topic = null;

    public ?Lesson $lesson = null;

    #[Assert\NotBlank(message: 'admin.exercise.slug_blank')]
    #[Assert\Length(max: 120, maxMessage: 'admin.exercise.slug_invalid')]
    #[Assert\Regex(pattern: '/^(?:\s*|[a-z0-9äöüß][a-z0-9äöüß-]*)$/u', message: 'admin.exercise.slug_invalid')]
    public string $slug = '';

    public ExerciseType $type = ExerciseType::McSingle;

    public Difficulty $difficulty = Difficulty::Medium;

    #[Assert\NotBlank(message: 'admin.exercise.question_blank')]
    public string $questionMarkdown = '';

    #[Assert\NotBlank(message: 'admin.exercise.explanation_blank')]
    public string $explanationMarkdown = '';

    public string $sampleSolutionMarkdown = '';

    /**
     * @var list<ExerciseOptionInput>
     */
    public array $options = [];

    #[Assert\Callback]
    public function validateOptions(ExecutionContextInterface $context): void
    {
        if (ExerciseType::Freetext === $this->type) {
            if ('' === trim($this->sampleSolutionMarkdown)) {
                $context->buildViolation('admin.exercise.sample_solution_blank')
                    ->atPath('sampleSolutionMarkdown')
                    ->addViolation();
            }

            return;
        }

        if (ExerciseType::Flashcard === $this->type) {
            return;
        }

        foreach ($this->options as $option) {
            if ('' === trim($option->text)) {
                $context->buildViolation('admin.exercise.option_text_blank')
                    ->atPath('options')
                    ->addViolation();

                return;
            }
        }

        $correctCount = 0;

        foreach ($this->options as $option) {
            if ($option->isCorrect) {
                ++$correctCount;
            }
        }

        if (\count($this->options) < 2) {
            $context->buildViolation('admin.exercise.options_min')->atPath('options')->addViolation();

            return;
        }

        if (0 === $correctCount) {
            $context->buildViolation('admin.exercise.options_correct_required')->atPath('options')->addViolation();

            return;
        }

        if (ExerciseType::McSingle === $this->type && 1 !== $correctCount) {
            $context->buildViolation('admin.exercise.options_single_correct')->atPath('options')->addViolation();
        }
    }
}
