<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ScriptedClient implements ClientInterface
{
    private int $answered = 0;

    public function __construct(private readonly ResponseInterface $first, private readonly ResponseInterface $second)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return $this->answered++ === 0 ? $this->first : $this->second;
    }
}
