<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use RuntimeException;
use TinyBlocks\Time\MonotonicClock;

final class FailingClock implements MonotonicClock
{
    public function __construct(private int $readingsLeft)
    {
    }

    public function nanoseconds(): int
    {
        if ($this->readingsLeft === 0) {
            throw new RuntimeException(message: 'Clock is not available.');
        }

        $this->readingsLeft--;

        return 0;
    }
}
