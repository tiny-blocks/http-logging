<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class OutgoingRequest
{
    private const string MESSAGE = 'outgoing_request';

    private function __construct(private LoggerInterface $logger, private array $target, private Stopwatch $stopwatch)
    {
    }

    public static function start(MonotonicClock $clock, LoggerInterface $logger, Request $request): OutgoingRequest
    {
        $url = parse_url($request->url());

        return new OutgoingRequest(
            logger: $logger,
            target: [
                'method' => $request->method()->value,
                'host'   => ($url['host'] ?? ''),
                'path'   => ($url['path'] ?? '')
            ],
            stopwatch: Stopwatch::start(clock: $clock)
        );
    }

    public function fail(HttpException $exception): void
    {
        Severity::ERROR->write(
            logger: $this->logger,
            context: [
                ...$this->target,
                'duration_ms' => $this->stopwatch->elapsed()->toMilliseconds(),
                'message'     => $exception->getMessage(),
                'exception'   => get_debug_type($exception)
            ],
            message: self::MESSAGE
        );
    }

    public function complete(Response $response): void
    {
        $statusCode = $response->statusCode();

        Severity::ofStatus(statusCode: $statusCode)->write(
            logger: $this->logger,
            context: [
                ...$this->target,
                'status_code' => $statusCode,
                'duration_ms' => $this->stopwatch->elapsed()->toMilliseconds()
            ],
            message: self::MESSAGE
        );
    }
}
