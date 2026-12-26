<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

enum Notation: string
{
    private const int COLON_BYTES = 1;
    private const int COMMA_BYTES = 1;

    case LIST = 'list';
    case OBJECT = 'object';

    public static function of(array $elements): Notation
    {
        return array_is_list($elements) ? self::LIST : self::OBJECT;
    }

    public function framingOf(int|string $key, int $preceding): int
    {
        $separator = ($preceding === 0) ? 0 : self::COMMA_BYTES;

        return match ($this) {
            self::LIST   => $separator,
            self::OBJECT => ($separator + EncodedJson::from(value: (string)$key)->size() + self::COLON_BYTES)
        };
    }
}
