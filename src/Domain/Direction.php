<?php

declare(strict_types=1);

namespace LedgerX\Domain;

enum Direction: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
