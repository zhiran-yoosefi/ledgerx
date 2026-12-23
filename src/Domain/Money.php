<?php

declare(strict_types=1);

namespace LedgerX\Domain;

final readonly class Money
{
    public function __construct(public int $minorUnits, public string $currency)
    {
        if ($minorUnits < 0) {
            throw new \InvalidArgumentException('Money cannot be negative; use debit/credit direction separately.');
        }

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new \InvalidArgumentException('Currency must be a three-letter uppercase ISO code.');
        }
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        if ($other->minorUnits > PHP_INT_MAX - $this->minorUnits) {
            throw new \OverflowException('Money addition exceeds the supported integer range.');
        }

        return new self($this->minorUnits + $other->minorUnits, $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency
            && $this->minorUnits === $other->minorUnits;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new \DomainException('Cannot combine different currencies.');
        }
    }
}
