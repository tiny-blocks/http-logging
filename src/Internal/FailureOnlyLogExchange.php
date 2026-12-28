<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class FailureOnlyLogExchange implements Exchange
{
    private function __construct(
        private LoggerInterface $logger,
        private EntryContent $content,
        private LogRequest $request,
        private Stopwatch $stopwatch
    ) {
    }

    public static function start(
        MonotonicClock $clock,
        LoggerInterface $logger,
        EntryContent $content,
        ServerRequestInterface $request
    ): FailureOnlyLogExchange {
        return new FailureOnlyLogExchange(
            logger: $logger,
            content: $content,
            request: $content->ofRequest(request: $request),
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

        $this->content->ofResponse(
            shared: $this->request->shared(),
            elapsed: $elapsed,
            response: $response
        )->writeTo(logger: $this->logger);
    }
}
