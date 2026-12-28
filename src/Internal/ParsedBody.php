<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;

final readonly class ParsedBody
{
    private function __construct(private array $fields)
    {
    }

    public static function of(ServerRequestInterface $request): ParsedBody
    {
        $stream = $request->getBody();
        $parsedBody = ($stream->isSeekable() || $stream->eof())
            ? StreamPosition::of(stream: $stream)
                ->keptDuring(reading: static fn(): array|object|null => $request->getParsedBody())
            : null;

        return new ParsedBody(fields: is_array($parsedBody) ? $parsedBody : []);
    }

    public function toArray(): array
    {
        return $this->fields;
    }
}
