<?php

declare(strict_types=1);

namespace EventSourcingLedger\Tests\Unit\Domain\Account;

use EventSourcingLedger\Domain\Account\Account;
use EventSourcingLedger\Domain\Account\AccountId;
use EventSourcingLedger\Domain\Account\Currency;
use EventSourcingLedger\Domain\Account\InsufficientFundsException;
use EventSourcingLedger\Domain\Event\AccountOpenedEvent;
use EventSourcingLedger\Domain\Event\MoneyDepositedEvent;
use EventSourcingLedger\Domain\Event\MoneyWithdrawnEvent;
use EventSourcingLedger\Domain\Event\TransferInitiatedEvent;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    public function test_can_open_account_with_initial_balance(): void
    {
        $accountId = AccountId::generate();
        $account = Account::open($accountId, 'Jan Kowalski', Currency::PLN, 10000);

        $this->assertEquals('Jan Kowalski', $account->getOwnerName());
        $this->assertEquals(10000, $account->getBalance()->cents);
        $this->assertEquals(Currency::PLN, $account->getBalance()->currency);
        $this->assertEquals(1, $account->getVersion());
    }

    public function test_open_account_produces_account_opened_event(): void
    {
        $accountId = AccountId::generate();
        $account = Account::open($accountId, 'Jan Kowalski', Currency::PLN, 5000);

        $events = $account->pullUncommittedEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(AccountOpenedEvent::class, $events[0]);
        $this->assertEquals('Jan Kowalski', $events[0]->ownerName);
        $this->assertEquals(Currency::PLN, $events[0]->currency);
        $this->assertEquals(5000, $events[0]->initialBalanceCents);
    }

    public function test_cannot_open_account_with_empty_owner_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Account::open(AccountId::generate(), '', Currency::PLN);
    }

    public function test_can_deposit_money(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 10000);
        $account->pullUncommittedEvents(); // Clear initial events

        $account->deposit(5000, 'Salary');

        $this->assertEquals(15000, $account->getBalance()->cents);
        $this->assertEquals(2, $account->getVersion());

        $events = $account->pullUncommittedEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MoneyDepositedEvent::class, $events[0]);
        $this->assertEquals(5000, $events[0]->amountCents);
        $this->assertEquals('Salary', $events[0]->description);
    }

    public function test_cannot_deposit_zero_or_negative_amount(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 10000);

        $this->expectException(InvalidArgumentException::class);
        $account->deposit(0);
    }

    public function test_can_withdraw_money(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 10000);
        $account->pullUncommittedEvents();

        $account->withdraw(3000, 'ATM withdrawal');

        $this->assertEquals(7000, $account->getBalance()->cents);

        $events = $account->pullUncommittedEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MoneyWithdrawnEvent::class, $events[0]);
        $this->assertEquals(3000, $events[0]->amountCents);
    }

    public function test_cannot_withdraw_more_than_balance(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 10000);

        $this->expectException(InsufficientFundsException::class);
        $account->withdraw(15000);
    }

    public function test_can_initiate_transfer(): void
    {
        $sourceId = AccountId::generate();
        $targetId = AccountId::generate();

        $account = Account::open($sourceId, 'Jan Kowalski', Currency::PLN, 10000);
        $account->pullUncommittedEvents();

        $reference = $account->initiateTransfer($targetId, 5000);

        $this->assertStringStartsWith('TRF-', $reference);
        $this->assertEquals(5000, $account->getBalance()->cents);

        $events = $account->pullUncommittedEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(TransferInitiatedEvent::class, $events[0]);
        $this->assertEquals(5000, $events[0]->amountCents);
        $this->assertEquals($reference, $events[0]->transferReference);
    }

    public function test_cannot_transfer_to_same_account(): void
    {
        $accountId = AccountId::generate();
        $account = Account::open($accountId, 'Jan Kowalski', Currency::PLN, 10000);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot transfer to the same account');

        $account->initiateTransfer($accountId, 5000);
    }

    public function test_cannot_transfer_more_than_balance(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 10000);

        $this->expectException(InsufficientFundsException::class);
        $account->initiateTransfer(AccountId::generate(), 15000);
    }

    public function test_can_reconstitute_account_from_events(): void
    {
        // Create account and perform operations
        $accountId = AccountId::generate();
        $original = Account::open($accountId, 'Jan Kowalski', Currency::PLN, 10000);
        $original->deposit(5000, 'Deposit');
        $original->withdraw(3000, 'Withdrawal');

        $events = $original->pullUncommittedEvents();

        // Reconstitute from events
        $reconstituted = Account::reconstitute($events);

        $this->assertEquals($original->getOwnerName(), $reconstituted->getOwnerName());
        $this->assertEquals($original->getBalance()->cents, $reconstituted->getBalance()->cents);
        $this->assertEquals($original->getVersion(), $reconstituted->getVersion());
    }

    public function test_multiple_operations_produce_correct_final_balance(): void
    {
        $account = Account::open(AccountId::generate(), 'Jan Kowalski', Currency::PLN, 100000); // 1000 PLN

        $account->deposit(50000, 'Salary');           // +500 = 1500
        $account->withdraw(20000, 'Rent');            // -200 = 1300
        $account->deposit(10000, 'Bonus');            // +100 = 1400
        $account->withdraw(5000, 'Groceries');        // -50  = 1350

        $this->assertEquals(135000, $account->getBalance()->cents);
        $this->assertEquals('1 350.00 PLN', $account->getBalance()->format());
    }
}
