<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class LogExchange implements Exchange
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
    ): LogExchange {
        $requestLog = $content->ofRequest(request: $request);
        $requestLog->writeTo(logger: $logger);

        return new LogExchange(
            logger: $logger,
            content: $content,
            request: $requestLog,
            stopwatch: Stopwatch::start(clock: $clock)
        );
    }

    public function complete(ResponseInterface $response): void
    {
        $this->content->ofResponse(
            shared: $this->request->shared(),
            elapsed: $this->stopwatch->elapsed(),
            response: $response
        )->writeTo(logger: $this->logger);
    }
}
