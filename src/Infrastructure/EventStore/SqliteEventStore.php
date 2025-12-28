<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\EventStore;

use DateTimeImmutable;
use EventSourcingLedger\Domain\Account\Currency;
use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\DomainEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Domain\Event\MoneyWithdrawnEvent;
use EventSourcingLedger\Domain\Event\TransferInitiatedEvent;
use PDO;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class SqliteEventStore implements EventStoreInterface
{
    private PDO $pdo;

    public function __construct(string $databasePath = ':memory:')
    {
        $this->pdo = new PDO("sqlite:{$databasePath}");
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->createSchema();
    }

    private function createSchema(): void
    {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS event_store (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                aggregate_id TEXT NOT NULL,
                event_name TEXT NOT NULL,
                version INTEGER NOT NULL,
                payload TEXT NOT NULL,
                occurred_at TEXT NOT NULL,
                UNIQUE(aggregate_id, version)
            )
        ');

        $this->pdo->exec('
            CREATE INDEX IF NOT EXISTS idx_aggregate_id ON event_store(aggregate_id)
        ');
    }

    public function append(UuidInterface $aggregateId, array $events, int $expectedVersion): void
    {
        $this->pdo->beginTransaction();

        try {
            $currentVersion = $this->getAggregateVersion($aggregateId);

            if ($currentVersion !== $expectedVersion) {
                throw new OptimisticLockException(
                    "Concurrency conflict: expected version {$expectedVersion}, but current version is {$currentVersion}"
                );
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO event_store (aggregate_id, event_name, version, payload, occurred_at)
                VALUES (:aggregate_id, :event_name, :version, :payload, :occurred_at)
            ');

            foreach ($events as $event) {
                $stmt->execute([
                    'aggregate_id' => $aggregateId->toString(),
                    'event_name' => $event->getEventName(),
                    'version' => $event->version,
                    'payload' => json_encode($event->toArray()['payload']),
                    'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s.u'),
                ]);
            }

            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function getEventsForAggregate(UuidInterface $aggregateId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM event_store
            WHERE aggregate_id = :aggregate_id
            ORDER BY version ASC
        ');
        $stmt->execute(['aggregate_id' => $aggregateId->toString()]);

        $events = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $events[] = $this->hydrateEvent($row);
        }

        return $events;
    }

    public function getAllEvents(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM event_store ORDER BY occurred_at ASC');

        $events = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $events[] = $this->hydrateEvent($row);
        }

        return $events;
    }

    public function getAggregateVersion(UuidInterface $aggregateId): int
    {
        $stmt = $this->pdo->prepare('
            SELECT MAX(version) as version
            FROM event_store
            WHERE aggregate_id = :aggregate_id
        ');
        $stmt->execute(['aggregate_id' => $aggregateId->toString()]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result['version'] ?? 0;
    }

    private function hydrateEvent(array $row): DomainEvent
    {
        $aggregateId = Uuid::fromString($row['aggregate_id']);
        $occurredAt = new DateTimeImmutable($row['occurred_at']);
        $version = (int) $row['version'];
        $payload = json_decode($row['payload'], true);

        return match ($row['event_name']) {
            'account.opened' => new AccountOpenedEvent(
                aggregateId: $aggregateId,
                occurredAt: $occurredAt,
                version: $version,
                ownerName: $payload['owner_name'],
                currency: Currency::from($payload['currency']),
                initialBalanceCents: $payload['initial_balance_cents'],
            ),
            'account.money_deposited' => new MoneyDepositedEvent(
                aggregateId: $aggregateId,
                occurredAt: $occurredAt,
                version: $version,
                amountCents: $payload['amount_cents'],
                description: $payload['description'],
            ),
            'account.money_withdrawn' => new MoneyWithdrawnEvent(
                aggregateId: $aggregateId,
                occurredAt: $occurredAt,
                version: $version,
                amountCents: $payload['amount_cents'],
                description: $payload['description'],
            ),
            'account.transfer_initiated' => new TransferInitiatedEvent(
                aggregateId: $aggregateId,
                occurredAt: $occurredAt,
                version: $version,
                targetAccountId: Uuid::fromString($payload['target_account_id']),
                amountCents: $payload['amount_cents'],
                transferReference: $payload['transfer_reference'],
            ),
            default => throw new \RuntimeException("Unknown event type: {$row['event_name']}"),
        };
    }
}
