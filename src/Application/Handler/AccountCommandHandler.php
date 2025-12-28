<?php

declare(strict_types=1);

namespace EventSourcingLedger\Application\Handler;

use EventSourcingLedger\Application\Command\DepositMoneyCommand;
use EventSourcingLedger\Application\Command\OpenAccountCommand;
use EventSourcingLedger\Application\Command\TransferMoneyCommand;
use EventSourcingLedger\Application\Command\WithdrawMoneyCommand;
use EventSourcingLedger\Domain\Account\Account;
use EventSourcingLedger\Domain\Account\AccountId;
use EventSourcingLedger\Domain\Account\Currency;
use EventSourcingLedger\Infrastructure\Repository\AccountRepository;
use InvalidArgumentException;
use RuntimeException;

final readonly class AccountCommandHandler
{
    public function __construct(
        private AccountRepository $repository,
    ) {}

    public function handleOpenAccount(OpenAccountCommand $command): string
    {
        $accountId = AccountId::generate();
        $currency = Currency::tryFrom($command->currency)
            ?? throw new InvalidArgumentException("Invalid currency: {$command->currency}");

        $account = Account::open(
            id: $accountId,
            ownerName: $command->ownerName,
            currency: $currency,
            initialBalanceCents: $command->initialBalanceCents,
        );

        $this->repository->save($account);

        return $accountId->toString();
    }

    public function handleDeposit(DepositMoneyCommand $command): void
    {
        $accountId = AccountId::fromString($command->accountId);
        $account = $this->repository->get($accountId)
            ?? throw new RuntimeException("Account not found: {$command->accountId}");

        $account->deposit($command->amountCents, $command->description);

        $this->repository->save($account);
    }

    public function handleWithdraw(WithdrawMoneyCommand $command): void
    {
        $accountId = AccountId::fromString($command->accountId);
        $account = $this->repository->get($accountId)
            ?? throw new RuntimeException("Account not found: {$command->accountId}");

        $account->withdraw($command->amountCents, $command->description);

        $this->repository->save($account);
    }

    public function handleTransfer(TransferMoneyCommand $command): string
    {
        $sourceAccountId = AccountId::fromString($command->sourceAccountId);
        $targetAccountId = AccountId::fromString($command->targetAccountId);

        $sourceAccount = $this->repository->get($sourceAccountId)
            ?? throw new RuntimeException("Source account not found: {$command->sourceAccountId}");

        if (!$this->repository->exists($targetAccountId)) {
            throw new RuntimeException("Target account not found: {$command->targetAccountId}");
        }

        $transferReference = $sourceAccount->initiateTransfer($targetAccountId, $command->amountCents);

        $this->repository->save($sourceAccount);

        // In a real system, we would:
        // 1. Use a saga/process manager to complete the transfer
        // 2. Credit the target account asynchronously
        // 3. Handle failures with compensation

        return $transferReference;
    }
}
