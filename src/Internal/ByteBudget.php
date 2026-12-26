<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final class ByteBudget
{
    private function __construct(private int $probing, private int $remaining)
    {
    }

    public static function of(int $bytes): ByteBudget
    {
        return new ByteBudget(probing: $bytes, remaining: $bytes);
    }

    public function charge(int $bytes): void
    {
        $this->remaining -= $bytes;
    }

    public function affords(int $bytes): bool
    {
        return $this->remaining >= $bytes;
    }

    public function exhaust(): int
    {
        $remaining = $this->remaining;
        $this->charge(bytes: $remaining);

        return $remaining;
    }

    public function spendWhole(mixed $element): bool
    {
        if (is_array($element) && $this->probing <= 0) {
            return false;
        }

        $size = EncodedJson::from(value: $element)->size();

        if ($this->affords(bytes: $size)) {
            $this->charge(bytes: $size);

            return true;
        }

        $this->probing -= $size;

        return false;
    }

    public function isExhausted(): bool
    {
        return $this->remaining <= 0;
    }
}
