<?php

declare(strict_types=1);

namespace EventSourcingLedger\Application\Command;

final readonly class DepositMoneyCommand
{
    public function __construct(
        public string $accountId,
        public int $amountCents,
        public string $description = 'Deposit',
    ) {}
}
