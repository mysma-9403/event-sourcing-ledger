<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Event;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

final readonly class TransferInitiatedEvent extends DomainEvent
{
    public function __construct(
        UuidInterface $aggregateId,
        DateTimeImmutable $occurredAt,
        int $version,
        public UuidInterface $targetAccountId,
        public int $amountCents,
        public string $transferReference,
    ) {
        parent::__construct($aggregateId, $occurredAt, $version);
    }

    public function getEventName(): string
    {
        return 'account.transfer_initiated';
    }

    protected function getPayload(): array
    {
        return [
            'target_account_id' => $this->targetAccountId->toString(),
            'amount_cents' => $this->amountCents,
            'transfer_reference' => $this->transferReference,
        ];
    }
}
