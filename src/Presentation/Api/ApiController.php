<?php

declare(strict_types=1);

namespace EventSourcingLedger\Presentation\Api;

use EventSourcingLedger\Application\Command\DepositMoneyCommand;
use EventSourcingLedger\Application\Command\OpenAccountCommand;
use EventSourcingLedger\Application\Command\TransferMoneyCommand;
use EventSourcingLedger\Application\Command\WithdrawMoneyCommand;
use EventSourcingLedger\Application\Handler\AccountCommandHandler;
use EventSourcingLedger\Application\Query\AccountQueryService;
use EventSourcingLedger\Domain\Account\InsufficientFundsException;
use EventSourcingLedger\Infrastructure\EventStore\OptimisticLockException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ApiController
{
    public function __construct(
        private AccountCommandHandler $commandHandler,
        private AccountQueryService $queryService,
    ) {}

    public function listAccounts(): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'data' => $this->queryService->getAllAccounts(),
        ]);
    }

    public function getAccount(string $accountId): JsonResponse
    {
        $account = $this->queryService->getAccount($accountId);

        if ($account === null) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Account not found',
            ], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'success' => true,
            'data' => $account,
        ]);
    }

    public function getAccountHistory(string $accountId): JsonResponse
    {
        $account = $this->queryService->getAccount($accountId);

        if ($account === null) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Account not found',
            ], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'success' => true,
            'data' => [
                'account' => $account,
                'transactions' => $this->queryService->getTransactionHistory($accountId),
            ],
        ]);
    }

    public function openAccount(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true) ?? [];

            $command = new OpenAccountCommand(
                ownerName: $data['owner_name'] ?? throw new \InvalidArgumentException('owner_name is required'),
                currency: $data['currency'] ?? 'PLN',
                initialBalanceCents: $data['initial_balance_cents'] ?? 0,
            );

            $accountId = $this->commandHandler->handleOpenAccount($command);
            $this->queryService->invalidateProjections();

            return new JsonResponse([
                'success' => true,
                'data' => [
                    'account_id' => $accountId,
                    'message' => 'Account opened successfully',
                ],
            ], Response::HTTP_CREATED);

        } catch (\InvalidArgumentException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    public function deposit(string $accountId, Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true) ?? [];

            $command = new DepositMoneyCommand(
                accountId: $accountId,
                amountCents: $data['amount_cents'] ?? throw new \InvalidArgumentException('amount_cents is required'),
                description: $data['description'] ?? 'Deposit',
            );

            $this->commandHandler->handleDeposit($command);
            $this->queryService->invalidateProjections();

            return new JsonResponse([
                'success' => true,
                'data' => [
                    'message' => 'Deposit successful',
                    'account' => $this->queryService->getAccount($accountId),
                ],
            ]);

        } catch (\InvalidArgumentException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_NOT_FOUND);
        }
    }

    public function withdraw(string $accountId, Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true) ?? [];

            $command = new WithdrawMoneyCommand(
                accountId: $accountId,
                amountCents: $data['amount_cents'] ?? throw new \InvalidArgumentException('amount_cents is required'),
                description: $data['description'] ?? 'Withdrawal',
            );

            $this->commandHandler->handleWithdraw($command);
            $this->queryService->invalidateProjections();

            return new JsonResponse([
                'success' => true,
                'data' => [
                    'message' => 'Withdrawal successful',
                    'account' => $this->queryService->getAccount($accountId),
                ],
            ]);

        } catch (\InvalidArgumentException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        } catch (InsufficientFundsException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\RuntimeException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_NOT_FOUND);
        }
    }

    public function transfer(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true) ?? [];

            $command = new TransferMoneyCommand(
                sourceAccountId: $data['source_account_id'] ?? throw new \InvalidArgumentException('source_account_id is required'),
                targetAccountId: $data['target_account_id'] ?? throw new \InvalidArgumentException('target_account_id is required'),
                amountCents: $data['amount_cents'] ?? throw new \InvalidArgumentException('amount_cents is required'),
            );

            $reference = $this->commandHandler->handleTransfer($command);
            $this->queryService->invalidateProjections();

            return new JsonResponse([
                'success' => true,
                'data' => [
                    'message' => 'Transfer initiated',
                    'transfer_reference' => $reference,
                    'source_account' => $this->queryService->getAccount($command->sourceAccountId),
                ],
            ]);

        } catch (\InvalidArgumentException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        } catch (InsufficientFundsException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (OptimisticLockException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Concurrent modification detected. Please retry.',
            ], Response::HTTP_CONFLICT);
        } catch (\RuntimeException $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage(),
            ], Response::HTTP_NOT_FOUND);
        }
    }

    public function getTotalBalances(): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'data' => $this->queryService->getTotalBalances(),
        ]);
    }
}
