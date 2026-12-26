<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Closure;
use Psr\Http\Message\StreamInterface;

final readonly class StreamPosition
{
    private function __construct(private int $offset, private StreamInterface $stream)
    {
    }

    public static function of(StreamInterface $stream): StreamPosition
    {
        return new StreamPosition(offset: $stream->tell(), stream: $stream);
    }

    /**
     * @template TReading
     * @param Closure(): TReading $reading
     * @return TReading
     */
    public function keptDuring(Closure $reading): mixed
    {
        try {
            return $reading();
        } finally {
            $this->stream->seek($this->offset);
        }
    }
}
