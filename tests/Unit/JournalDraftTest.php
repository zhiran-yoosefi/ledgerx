<?php

declare(strict_types=1);

namespace LedgerX\Tests\Unit;

use DomainException;
use LedgerX\Domain\Direction;
use LedgerX\Domain\JournalDraft;
use LedgerX\Domain\JournalLine;
use LedgerX\Domain\Money;
use PHPUnit\Framework\TestCase;

final class JournalDraftTest extends TestCase
{
    public function test_balanced_journal_is_accepted(): void
    {
        $draft = new JournalDraft('order-42', [
            new JournalLine('cash', new Money(1250, 'EUR'), Direction::Debit),
            new JournalLine('revenue', new Money(1250, 'EUR'), Direction::Credit),
        ]);
        $draft->assertBalanced();
        self::assertTrue(true);
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        $draft = new JournalDraft('order-43', [
            new JournalLine('cash', new Money(1250, 'EUR'), Direction::Debit),
            new JournalLine('revenue', new Money(1249, 'EUR'), Direction::Credit),
        ]);
        $this->expectException(DomainException::class);
        $draft->assertBalanced();
    }
}