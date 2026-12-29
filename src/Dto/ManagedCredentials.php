<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Plain credentials shown exactly once after creating or resetting a managed account.
 */
final readonly class ManagedCredentials
{
    public function __construct(
        public string $accountId,
        public string $displayName,
        public string $username,
        public string $password,
    ) {
    }
}
