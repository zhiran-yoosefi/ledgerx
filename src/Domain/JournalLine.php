<?php

declare(strict_types=1);

namespace LedgerX\Domain;

enum Direction: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}

final readonly class JournalLine
{
    public function __construct(
        public string $accountId,
        public Money $amount,
        public Direction $direction,
    ) {
        if ($accountId === '') {
            throw new \InvalidArgumentException('Account ID is required.');
        }
        if ($amount->minorUnits === 0) {
            throw new \InvalidArgumentException('Journal line amount must be positive.');
        }
    }
}