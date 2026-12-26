<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use TinyBlocks\Http\Logging\Exceptions\BodyLimitOutOfRange;

final readonly class BodyLimit
{
    private const int DEFAULT_BYTES = 2048;
    private const int LEAST_CEILING_BYTES = 262144;

    private function __construct(private int $bytes)
    {
    }

    public static function from(?int $bytes): BodyLimit
    {
        $limit = ($bytes ?? self::DEFAULT_BYTES);

        if ($limit < 0) {
            $template = 'Body limit must be zero or more bytes, got %d.';

            throw new BodyLimitOutOfRange(message: sprintf($template, $limit));
        }

        return new BodyLimit(bytes: $limit);
    }

    public function contextOf(array $fields): array
    {
        $body = EncodableFields::from(elements: $fields);
        $size = $body->size();

        if ($size <= $this->bytes) {
            return ['body' => $body->toArray()];
        }

        $excerpt = Excerpt::within(budget: ByteBudget::of(bytes: $this->bytes), elements: $body->toArray());

        return ['body' => $excerpt->toArray(), 'body_truncated_from_bytes' => $size];
    }

    public function readCeiling(): int
    {
        return max($this->bytes, self::LEAST_CEILING_BYTES);
    }
}
