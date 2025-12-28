<?php

declare(strict_types=1);

namespace EventSourcingLedger\Infrastructure\EventStore;

use RuntimeException;

final class OptimisticLockException extends RuntimeException
{
}
