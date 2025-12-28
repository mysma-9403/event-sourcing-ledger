<?php

declare(strict_types=1);

namespace EventSourcingLedger\Tests\Unit\Domain\Account;

use EventSourcingLedger\Domain\Account\Currency;
use EventSourcingLedger\Domain\Account\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_can_create_money(): void
    {
        $money = Money::of(10000, Currency::PLN);

        $this->assertEquals(10000, $money->cents);
        $this->assertEquals(Currency::PLN, $money->currency);
    }

    public function test_cannot_create_negative_money(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of(-100, Currency::PLN);
    }

    public function test_can_add_money(): void
    {
        $a = Money::of(10000, Currency::PLN);
        $b = Money::of(5000, Currency::PLN);

        $result = $a->add($b);

        $this->assertEquals(15000, $result->cents);
    }

    public function test_cannot_add_different_currencies(): void
    {
        $pln = Money::of(10000, Currency::PLN);
        $eur = Money::of(5000, Currency::EUR);

        $this->expectException(InvalidArgumentException::class);
        $pln->add($eur);
    }

    public function test_can_subtract_money(): void
    {
        $a = Money::of(10000, Currency::PLN);
        $b = Money::of(3000, Currency::PLN);

        $result = $a->subtract($b);

        $this->assertEquals(7000, $result->cents);
    }

    public function test_cannot_subtract_more_than_available(): void
    {
        $a = Money::of(5000, Currency::PLN);
        $b = Money::of(10000, Currency::PLN);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Insufficient funds');

        $a->subtract($b);
    }

    public function test_can_compare_money(): void
    {
        $a = Money::of(10000, Currency::PLN);
        $b = Money::of(5000, Currency::PLN);
        $c = Money::of(10000, Currency::PLN);

        $this->assertTrue($a->isGreaterThanOrEqual($b));
        $this->assertTrue($a->isGreaterThanOrEqual($c));
        $this->assertFalse($b->isGreaterThanOrEqual($a));
    }

    public function test_can_format_money(): void
    {
        $money = Money::of(123456, Currency::PLN);
        $this->assertEquals('1 234.56 PLN', $money->format());

        $euro = Money::of(100, Currency::EUR);
        $this->assertEquals('1.00 EUR', $euro->format());
    }

    public function test_zero_money(): void
    {
        $zero = Money::zero(Currency::USD);

        $this->assertEquals(0, $zero->cents);
        $this->assertEquals(Currency::USD, $zero->currency);
    }
}
