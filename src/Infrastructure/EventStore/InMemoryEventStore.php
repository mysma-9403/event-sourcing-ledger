<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\EventStore;

use EventSourcingLedger\Domain\Event\DomainEvent;
use Ramsey\Uuid\UuidInterface;

final class InMemoryEventStore implements EventStoreInterface
{
    /** @var array<string, DomainEvent[]> */
    private array $eventStreams = [];

    /** @var array<string, int> */
    private array $versions = [];

    public function append(UuidInterface $aggregateId, array $events, int $expectedVersion): void
    {
        $streamId = $aggregateId->toString();
        $currentVersion = $this->versions[$streamId] ?? 0;

        if ($currentVersion !== $expectedVersion) {
            throw new OptimisticLockException(
                "Concurrency conflict: expected version {$expectedVersion}, but current version is {$currentVersion}"
            );
        }

        if (!isset($this->eventStreams[$streamId])) {
            $this->eventStreams[$streamId] = [];
        }

        foreach ($events as $event) {
            $this->eventStreams[$streamId][] = $event;
            $this->versions[$streamId] = $event->version;
        }
    }

    public function getEventsForAggregate(UuidInterface $aggregateId): array
    {
        $streamId = $aggregateId->toString();
        return $this->eventStreams[$streamId] ?? [];
    }

    public function getAllEvents(): array
    {
        $allEvents = [];
        foreach ($this->eventStreams as $events) {
            foreach ($events as $event) {
                $allEvents[] = $event;
            }
        }

        usort($allEvents, fn(DomainEvent $a, DomainEvent $b) =>
            $a->occurredAt <=> $b->occurredAt
        );

        return $allEvents;
    }

    public function getAggregateVersion(UuidInterface $aggregateId): int
    {
        return $this->versions[$aggregateId->toString()] ?? 0;
    }
}
