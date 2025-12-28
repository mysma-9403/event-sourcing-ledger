<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\Repository;

use EventSourcingLedger\Domain\Account\Account;
use EventSourcingLedger\Domain\Account\AccountId;
use EventSourcingLedger\Infrastructure\EventStore\EventStoreInterface;

final readonly class AccountRepository
{
    public function __construct(
        private EventStoreInterface $eventStore,
    ) {}

    public function save(Account $account): void
    {
        $events = $account->pullUncommittedEvents();

        if (empty($events)) {
            return;
        }

        $expectedVersion = $account->getVersion() - count($events);

        $this->eventStore->append(
            $account->getId()->value,
            $events,
            $expectedVersion,
        );
    }

    public function get(AccountId $accountId): ?Account
    {
        $events = $this->eventStore->getEventsForAggregate($accountId->value);

        if (empty($events)) {
            return null;
        }

        return Account::reconstitute($events);
    }

    public function exists(AccountId $accountId): bool
    {
        return $this->eventStore->getAggregateVersion($accountId->value) > 0;
    }
}
