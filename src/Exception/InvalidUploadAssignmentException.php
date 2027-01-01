<?php

declare(strict_types=1);

namespace App\Exception;

final class InvalidUploadAssignmentException extends \RuntimeException
{
    public function __construct(
        private readonly string $messageKey,
        private readonly string $field,
    ) {
        parent::__construct($messageKey);
    }

    public function getMessageKey(): string
    {
        return $this->messageKey;
    }

    public function getField(): string
    {
        return $this->field;
    }
}
