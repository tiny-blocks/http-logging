<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final class ByteBudget
{
    private const int PROBING_ROUNDS = 8;
    private const int LEAST_ELEMENT_BYTES = 2;

    private function __construct(private int $probing, private int $remaining)
    {
    }

    public static function of(int $bytes): ByteBudget
    {
        return new ByteBudget(probing: ($bytes * self::PROBING_ROUNDS), remaining: $bytes);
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

        $leastSize = is_array($element) ? (count($element, COUNT_RECURSIVE) * self::LEAST_ELEMENT_BYTES) : 0;
        $size = $this->affords(bytes: $leastSize) ? EncodedJson::from(value: $element)->size() : $leastSize;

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
