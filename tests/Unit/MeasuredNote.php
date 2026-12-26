<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use JsonSerializable;

final class MeasuredNote implements JsonSerializable
{
    private int $measurements = 0;

    public function __construct(private readonly string $text)
    {
    }

    public function measurements(): int
    {
        return $this->measurements;
    }

    public function jsonSerialize(): string
    {
        $this->measurements++;

        return $this->text;
    }
}
