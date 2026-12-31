<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\CorrelationId\CorrelatedLogger;
use TinyBlocks\Http\CorrelationId\CorrelationId;
use TinyBlocks\Http\CorrelationId\CorrelationIdMiddleware;
use TinyBlocks\Time\MonotonicClock;

final readonly class ObservedExchange implements Exchange
{
    private function __construct(private Observation $exchange)
    {
    }

    public static function start(
        MonotonicClock $clock,
        LoggerInterface $logger,
        EntryContent $content,
        ServerRequestInterface $request,
        Recording $recording
    ): ObservedExchange {
        $correlationId = $request->getAttribute(CorrelationIdMiddleware::ATTRIBUTE_NAME);
        $entryLogger = $correlationId instanceof CorrelationId
            ? CorrelatedLogger::from(logger: $logger, correlationId: $correlationId)
            : $logger;

        return new ObservedExchange(exchange: Observation::of(observe: static fn(): Exchange => $recording->start(
            clock: $clock,
            logger: $entryLogger,
            content: $content,
            request: $request
        )));
    }

    public function complete(ResponseInterface $response): void
    {
        $this->exchange->then(next: static function (Exchange $exchange) use ($response): void {
            $exchange->complete(response: $response);
        });
    }
}
