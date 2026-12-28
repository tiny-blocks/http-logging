<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;

final readonly class RenamedParameterTransport implements Transport
{
    public function __construct(private Response $response)
    {
    }

    public function send(Request $outgoing): Response
    {
        return $this->response;
    }
}
