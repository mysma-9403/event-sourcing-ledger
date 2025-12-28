<?php

declare(strict_types=1);

namespace EventSourcingLedger\Application\Command;

final readonly class TransferMoneyCommand
{
    public function __construct(
        public string $sourceAccountId,
        public string $targetAccountId,
        public int $amountCents,
    ) {}
}
