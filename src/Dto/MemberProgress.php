<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;

final readonly class MemberProgress
{
    public function __construct(
        public User $user,
        public int $attempts,
        public int $attempted,
        public int $passed,
        public int $open,
        public ?\DateTimeImmutable $lastActivityAt,
    ) {
    }
}
