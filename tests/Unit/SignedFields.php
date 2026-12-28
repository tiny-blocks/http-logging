<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class SignedFields implements RequestFields
{
    public function fieldsOf(ServerRequestInterface $signedRequest): array
    {
        return ['signature' => hash('crc32b', $signedRequest->getBody()->getContents())];
    }
}
