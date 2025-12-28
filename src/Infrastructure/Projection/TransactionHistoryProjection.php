<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\Projection;

use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\DomainEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Domain\Event\MoneyWithdrawnEvent;
use EventSourcingLedger\Domain\Event\TransferInitiatedEvent;

final class TransactionHistoryProjection
{
    /** @var array<string, array<array{type: string, amount: int, description: string, occurred_at: string, balance_after: int}>> */
    private array $history = [];

    /** @var array<string, int> */
    private array $runningBalances = [];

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

    public function getHistory(string $accountId): array
    {
        return $this->history[$accountId] ?? [];
    }

    public function getLastNTransactions(string $accountId, int $limit): array
    {
        $transactions = $this->history[$accountId] ?? [];
        return array_slice($transactions, -$limit);
    }

    private function handleAccountOpened(AccountOpenedEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        $this->history[$accountId] = [];
        $this->runningBalances[$accountId] = $event->initialBalanceCents;

        if ($event->initialBalanceCents > 0) {
            $this->history[$accountId][] = [
                'type' => 'OPENING_BALANCE',
                'amount' => $event->initialBalanceCents,
                'description' => 'Initial deposit',
                'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s'),
                'balance_after' => $event->initialBalanceCents,
            ];
        }
    }

    private function handleMoneyDeposited(MoneyDepositedEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        $this->runningBalances[$accountId] += $event->amountCents;

        $this->history[$accountId][] = [
            'type' => 'DEPOSIT',
            'amount' => $event->amountCents,
            'description' => $event->description,
            'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s'),
            'balance_after' => $this->runningBalances[$accountId],
        ];
    }

    private function handleMoneyWithdrawn(MoneyWithdrawnEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        $this->runningBalances[$accountId] -= $event->amountCents;

        $this->history[$accountId][] = [
            'type' => 'WITHDRAWAL',
            'amount' => -$event->amountCents,
            'description' => $event->description,
            'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s'),
            'balance_after' => $this->runningBalances[$accountId],
        ];
    }

    private function handleTransferInitiated(TransferInitiatedEvent $event): void
    {
        $accountId = $event->aggregateId->toString();
        $this->runningBalances[$accountId] -= $event->amountCents;

        $this->history[$accountId][] = [
            'type' => 'TRANSFER_OUT',
            'amount' => -$event->amountCents,
            'description' => "Transfer to {$event->targetAccountId->toString()} (Ref: {$event->transferReference})",
            'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s'),
            'balance_after' => $this->runningBalances[$accountId],
            'reference' => $event->transferReference,
        ];
    }
}
