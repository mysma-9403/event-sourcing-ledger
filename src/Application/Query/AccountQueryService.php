<?php

declare(strict_types=1);

namespace EventSourcingLedger\Application\Query;

use EventSourcingLedger\Infrastructure\EventStore\EventStoreInterface;
use EventSourcingLedger\Infrastructure\Projection\AccountBalanceProjection;
use EventSourcingLedger\Infrastructure\Projection\TransactionHistoryProjection;

final class AccountQueryService
{
    private AccountBalanceProjection $balanceProjection;
    private TransactionHistoryProjection $historyProjection;
    private bool $isProjected = false;

    public function __construct(
        private readonly EventStoreInterface $eventStore,
    ) {
        $this->balanceProjection = new AccountBalanceProjection();
        $this->historyProjection = new TransactionHistoryProjection();
    }

    public function getAllAccounts(): array
    {
        $this->rebuildProjections();

        $accounts = [];
        foreach ($this->balanceProjection->getAll() as $id => $data) {
            $accounts[] = [
                'id' => $id,
                'owner' => $data['owner'],
                'balance_cents' => $data['balance'],
                'balance_formatted' => number_format($data['balance'] / 100, 2) . ' ' . $data['currency'],
                'currency' => $data['currency'],
                'total_transactions' => $data['transactions'],
            ];
        }

        return $accounts;
    }

    public function getAccount(string $accountId): ?array
    {
        $this->rebuildProjections();

        $data = $this->balanceProjection->get($accountId);
        if ($data === null) {
            return null;
        }

        return [
            'id' => $accountId,
            'owner' => $data['owner'],
            'balance_cents' => $data['balance'],
            'balance_formatted' => number_format($data['balance'] / 100, 2) . ' ' . $data['currency'],
            'currency' => $data['currency'],
            'total_transactions' => $data['transactions'],
        ];
    }

    public function getTransactionHistory(string $accountId, int $limit = 50): array
    {
        $this->rebuildProjections();
        return $this->historyProjection->getLastNTransactions($accountId, $limit);
    }

    public function getTotalBalances(): array
    {
        $this->rebuildProjections();

        $totals = [];
        foreach ($this->balanceProjection->getTotalBalance() as $currency => $cents) {
            $totals[$currency] = [
                'cents' => $cents,
                'formatted' => number_format($cents / 100, 2) . ' ' . $currency,
            ];
        }

        return $totals;
    }

    private function rebuildProjections(): void
    {
        if ($this->isProjected) {
            return;
        }

        foreach ($this->eventStore->getAllEvents() as $event) {
            $this->balanceProjection->project($event);
            $this->historyProjection->project($event);
        }

        $this->isProjected = true;
    }

    public function invalidateProjections(): void
    {
        $this->isProjected = false;
        $this->balanceProjection = new AccountBalanceProjection();
        $this->historyProjection = new TransactionHistoryProjection();
    }
}
