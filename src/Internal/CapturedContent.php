<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Closure;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

final readonly class CapturedContent
{
    private const int MAX_DEPTH = 500;
    private const int JSON_FLAGS = (JSON_BIGINT_AS_STRING | JSON_INVALID_UTF8_SUBSTITUTE);

    private function __construct(
        private ?int $size,
        private string $text,
        private ?Omission $omission,
        private MediaType $mediaType
    ) {
    }

    /**
     * @param Closure(StreamInterface): StreamText $reading
     */
    private static function from(
        ?int $size,
        int $ceiling,
        MessageInterface $message,
        Closure $reading
    ): CapturedContent {
        $stream = $message->getBody();
        $mediaType = MediaType::of(message: $message);
        $omission = Omission::tryFromStream(size: $size, stream: $stream, ceiling: $ceiling, mediaType: $mediaType);
        $text = is_null($omission) ? $reading($stream)->toString() : '';

        if (strlen($text) > $ceiling) {
            $text = '';
            $omission = Omission::TOO_LARGE;
        }

        return new CapturedContent(size: $size, text: $text, omission: $omission, mediaType: $mediaType);
    }

    public static function fromRequest(int $ceiling, ServerRequestInterface $request): CapturedContent
    {
        $length = filter_var($request->getHeaderLine('Content-Length'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

        return self::from(
            size: ($request->getBody()->getSize() ?? $length),
            ceiling: $ceiling,
            message: $request,
            reading: static fn(StreamInterface $stream): StreamText => StreamText::whole(stream: $stream)
        );
    }

    public static function fromResponse(int $ceiling, ResponseInterface $response): CapturedContent
    {
        return self::from(
            size: $response->getBody()->getSize(),
            ceiling: $ceiling,
            message: $response,
            reading: static fn(StreamInterface $stream): StreamText => StreamText::upToOneByteOver(
                stream: $stream,
                ceiling: $ceiling
            )
        );
    }

    public function fromForm(ServerRequestInterface $request): ?array
    {
        if ($this->omission?->isTooLarge()) {
            return null;
        }

        $fields = ParsedBody::of(request: $request)->toArray();

        if (empty($fields) && $this->mediaType->isForm()) {
            @parse_str(str_replace("\0", '%00', $this->text), $fields);
        }

        return empty($fields) ? null : $fields;
    }

    public function fromJson(): ?array
    {
        $fields = json_decode($this->text, true, self::MAX_DEPTH, self::JSON_FLAGS);

        return is_array($fields) ? $fields : null;
    }

    public function omissionContext(string $name): array
    {
        if (is_null($this->omission) && trim($this->text) !== '') {
            return Omission::NO_FIELDS->toContextWithSize(name: $name, size: strlen($this->text));
        }

        return ($this->omission?->toContextWithSize(name: $name, size: $this->size) ?? []);
    }
}
