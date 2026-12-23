<?php

declare(strict_types=1);

namespace LedgerX\Application;

final readonly class PostingResult
{
    public function __construct(
        public string $journalId,
        public bool $created,
    ) {
    }
}
