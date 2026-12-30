<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use TinyBlocks\Http\Logging\Exceptions\BodyLimitOutOfRange;

final readonly class BodyLimit
{
    private const int HEAD_LIMITS = 2;
    private const int DEFAULT_BYTES = 2048;
    private const int HEAD_SPARE_BYTES = 64;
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

    public function appliedTo(array $fields): LimitedFields
    {
        return LimitedFields::within(bytes: $this->bytes, elements: $fields);
    }

    public function readCeiling(): int
    {
        return max($this->bytes, self::LEAST_CEILING_BYTES);
    }

    public function appliedToJson(JsonText $json): ?LimitedFields
    {
        $headBytes = (($this->bytes * self::HEAD_LIMITS) + self::HEAD_SPARE_BYTES);
        $head = $json->size() > $headBytes ? $json->headOf(bytes: $headBytes)->toFields() : null;
        $excerpt = LimitedFields::ofBody(size: $json->size(), bytes: $this->bytes, elements: ($head ?? []));

        if ($excerpt->isCut()) {
            return $excerpt;
        }

        $fields = $json->toFields();

        return is_null($fields)
            ? null
            : LimitedFields::ofBody(size: $json->size(), bytes: $this->bytes, elements: $fields);
    }
}
