<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging;

use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Logging\Internal\Observation;
use TinyBlocks\Http\Logging\Internal\OutgoingRequest;
use TinyBlocks\Time\MonotonicClock;

/**
 * Transport that logs each request sent by the HTTP client, with the status or the failure, and the duration.
 *
 * <p>It only observes the transport it decorates. The response and the exception go through untouched, and a failure of
 * the logging itself is never raised and loses only its entry. The body is never read, so the duration of a streamed
 * response ends at its headers.</p>
 *
 * <p>The entry has the host and the path of the URL, and never its user, password, or query, nor any header or body. A
 * failure is logged with the class and the message of the {@see HttpException}, and never with its previous exception,
 * whose message can have the complete URL. Any other exception goes through with no entry. The attempts of a client
 * that retries are one entry.</p>
 */
final readonly class LoggingTransport implements Transport
{
    private function __construct(
        private MonotonicClock $clock,
        private LoggerInterface $logger,
        private Transport $transport
    ) {
    }

    /**
     * Creates a LoggingTransport from a monotonic clock, a logger, and the transport that sends the requests.
     *
     * @param MonotonicClock $clock The monotonic clock used to measure the duration of each request.
     * @param LoggerInterface $logger The logger that receives one entry for each request.
     * @param Transport $transport The transport that sends the requests.
     * @return LoggingTransport The created instance.
     */
    public static function from(MonotonicClock $clock, LoggerInterface $logger, Transport $transport): LoggingTransport
    {
        return new LoggingTransport(clock: $clock, logger: $logger, transport: $transport);
    }

    public function send(Request $request): Response
    {
        $outgoing = Observation::of(observe: fn(): OutgoingRequest => OutgoingRequest::start(
            clock: $this->clock,
            logger: $this->logger,
            request: $request
        ));

        try {
            $response = $this->transport->send($request);
        } catch (HttpException $exception) {
            $outgoing->then(next: static function (OutgoingRequest $outgoing) use ($exception): void {
                $outgoing->fail(exception: $exception);
            });

            throw $exception;
        }

        $outgoing->then(next: static function (OutgoingRequest $outgoing) use ($response): void {
            $outgoing->complete(response: $response);
        });

        return $response;
    }
}
