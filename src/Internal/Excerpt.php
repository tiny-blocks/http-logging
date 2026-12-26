<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class Excerpt
{
    public const int BRACKETS_BYTES = 2;

    private function __construct(private array $elements)
    {
    }

    public static function within(ByteBudget $budget, array $elements): Excerpt
    {
        $kept = [];
        $notation = Notation::of(elements: $elements);
        $budget->charge(bytes: self::BRACKETS_BYTES);

        foreach ($elements as $key => $element) {
            $budget->charge(bytes: $notation->framingOf(key: $key, preceding: count($kept)));

            $kept += $budget->spendWhole(element: $element)
                ? [$key => $element]
                : Remnant::of(key: $key, budget: $budget, element: $element)->toArray();

            if ($budget->isExhausted()) {
                break;
            }
        }

        return new Excerpt(elements: $kept);
    }

    public function toArray(): array
    {
        return $this->elements;
    }
}
