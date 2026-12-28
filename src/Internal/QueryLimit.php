<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use TinyBlocks\Http\Logging\Exceptions\QueryLimitOutOfRange;

final readonly class QueryLimit
{
    public const int DEFAULT_BYTES = 2048;

    private function __construct(private int $bytes)
    {
    }

    public static function from(int $bytes): QueryLimit
    {
        if ($bytes < 0) {
            $template = 'Query limit must be zero or more bytes, got %d.';

            throw new QueryLimitOutOfRange(message: sprintf($template, $bytes));
        }

        return new QueryLimit(bytes: $bytes);
    }

    public function appliedTo(array $fields): LimitedFields
    {
        return LimitedFields::within(bytes: $this->bytes, elements: $fields);
    }
}
