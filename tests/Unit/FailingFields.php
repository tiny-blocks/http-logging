<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class FailingFields implements RequestFields
{
    public function fieldsOf(ServerRequestInterface $request): array
    {
        throw new RuntimeException(message: 'Tenant is not known.');
    }
}
