<?php

declare(strict_types=1);

namespace EventSourcingLedger\Tests\Unit\Infrastructure\EventStore;

use DateTimeImmutable;
use EventSourcingLedger\Domain\Account\Currency;
use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Infrastructure\EventStore\InMemoryEventStore;
use EventSourcingLedger\Infrastructure\EventStore\OptimisticLockException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class InMemoryEventStoreTest extends TestCase
{
    private InMemoryEventStore $eventStore;

    protected function setUp(): void
    {
        $this->eventStore = new InMemoryEventStore();
    }

    public function test_can_append_and_retrieve_events(): void
    {
        $aggregateId = Uuid::uuid4();
        $event = new AccountOpenedEvent(
            aggregateId: $aggregateId,
            occurredAt: new DateTimeImmutable(),
            version: 1,
            ownerName: 'Jan Kowalski',
            currency: Currency::PLN,
            initialBalanceCents: 10000,
        );

        $this->eventStore->append($aggregateId, [$event], 0);

        $events = $this->eventStore->getEventsForAggregate($aggregateId);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(AccountOpenedEvent::class, $events[0]);
        $this->assertEquals('Jan Kowalski', $events[0]->ownerName);
    }

    public function test_can_append_multiple_events(): void
    {
        $aggregateId = Uuid::uuid4();

        $event1 = new AccountOpenedEvent(
            aggregateId: $aggregateId,
            occurredAt: new DateTimeImmutable(),
            version: 1,
            ownerName: 'Jan Kowalski',
            currency: Currency::PLN,
            initialBalanceCents: 10000,
        );

        $this->eventStore->append($aggregateId, [$event1], 0);

        $event2 = new MoneyDepositedEvent(
            aggregateId: $aggregateId,
            occurredAt: new DateTimeImmutable(),
            version: 2,
            amountCents: 5000,
            description: 'Test deposit',
        );

        $this->eventStore->append($aggregateId, [$event2], 1);

        $events = $this->eventStore->getEventsForAggregate($aggregateId);

        $this->assertCount(2, $events);
        $this->assertEquals(2, $this->eventStore->getAggregateVersion($aggregateId));
    }

    public function test_optimistic_locking_prevents_concurrent_modifications(): void
    {
        $aggregateId = Uuid::uuid4();
        $event = new AccountOpenedEvent(
            aggregateId: $aggregateId,
            occurredAt: new DateTimeImmutable(),
            version: 1,
            ownerName: 'Jan Kowalski',
            currency: Currency::PLN,
            initialBalanceCents: 10000,
        );

        $this->eventStore->append($aggregateId, [$event], 0);

        // Try to append with wrong expected version
        $event2 = new MoneyDepositedEvent(
            aggregateId: $aggregateId,
            occurredAt: new DateTimeImmutable(),
            version: 2,
            amountCents: 5000,
            description: 'Concurrent deposit',
        );

        $this->expectException(OptimisticLockException::class);
        $this->eventStore->append($aggregateId, [$event2], 0); // Expected version should be 1
    }

    public function test_returns_empty_array_for_nonexistent_aggregate(): void
    {
        $events = $this->eventStore->getEventsForAggregate(Uuid::uuid4());
        $this->assertEmpty($events);
    }

    public function test_get_all_events_returns_events_sorted_by_time(): void
    {
        $id1 = Uuid::uuid4();
        $id2 = Uuid::uuid4();

        $event1 = new AccountOpenedEvent(
            aggregateId: $id1,
            occurredAt: new DateTimeImmutable('2024-01-01 10:00:00'),
            version: 1,
            ownerName: 'First',
            currency: Currency::PLN,
            initialBalanceCents: 1000,
        );

        $event2 = new AccountOpenedEvent(
            aggregateId: $id2,
            occurredAt: new DateTimeImmutable('2024-01-01 09:00:00'),
            version: 1,
            ownerName: 'Second',
            currency: Currency::EUR,
            initialBalanceCents: 2000,
        );

        $this->eventStore->append($id1, [$event1], 0);
        $this->eventStore->append($id2, [$event2], 0);

        $allEvents = $this->eventStore->getAllEvents();

        $this->assertCount(2, $allEvents);
        // Second event occurred earlier, should be first
        $this->assertEquals('Second', $allEvents[0]->ownerName);
        $this->assertEquals('First', $allEvents[1]->ownerName);
    }
}
