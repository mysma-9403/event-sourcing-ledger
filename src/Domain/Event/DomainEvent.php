<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Event;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

abstract readonly class DomainEvent
{
    public function __construct(
        public UuidInterface $aggregateId,
        public DateTimeImmutable $occurredAt,
        public int $version,
    ) {}

    abstract public function getEventName(): string;

    public function toArray(): array
    {
        return [
            'event_name' => $this->getEventName(),
            'aggregate_id' => $this->aggregateId->toString(),
            'occurred_at' => $this->occurredAt->format('Y-m-d H:i:s.u'),
            'version' => $this->version,
            'payload' => $this->getPayload(),
        ];
    }

    abstract protected function getPayload(): array;
}
