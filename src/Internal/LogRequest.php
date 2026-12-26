<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

final readonly class LogRequest
{
    private function __construct(private LoggedBody $body, private RequestTarget $target)
    {
    }

    public static function from(ServerRequestInterface $request, BodyLimit $bodyLimit): LogRequest
    {
        return new LogRequest(
            body: LoggedBody::ofRequest(request: $request, bodyLimit: $bodyLimit),
            target: RequestTarget::of(request: $request)
        );
    }

    public function target(): RequestTarget
    {
        return $this->target;
    }

    public function writeTo(LoggerInterface $logger): void
    {
        Observation::of(observe: function () use ($logger): void {
            $logger->info('request', [...$this->target->toContext(), ...$this->body->toContext()]);
        });
    }
}
