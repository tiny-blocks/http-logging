<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Time\Elapsed;

final readonly class LogResponse
{
    private function __construct(
        private LoggedBody $body,
        private RequestTarget $target,
        private Elapsed $elapsed,
        private int $statusCode
    ) {
    }

    public static function from(
        RequestTarget $target,
        Elapsed $elapsed,
        ResponseInterface $response,
        BodyLimit $bodyLimit
    ): LogResponse {
        return new LogResponse(
            body: LoggedBody::ofResponse(response: $response, bodyLimit: $bodyLimit),
            target: $target,
            elapsed: $elapsed,
            statusCode: $response->getStatusCode()
        );
    }

    public function writeTo(LoggerInterface $logger): void
    {
        $context = [
            ...$this->target->toContext(),
            'status_code' => $this->statusCode,
            'duration_ms' => $this->elapsed->toMilliseconds(),
            ...$this->body->toContext()
        ];

        match (true) {
            !Code::isErrorCode(code: $this->statusCode)            => $logger->info('response', $context),
            $this->statusCode < Code::INTERNAL_SERVER_ERROR->value => $logger->warning('response', $context),
            default                                                => $logger->error('response', $context)
        };
    }
}
