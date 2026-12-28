<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class EncodedJson
{
    private const int FLAGS = (
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
    );

    private function __construct(private string $json)
    {
    }

    public static function from(mixed $value): EncodedJson
    {
        return new EncodedJson(json: json_encode($value, self::FLAGS));
    }

    public function size(): int
    {
        return strlen($this->json);
    }

    public function textWithin(int $bytes): string
    {
        return TextPrefix::upTo(text: substr($this->json, 1, -1), bytes: $bytes)->toString();
    }
}
