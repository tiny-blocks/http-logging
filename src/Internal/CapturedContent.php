<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class CapturedContent
{
    private const int MAX_DEPTH = 500;

    private function __construct(
        private ?int $size,
        private string $text,
        private ?Omission $omission,
        private MediaType $mediaType
    ) {
    }

    public static function from(int $ceiling, MessageInterface $message): CapturedContent
    {
        $stream = $message->getBody();
        $mediaType = MediaType::of(message: $message);
        $omission = Omission::tryFromStream(stream: $stream, ceiling: $ceiling, mediaType: $mediaType);
        $text = is_null($omission) ? StreamPrefix::upToOneByteOver(stream: $stream, ceiling: $ceiling)->toString() : '';

        if (strlen($text) > $ceiling) {
            $text = '';
            $omission = Omission::TOO_LARGE;
        }

        return new CapturedContent(
            size: $stream->getSize(),
            text: $text,
            omission: $omission,
            mediaType: $mediaType
        );
    }

    public function fromForm(ServerRequestInterface $request): array
    {
        if ($this->omission?->isTooLarge()) {
            return [];
        }

        $fields = ParsedBody::of(request: $request)->toArray();

        if (empty($fields) && $this->mediaType->isForm()) {
            parse_str($this->text, $fields);
        }

        return $fields;
    }

    public function fromJson(): ?array
    {
        $fields = json_decode($this->text, true, self::MAX_DEPTH, JSON_BIGINT_AS_STRING);

        return is_array($fields) ? $fields : null;
    }

    public function omission(): array
    {
        return ($this->omission?->toContextWithSize(size: $this->size) ?? []);
    }
}
