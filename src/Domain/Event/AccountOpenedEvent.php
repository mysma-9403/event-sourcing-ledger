<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Event;

use DateTimeImmutable;
use EventSourcingLedger\Domain\Account\Currency;
use Ramsey\Uuid\UuidInterface;

final readonly class AccountOpenedEvent extends DomainEvent
{
    public function __construct(
        UuidInterface $aggregateId,
        DateTimeImmutable $occurredAt,
        int $version,
        public string $ownerName,
        public Currency $currency,
        public int $initialBalanceCents,
    ) {
        parent::__construct($aggregateId, $occurredAt, $version);
    }

    public function getEventName(): string
    {
        return 'account.opened';
    }

    protected function getPayload(): array
    {
        return [
            'owner_name' => $this->ownerName,
            'currency' => $this->currency->value,
            'initial_balance_cents' => $this->initialBalanceCents,
        ];
    }
}
