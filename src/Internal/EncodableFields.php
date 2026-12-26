<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class EncodableFields
{
    private function __construct(private int $size, private array $elements)
    {
    }

    public static function from(array $elements): EncodableFields
    {
        $size = EncodedJson::from(value: $elements)->size();

        if (json_last_error() === JSON_ERROR_NONE) {
            return new EncodableFields(size: $size, elements: $elements);
        }

        array_walk_recursive($elements, static function (mixed &$element): void {
            $element = (is_float($element) && !is_finite($element)) ? var_export($element, true) : $element;
        });

        return new EncodableFields(size: EncodedJson::from(value: $elements)->size(), elements: $elements);
    }

    public function size(): int
    {
        return $this->size;
    }

    public function toArray(): array
    {
        return $this->elements;
    }
}
