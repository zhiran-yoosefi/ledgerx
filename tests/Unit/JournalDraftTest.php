<?php

declare(strict_types=1);

namespace LedgerX\Tests\Unit;

use DomainException;
use InvalidArgumentException;
use LedgerX\Domain\Direction;
use LedgerX\Domain\JournalDraft;
use LedgerX\Domain\JournalLine;
use LedgerX\Domain\Money;
use OverflowException;
use PHPUnit\Framework\TestCase;

final class JournalDraftTest extends TestCase
{
    public function test_balanced_journal_is_accepted(): void
    {
        $draft = new JournalDraft('order-42', [
            new JournalLine('cash', new Money(1250, 'EUR'), Direction::Debit),
            new JournalLine('revenue', new Money(1250, 'EUR'), Direction::Credit),
        ]);

        self::assertCount(2, $draft->lines);
        $draft->assertBalanced();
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

    public function test_each_currency_must_balance_independently(): void
    {
        $draft = new JournalDraft('multi-currency-1', [
            new JournalLine('cash-eur', new Money(100, 'EUR'), Direction::Debit),
            new JournalLine('revenue-eur', new Money(100, 'EUR'), Direction::Credit),
            new JournalLine('cash-usd', new Money(100, 'USD'), Direction::Debit),
            new JournalLine('revenue-usd', new Money(100, 'USD'), Direction::Credit),
        ]);

        self::assertCount(4, $draft->lines);
        $draft->assertBalanced();
    }

    public function test_empty_reference_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JournalDraft('', [
            new JournalLine('cash', new Money(100, 'EUR'), Direction::Debit),
            new JournalLine('revenue', new Money(100, 'EUR'), Direction::Credit),
        ]);
    }

    public function test_whitespace_reference_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JournalDraft('   ', [
            new JournalLine('cash', new Money(100, 'EUR'), Direction::Debit),
            new JournalLine('revenue', new Money(100, 'EUR'), Direction::Credit),
        ]);
    }

    public function test_totals_reject_integer_overflow(): void
    {
        $draft = new JournalDraft('overflow-test', [
            new JournalLine('cash-a', new Money(PHP_INT_MAX, 'EUR'), Direction::Debit),
            new JournalLine('cash-b', new Money(1, 'EUR'), Direction::Debit),
            new JournalLine('equity', new Money(1, 'EUR'), Direction::Credit),
        ]);

        $this->expectException(OverflowException::class);
        $draft->assertBalanced();
    }
}
