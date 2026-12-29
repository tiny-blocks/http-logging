<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\StreamInterface;

final readonly class StreamText
{
    private const int CHUNK_BYTES = 8192;

    private function __construct(private string $content)
    {
    }

    /**
     * Reads the whole stream with getContents(), never with read(). The body that Slim creates from php://input keeps a
     * copy of what is read, and read() adds to the copy again when the body was read before, so the application would
     * receive its content twice.
     */
    public static function whole(StreamInterface $stream): StreamText
    {
        $content = StreamPosition::of(stream: $stream)->keptDuring(reading: static function () use ($stream): string {
            $stream->rewind();

            return $stream->getContents();
        });

        return new StreamText(content: $content);
    }

    public static function upToOneByteOver(StreamInterface $stream, int $ceiling): StreamText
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

        return new StreamText(content: $content);
    }

    public function toString(): string
    {
        return $this->content;
    }
}
