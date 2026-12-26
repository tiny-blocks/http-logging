<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use DomainException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class FailingHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new DomainException(message: 'Order is already paid.');
    }
}
