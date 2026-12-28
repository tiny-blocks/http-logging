<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Log\LoggerInterface;
use TinyBlocks\Time\Elapsed;

final readonly class LogResponse
{
    private function __construct(
        private LoggedBody $body,
        private SharedFields $shared,
        private Elapsed $elapsed,
        private int $statusCode
    ) {
    }

    public static function from(
        LoggedBody $body,
        SharedFields $shared,
        Elapsed $elapsed,
        int $statusCode
    ): LogResponse {
        return new LogResponse(
            body: $body,
            shared: $shared,
            elapsed: $elapsed,
            statusCode: $statusCode
        );
    }

    public function writeTo(LoggerInterface $logger): void
    {
        Severity::ofStatus(statusCode: $this->statusCode)->write(
            logger: $logger,
            context: $this->shared->joinedWith(fields: [
                'status_code' => $this->statusCode,
                'duration_ms' => $this->elapsed->toMilliseconds(),
                ...$this->body->toContext()
            ]),
            message: 'response'
        );
    }
}
