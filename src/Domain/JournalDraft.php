<?php

declare(strict_types=1);

namespace LedgerX\Domain;

final readonly class JournalDraft
{
    /** @param non-empty-list<JournalLine> $lines */
    public function __construct(public string $reference, public array $lines)
    {
        if ($reference === '' || count($lines) < 2) {
            throw new \InvalidArgumentException('A journal needs a reference and at least two lines.');
        }
        foreach ($lines as $line) {
            if (!$line instanceof JournalLine) {
                throw new \InvalidArgumentException('Every journal entry must be a JournalLine.');
            }
        }
    }

    public function assertBalanced(): void
    {
        $totals = [];
        foreach ($this->lines as $line) {
            $currency = $line->amount->currency;
            $totals[$currency] ??= ['debit' => 0, 'credit' => 0];
            $totals[$currency][$line->direction->value] += $line->amount->minorUnits;
        }
        foreach ($totals as $currency => $sides) {
            if ($sides['debit'] !== $sides['credit']) {
                throw new \DomainException(sprintf('Journal is unbalanced for %s.', $currency));
            }
        }
    }
}