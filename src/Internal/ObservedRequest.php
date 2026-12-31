<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Exceptions\HttpFailure;
use TinyBlocks\Time\MonotonicClock;

final readonly class ObservedRequest
{
    private function __construct(private Observation $outgoing)
    {
    }

    public static function start(MonotonicClock $clock, LoggerInterface $logger, Request $request): ObservedRequest
    {
        return new ObservedRequest(outgoing: Observation::of(
            observe: static fn(): OutgoingRequest => OutgoingRequest::start(
                clock: $clock,
                logger: $logger,
                request: $request
            )
        ));
    }

    public function fail(HttpFailure $exception): void
    {
        $this->outgoing->then(next: static function (OutgoingRequest $outgoing) use ($exception): void {
            $outgoing->fail(exception: $exception);
        });
    }

    public function complete(Response $response): void
    {
        $this->outgoing->then(next: static function (OutgoingRequest $outgoing) use ($response): void {
            $outgoing->complete(response: $response);
        });
    }
}
