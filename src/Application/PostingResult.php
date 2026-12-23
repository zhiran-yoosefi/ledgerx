<?php

declare(strict_types=1);

namespace LedgerX\Application;

final readonly class PostingResult
{
    public string $journalId;

    public bool $created;

    public function __construct(string $journalId, bool $created)
    {
        $this->journalId = $journalId;
        $this->created = $created;
    }
}
