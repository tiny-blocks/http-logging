<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class JsonText
{
    private const int FLAGS = (JSON_BIGINT_AS_STRING | JSON_INVALID_UTF8_SUBSTITUTE);
    private const int MAX_DEPTH = 500;

    private function __construct(private string $text)
    {
    }

    public static function from(string $text): JsonText
    {
        return new JsonText(text: $text);
    }

    public function size(): int
    {
        return strlen($this->text);
    }

    public function headOf(int $bytes): JsonText
    {
        return new JsonText(text: JsonHead::of(text: $this->text, bytes: $bytes)->toString());
    }

    public function toFields(): ?array
    {
        $fields = json_decode($this->text, true, self::MAX_DEPTH, self::FLAGS);

        return is_array($fields) ? $fields : null;
    }
}
