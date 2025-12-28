<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\EventStore;

use EventSourcingLedger\Domain\Event\DomainEvent;
use Ramsey\Uuid\UuidInterface;

interface EventStoreInterface
{
    /** @param DomainEvent[] $events */
    public function append(UuidInterface $aggregateId, array $events, int $expectedVersion): void;

    /** @return DomainEvent[] */
    public function getEventsForAggregate(UuidInterface $aggregateId): array;

    /** @return DomainEvent[] */
    public function getAllEvents(): array;

    public function getAggregateVersion(UuidInterface $aggregateId): int;
}
