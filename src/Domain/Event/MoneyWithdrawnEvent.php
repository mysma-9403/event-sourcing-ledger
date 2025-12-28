<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Event;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

final readonly class MoneyWithdrawnEvent extends DomainEvent
{
    public function __construct(
        UuidInterface $aggregateId,
        DateTimeImmutable $occurredAt,
        int $version,
        public int $amountCents,
        public string $description,
    ) {
        parent::__construct($aggregateId, $occurredAt, $version);
    }

    public function getEventName(): string
    {
        return 'account.money_withdrawn';
    }

    protected function getPayload(): array
    {
        return [
            'amount_cents' => $this->amountCents,
            'description' => $this->description,
        ];
    }
}
