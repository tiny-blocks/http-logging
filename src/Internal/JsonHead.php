<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class JsonHead
{
    private const array CLOSERS = ['{' => '}', '[' => ']'];
    private const string PUNCTUATION = '~"(?:[^"\\\\]++|\\\\.)*+(?:"|\\\\?\z)(*SKIP)(*FAIL)|[\[\]{},]~s';

    private function __construct(private string $json)
    {
    }

    public static function of(string $text, int $bytes): JsonHead
    {
        $cut = null;
        $open = [];
        $pending = [];
        $head = substr($text, 0, $bytes);
        preg_match_all(self::PUNCTUATION, $head, $marks, PREG_OFFSET_CAPTURE);

        foreach ($marks[0] as [$mark, $offset]) {
            if (isset(self::CLOSERS[$mark])) {
                $open[] = self::CLOSERS[$mark];
                $cut = ($offset + 1);
                $pending = $open;
                continue;
            }

            if ($mark === ',') {
                $cut = $offset;
                $pending = $open;
                continue;
            }

            array_pop($open);
        }

        $template = '%s%s';

        return new JsonHead(json: sprintf($template, substr($head, 0, $cut), implode('', array_reverse($pending))));
    }

    public function toString(): string
    {
        return $this->json;
    }
}
