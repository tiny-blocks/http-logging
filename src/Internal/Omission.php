<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\StreamInterface;

enum Omission: string
{
    case NO_FIELDS = 'no_fields';
    case TOO_LARGE = 'too_large';
    case UNREADABLE = 'unreadable';
    case CONTENT_TYPE = 'content_type';
    case NOT_SEEKABLE = 'not_seekable';

    public static function tryFromStream(
        ?int $size,
        StreamInterface $stream,
        int $ceiling,
        MediaType $mediaType
    ): ?Omission {
        return match (true) {
            !$stream->isSeekable()    => self::NOT_SEEKABLE,
            $size === 0               => null,
            !$mediaType->isReadable() => self::CONTENT_TYPE,
            $size > $ceiling          => self::TOO_LARGE,
            default                   => null
        };
    }

    public function toContext(string $name): array
    {
        $template = '%s_omitted';

        return [sprintf($template, $name) => $this->value];
    }

    public function isTooLarge(): bool
    {
        return $this === Omission::TOO_LARGE;
    }

    public function toContextWithSize(string $name, ?int $size): array
    {
        $template = '%s_bytes';

        return empty($size)
            ? $this->toContext(name: $name)
            : [...$this->toContext(name: $name), sprintf($template, $name) => $size];
    }
}
