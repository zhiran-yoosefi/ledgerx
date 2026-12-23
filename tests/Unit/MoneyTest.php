<?php

declare(strict_types=1);

namespace LedgerX\Tests\Unit;

use DomainException;
use InvalidArgumentException;
use LedgerX\Domain\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_addition_preserves_minor_units_and_currency(): void
    {
        $sum = (new Money(125, 'EUR'))->plus(new Money(75, 'EUR'));

        self::assertSame(200, $sum->minorUnits);
        self::assertSame('EUR', $sum->currency);
    }

    public function test_different_currencies_cannot_be_added(): void
    {
        $this->expectException(DomainException::class);

        (new Money(100, 'EUR'))->plus(new Money(100, 'USD'));
    }

    public function test_negative_amount_and_invalid_currency_are_rejected(): void
    {
        try {
            new Money(-1, 'EUR');
            self::fail('Negative amounts must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        new Money(100, 'EURO');
    }
}
