<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Code;

enum Severity: string
{
    case INFO = 'info';
    case ERROR = 'error';
    case WARNING = 'warning';

    public static function ofStatus(int $statusCode): Severity
    {
        return match (true) {
            !Code::isErrorCode(code: $statusCode)            => self::INFO,
            $statusCode < Code::INTERNAL_SERVER_ERROR->value => self::WARNING,
            default                                          => self::ERROR
        };
    }

    public function write(LoggerInterface $logger, array $context, string $message): void
    {
        match ($this) {
            self::INFO    => $logger->info($message, $context),
            self::ERROR   => $logger->error($message, $context),
            self::WARNING => $logger->warning($message, $context)
        };
    }
}
