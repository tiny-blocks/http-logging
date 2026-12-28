<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Closure;
use Psr\Http\Message\StreamInterface;

final readonly class StreamPosition
{
    private function __construct(private ?int $offset, private StreamInterface $stream)
    {
    }

    public static function of(StreamInterface $stream): StreamPosition
    {
        return new StreamPosition(offset: $stream->isSeekable() ? $stream->tell() : null, stream: $stream);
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
            if (!is_null($this->offset)) {
                $this->stream->seek($this->offset);
            }
        }
    }
}
