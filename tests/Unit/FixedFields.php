<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class FixedFields implements RequestFields
{
    public function __construct(private array $fields)
    {
    }

    public function fieldsOf(ServerRequestInterface $request): array
    {
        return $this->fields;
    }
}
