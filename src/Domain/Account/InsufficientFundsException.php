<?php

declare(strict_types=1);

namespace EventSourcingLedger\Domain\Account;

use DomainException;

final class InsufficientFundsException extends DomainException
{
}
