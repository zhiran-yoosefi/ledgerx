<?php

declare(strict_types=1);

namespace LedgerX\Domain;

final readonly class JournalDraft
{
    /** @param non-empty-list<JournalLine> $lines */
    public function __construct(public string $reference, public array $lines)
    {
        if (trim($reference) === '' || count($lines) < 2 || !array_is_list($lines)) {
            throw new \InvalidArgumentException('A journal needs a reference and at least two ordered lines.');
        }

        foreach ($lines as $line) {
            if (! $line instanceof JournalLine) {
                throw new \InvalidArgumentException('Every journal entry must be a JournalLine.');
            }
        }
    }

    public function assertBalanced(): void
    {
        /** @var array<string, array{debit: int, credit: int}> $totals */
        $totals = [];

        foreach ($this->lines as $line) {
            $currency = $line->amount->currency;
            $side = $line->direction->value;
            $current = $totals[$currency][$side] ?? 0;
            $amount = $line->amount->minorUnits;

            if ($amount > PHP_INT_MAX - $current) {
                throw new \OverflowException(sprintf('Journal total exceeds the supported range for %s.', $currency));
            }

            $totals[$currency] ??= ['debit' => 0, 'credit' => 0];
            $totals[$currency][$side] = $current + $amount;
        }

        foreach ($totals as $currency => $sides) {
            if ($sides['debit'] !== $sides['credit']) {
                throw new \DomainException(sprintf('Journal is unbalanced for %s.', $currency));
            }
        }
    }
}
