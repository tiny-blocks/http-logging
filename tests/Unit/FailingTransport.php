<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Throwable;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;

final readonly class FailingTransport implements Transport
{
    public function __construct(private Throwable $failure)
    {
    }

    public function send(Request $request): Response
    {
        throw $this->failure;
    }
}
