<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\Projection;

use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\DomainEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Domain\Event\MoneyWithdrawnEvent;
use EventSourcingLedger\Domain\Event\TransferInitiatedEvent;

final class AccountBalanceProjection
{
    /** @var array<string, array{owner: string, balance: int, currency: string, transactions: int}> */
    private array $accounts = [];

    public function project(DomainEvent $event): void
    {
        match ($event::class) {
            AccountOpenedEvent::class => $this->handleAccountOpened($event),
            MoneyDepositedEvent::class => $this->handleMoneyDeposited($event),
            MoneyWithdrawnEvent::class => $this->handleMoneyWithdrawn($event),
            TransferInitiatedEvent::class => $this->handleTransferInitiated($event),
            default => null,
        };
    }

    /** @return array<string, array{owner: string, balance: int, currency: string, transactions: int}> */
    public function getAll(): array
    {
        return $this->accounts;
    }

    public function get(string $accountId): ?array
    {
        return $this->accounts[$accountId] ?? null;
    }

    public function getTotalBalance(): array
    {
        $totals = [];

        foreach ($this->accounts as $account) {
            $currency = $account['currency'];
            if (!isset($totals[$currency])) {
                $totals[$currency] = 0;
            }
            $totals[$currency] += $account['balance'];
        }

        return $totals;
    }

    private function handleAccountOpened(AccountOpenedEvent $event): void
    {
        $this->accounts[$event->aggregateId->toString()] = [
            'owner' => $event->ownerName,
            'balance' => $event->initialBalanceCents,
            'currency' => $event->currency->value,
            'transactions' => 0,
        ];
    }

    private function handleMoneyDeposited(MoneyDepositedEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        if (isset($this->accounts[$accountId])) {
            $this->accounts[$accountId]['balance'] += $event->amountCents;
            $this->accounts[$accountId]['transactions']++;
        }
    }

    private function handleMoneyWithdrawn(MoneyWithdrawnEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        if (isset($this->accounts[$accountId])) {
            $this->accounts[$accountId]['balance'] -= $event->amountCents;
            $this->accounts[$accountId]['transactions']++;
        }
    }

    private function handleTransferInitiated(TransferInitiatedEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        if (isset($this->accounts[$accountId])) {
            $this->accounts[$accountId]['balance'] -= $event->amountCents;
            $this->accounts[$accountId]['transactions']++;
        }
    }
}
