<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class Remnant
{
    private const int ELLIPSIS_BYTES = 5;
    private const string INCOMPLETE_ESCAPE = '~(?<!\\\\)(?:\\\\\\\\)*+\K\\\\(?:u[\da-f]{0,3})?$~D';

    private function __construct(private array $elements)
    {
    }

    public static function of(int|string $key, ByteBudget $budget, mixed $element): Remnant
    {
        if (is_array($element) && $budget->affords(bytes: Excerpt::BRACKETS_BYTES)) {
            return new Remnant(elements: [
                $key => Excerpt::within(budget: $budget, elements: $element)->toArray()
            ]);
        }

        $available = $budget->exhaust();

        if (!is_string($element) || $available < self::ELLIPSIS_BYTES) {
            return new Remnant(elements: []);
        }

        $bytes = ($available - self::ELLIPSIS_BYTES);
        $prefix = TextPrefix::upTo(text: $element, bytes: $bytes)->toString();
        $text = EncodedJson::from(value: $prefix)->textWithin(bytes: $bytes);
        $template = '"%s…"';

        return new Remnant(elements: [
            $key => json_decode(sprintf($template, preg_replace(self::INCOMPLETE_ESCAPE, '', $text)))
        ]);
    }

    public function toArray(): array
    {
        return $this->elements;
    }
}
