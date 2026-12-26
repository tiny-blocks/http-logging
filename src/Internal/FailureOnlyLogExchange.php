<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class FailureOnlyLogExchange
{
    private function __construct(
        private LoggerInterface $logger,
        private LogRequest $request,
        private BodyLimit $bodyLimit,
        private Stopwatch $stopwatch
    ) {
    }

    public static function start(
        MonotonicClock $clock,
        LoggerInterface $logger,
        ServerRequestInterface $request,
        BodyLimit $bodyLimit
    ): FailureOnlyLogExchange {
        return new FailureOnlyLogExchange(
            logger: $logger,
            request: LogRequest::from(request: $request, bodyLimit: $bodyLimit),
            bodyLimit: $bodyLimit,
            stopwatch: Stopwatch::start(clock: $clock)
        );
    }

    public function complete(ResponseInterface $response): void
    {
        if (!Code::isErrorCode(code: $response->getStatusCode())) {
            return;
        }

        $elapsed = $this->stopwatch->elapsed();
        $this->request->writeTo(logger: $this->logger);

        LogResponse::from(
            target: $this->request->target(),
            elapsed: $elapsed,
            response: $response,
            bodyLimit: $this->bodyLimit
        )->writeTo(logger: $this->logger);
    }
}
