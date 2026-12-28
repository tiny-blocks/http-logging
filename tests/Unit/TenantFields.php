<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;

final class TenantFields implements RequestFields
{
    private int $readings = 0;

    public function fieldsOf(ServerRequestInterface $request): array
    {
        $this->readings++;

        return ['tenant' => $request->getHeaderLine('X-Tenant')];
    }

    public function readings(): int
    {
        return $this->readings;
    }
}
