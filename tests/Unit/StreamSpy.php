<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

final class StreamSpy implements StreamInterface
{
    use StreamDecoratorTrait;

    private array $requestedLengths = [];

    public function __construct(private readonly StreamInterface $stream)
    {
    }

    public function read(int $length): string
    {
        $this->requestedLengths[] = $length;

        return $this->stream->read($length);
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function getContents(): string
    {
        return $this->stream->getContents();
    }

    public function requestedLengths(): array
    {
        return $this->requestedLengths;
    }
}
