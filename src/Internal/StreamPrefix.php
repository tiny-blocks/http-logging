<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\StreamInterface;

final readonly class StreamPrefix
{
    private const int CHUNK_BYTES = 8192;

    private function __construct(private string $content)
    {
    }

    public static function upToOneByteOver(StreamInterface $stream, int $ceiling): StreamPrefix
    {
        $content = StreamPosition::of(stream: $stream)->keptDuring(reading: static function () use (
            $stream,
            $ceiling
        ): string {
            $content = '';
            $stream->rewind();

            do {
                $chunk = $stream->read(min(self::CHUNK_BYTES, ($ceiling - strlen($content) + 1)));
                $content .= $chunk;
            } while ($chunk !== '' && strlen($content) <= $ceiling);

            return $content;
        });

        return new StreamPrefix(content: $content);
    }

    public function toString(): string
    {
        return $this->content;
    }
}
