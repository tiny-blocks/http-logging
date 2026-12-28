<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class LimitedFields
{
    private function __construct(private array $elements, private ?int $sizeBeforeCut)
    {
    }

    public static function within(int $bytes, array $elements): LimitedFields
    {
        if (empty($elements)) {
            return new LimitedFields(elements: [], sizeBeforeCut: null);
        }

        $fields = EncodableFields::from(elements: $elements);
        $size = $fields->size();

        if ($size <= $bytes) {
            return new LimitedFields(elements: $fields->toArray(), sizeBeforeCut: null);
        }

        $excerpt = Excerpt::within(budget: ByteBudget::of(bytes: $bytes), elements: $fields->toArray());

        return new LimitedFields(elements: $excerpt->toArray(), sizeBeforeCut: $size);
    }

    public function toArray(): array
    {
        return $this->elements;
    }

    public function toContext(string $name): array
    {
        return empty($this->elements)
            ? $this->sizeWhenCut(name: $name)
            : [$name => $this->elements, ...$this->sizeWhenCut(name: $name)];
    }

    public function sizeWhenCut(string $name): array
    {
        $template = '%s_truncated_from_bytes';

        return is_null($this->sizeBeforeCut) ? [] : [sprintf($template, $name) => $this->sizeBeforeCut];
    }
}
