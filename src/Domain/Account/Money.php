<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Account;

use InvalidArgumentException;

final readonly class Money
{
    private function __construct(
        public int $cents,
        public Currency $currency,
    ) {
        if ($cents < 0) {
            throw new InvalidArgumentException('Money amount cannot be negative');
        }
    }

    public static function of(int $cents, Currency $currency): self
    {
        return new self($cents, $currency);
    }

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->cents + $other->cents, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        if ($this->cents < $other->cents) {
            throw new InvalidArgumentException('Insufficient funds');
        }

        return new self($this->cents - $other->cents, $this->currency);
    }

    public function isGreaterThanOrEqual(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->cents >= $other->cents;
    }

    public function format(): string
    {
        $amount = number_format($this->cents / 100, 2, '.', ' ');
        return "{$amount} {$this->currency->value}";
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Cannot operate on different currencies: {$this->currency->value} vs {$other->currency->value}"
            );
        }
    }
}
