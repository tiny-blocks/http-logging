<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Time\MonotonicClock;

enum Recording: string
{
    case NEVER = 'never';
    case ALWAYS = 'always';
    case ON_FAILURE = 'on_failure';

    public function start(
        MonotonicClock $clock,
        LoggerInterface $logger,
        EntryContent $content,
        ServerRequestInterface $request
    ): Exchange {
        return match ($this) {
            self::ON_FAILURE => FailureOnlyLogExchange::start(
                clock: $clock,
                logger: $logger,
                content: $content,
                request: $request
            ),
            default          => LogExchange::start(
                clock: $clock,
                logger: $logger,
                content: $content,
                request: $request
            )
        };
    }

    public function isNever(): bool
    {
        return $this === self::NEVER;
    }
}
