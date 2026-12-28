<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Log\LoggerInterface;

final readonly class LogRequest
{
    private function __construct(private LoggedBody $body, private SharedFields $shared)
    {
    }

    public static function from(LoggedBody $body, SharedFields $shared): LogRequest
    {
        return new LogRequest(body: $body, shared: $shared);
    }

    public function shared(): SharedFields
    {
        return $this->shared;
    }

    public function writeTo(LoggerInterface $logger): void
    {
        Observation::of(observe: function () use ($logger): void {
            $logger->info('request', $this->shared->joinedWith(fields: $this->body->toContext()));
        });
    }
}
