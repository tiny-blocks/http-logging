<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\MessageInterface;

final readonly class MediaType
{
    private const string FORM = '~^\s*application/x-www-form-urlencoded\s*(?:[;,]|$)~i';
    private const string READABLE = '~^\s*(?:[^;,]*[/+]json|text/plain)?\s*(?:[;,]|$)~i';

    private function __construct(private string $line)
    {
    }

    public static function of(MessageInterface $message): MediaType
    {
        return new MediaType(line: $message->getHeaderLine('Content-Type'));
    }

    public function isForm(): bool
    {
        return preg_match(self::FORM, $this->line) === 1;
    }

    public function isReadable(): bool
    {
        return preg_match(self::READABLE, $this->line) === 1 || $this->isForm();
    }
}
