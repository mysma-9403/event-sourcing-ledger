<?php

declare(strict_types=1);

namespace EventSourcingLedger\Application\Command;

final readonly class OpenAccountCommand
{
    public function __construct(
        public string $ownerName,
        public string $currency,
        public int $initialBalanceCents = 0,
    ) {}
}
