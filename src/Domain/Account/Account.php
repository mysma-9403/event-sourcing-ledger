<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Account;

use DateTimeImmutable;
use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\DomainEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Domain\Event\MoneyWithdrawnEvent;
use EventSourcingLedger\Domain\Event\TransferInitiatedEvent;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

final class Account
{
    private AccountId $id;
    private string $ownerName;
    private Money $balance;
    private int $version = 0;

    /** @var DomainEvent[] */
    private array $uncommittedEvents = [];

    private function __construct() {}

    public static function open(
        AccountId $id,
        string $ownerName,
        Currency $currency,
        int $initialBalanceCents = 0,
    ): self {
        if (empty(trim($ownerName))) {
            throw new InvalidArgumentException('Owner name cannot be empty');
        }

        $account = new self();

        $account->apply(new AccountOpenedEvent(
            aggregateId: $id->value,
            occurredAt: new DateTimeImmutable(),
            version: 1,
            ownerName: $ownerName,
            currency: $currency,
            initialBalanceCents: $initialBalanceCents,
        ));

        return $account;
    }

    public static function reconstitute(array $events): self
    {
        $account = new self();

        foreach ($events as $event) {
            $account->applyEvent($event);
            $account->version = $event->version;
        }

        return $account;
    }

    public function deposit(int $amountCents, string $description = 'Deposit'): void
    {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('Deposit amount must be positive');
        }

        $this->apply(new MoneyDepositedEvent(
            aggregateId: $this->id->value,
            occurredAt: new DateTimeImmutable(),
            version: $this->version + 1,
            amountCents: $amountCents,
            description: $description,
        ));
    }

    public function withdraw(int $amountCents, string $description = 'Withdrawal'): void
    {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('Withdrawal amount must be positive');
        }

        if ($this->balance->cents < $amountCents) {
            throw new InsufficientFundsException(
                "Cannot withdraw {$amountCents} cents. Available balance: {$this->balance->cents} cents"
            );
        }

        $this->apply(new MoneyWithdrawnEvent(
            aggregateId: $this->id->value,
            occurredAt: new DateTimeImmutable(),
            version: $this->version + 1,
            amountCents: $amountCents,
            description: $description,
        ));
    }

    public function initiateTransfer(AccountId $targetAccountId, int $amountCents): string
    {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('Transfer amount must be positive');
        }

        if ($this->id->equals($targetAccountId)) {
            throw new InvalidArgumentException('Cannot transfer to the same account');
        }

        if ($this->balance->cents < $amountCents) {
            throw new InsufficientFundsException(
                "Cannot transfer {$amountCents} cents. Available balance: {$this->balance->cents} cents"
            );
        }

        $transferReference = 'TRF-' . strtoupper(substr(Uuid::uuid4()->toString(), 0, 8));

        $this->apply(new TransferInitiatedEvent(
            aggregateId: $this->id->value,
            occurredAt: new DateTimeImmutable(),
            version: $this->version + 1,
            targetAccountId: $targetAccountId->value,
            amountCents: $amountCents,
            transferReference: $transferReference,
        ));

        return $transferReference;
    }

    public function getId(): AccountId
    {
        return $this->id;
    }

    public function getOwnerName(): string
    {
        return $this->ownerName;
    }

    public function getBalance(): Money
    {
        return $this->balance;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /** @return DomainEvent[] */
    public function pullUncommittedEvents(): array
    {
        $events = $this->uncommittedEvents;
        $this->uncommittedEvents = [];
        return $events;
    }

    private function apply(DomainEvent $event): void
    {
        $this->applyEvent($event);
        $this->uncommittedEvents[] = $event;
        $this->version = $event->version;
    }

    private function applyEvent(DomainEvent $event): void
    {
        match ($event::class) {
            AccountOpenedEvent::class => $this->applyAccountOpened($event),
            MoneyDepositedEvent::class => $this->applyMoneyDeposited($event),
            MoneyWithdrawnEvent::class => $this->applyMoneyWithdrawn($event),
            TransferInitiatedEvent::class => $this->applyTransferInitiated($event),
            default => throw new InvalidArgumentException('Unknown event type: ' . $event::class),
        };
    }

    private function applyAccountOpened(AccountOpenedEvent $event): void
    {
        $this->id = AccountId::fromString($event->aggregateId->toString());
        $this->ownerName = $event->ownerName;
        $this->balance = Money::of($event->initialBalanceCents, $event->currency);
    }

    private function applyMoneyDeposited(MoneyDepositedEvent $event): void
    {
        $this->balance = $this->balance->add(
            Money::of($event->amountCents, $this->balance->currency)
        );
    }

    private function applyMoneyWithdrawn(MoneyWithdrawnEvent $event): void
    {
        $this->balance = $this->balance->subtract(
            Money::of($event->amountCents, $this->balance->currency)
        );
    }

    private function applyTransferInitiated(TransferInitiatedEvent $event): void
    {
        $this->balance = $this->balance->subtract(
            Money::of($event->amountCents, $this->balance->currency)
        );
    }
}
