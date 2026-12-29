<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class LoggedBody
{
    private const string NAME = 'body';

    private function __construct(private array $context)
    {
    }

    public static function ofRequest(ServerRequestInterface $request, BodyLimit $bodyLimit): LoggedBody
    {
        $context = Observation::of(observe: static function () use ($request, $bodyLimit): array {
            $content = CapturedContent::fromRequest(ceiling: $bodyLimit->readCeiling(), request: $request);
            $fields = ($content->fromJson() ?? $content->fromForm(request: $request));

            return is_null($fields)
                ? $content->omissionContext(name: self::NAME)
                : $bodyLimit->appliedTo(fields: $fields)->toContext(name: self::NAME);
        })->outcomeOr(fallback: Omission::UNREADABLE->toContext(name: self::NAME));

        return new LoggedBody(context: $context);
    }

    public static function ofResponse(ResponseInterface $response, BodyLimit $bodyLimit): LoggedBody
    {
        $context = Observation::of(observe: static function () use ($response, $bodyLimit): array {
            $content = CapturedContent::fromResponse(ceiling: $bodyLimit->readCeiling(), response: $response);
            $fields = $content->fromJson();

            return is_null($fields)
                ? $content->omissionContext(name: self::NAME)
                : $bodyLimit->appliedTo(fields: $fields)->toContext(name: self::NAME);
        })->outcomeOr(fallback: Omission::UNREADABLE->toContext(name: self::NAME));

        return new LoggedBody(context: $context);
    }

    public function toContext(): array
    {
        return $this->context;
    }
}
