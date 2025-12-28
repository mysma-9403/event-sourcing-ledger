<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Account;

enum Currency: string
{
    case PLN = 'PLN';
    case EUR = 'EUR';
    case USD = 'USD';
    case GBP = 'GBP';

    public function getSymbol(): string
    {
        return match ($this) {
            self::PLN => 'zł',
            self::EUR => '€',
            self::USD => '$',
            self::GBP => '£',
        };
    }
}
