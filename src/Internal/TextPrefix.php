<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class TextPrefix
{
    private const int CONTINUATION_BITS = 0x80;
    private const int LEADING_BITS_MASK = 0xC0;

    private function __construct(private string $text)
    {
    }

    public static function upTo(string $text, int $bytes): TextPrefix
    {
        if (strlen($text) <= $bytes) {
            return new TextPrefix(text: $text);
        }

        while ($bytes > 0 && (ord($text[$bytes]) & self::LEADING_BITS_MASK) === self::CONTINUATION_BITS) {
            $bytes--;
        }

        return new TextPrefix(text: substr($text, 0, $bytes));
    }

    public function toString(): string
    {
        return $this->text;
    }
}
