<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\StreamInterface;

enum Omission: string
{
    case TOO_LARGE = 'too_large';
    case UNREADABLE = 'unreadable';
    case CONTENT_TYPE = 'content_type';
    case NOT_SEEKABLE = 'not_seekable';

    public static function tryFromStream(StreamInterface $stream, int $ceiling, MediaType $mediaType): ?Omission
    {
        $size = $stream->getSize();

        return match (true) {
            !$stream->isSeekable()    => self::NOT_SEEKABLE,
            $size === 0               => null,
            !$mediaType->isReadable() => self::CONTENT_TYPE,
            $size > $ceiling          => self::TOO_LARGE,
            default                   => null
        };
    }

    public function toContext(): array
    {
        return ['body_omitted' => $this->value];
    }

    public function isTooLarge(): bool
    {
        return $this === Omission::TOO_LARGE;
    }

    public function toContextWithSize(?int $size): array
    {
        return empty($size) ? $this->toContext() : [...$this->toContext(), 'body_bytes' => $size];
    }
}
