<?php

declare(strict_types=1);

namespace App\Exception;

final class UploadException extends \RuntimeException
{
    public function __construct(private readonly string $messageKey)
    {
        parent::__construct($messageKey);
    }

    public function getMessageKey(): string
    {
        return $this->messageKey;
    }
}
