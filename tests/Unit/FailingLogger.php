<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

final class FailingLogger extends AbstractLogger
{
    public function __construct(private readonly LoggerInterface $logger, private readonly string $failsOn)
    {
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($message === $this->failsOn) {
            throw new RuntimeException(message: 'No space left on device.');
        }

        $this->logger->log($level, $message, $context);
    }
}
