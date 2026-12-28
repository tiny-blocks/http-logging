<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;

final readonly class LoggedQuery
{
    private const string NAME = 'query_parameters';

    private function __construct(private array $context)
    {
    }

    public static function of(ServerRequestInterface $request, QueryLimit $queryLimit): LoggedQuery
    {
        $context = Observation::of(observe: static function () use ($request, $queryLimit): array {
            $parameters = @$request->getQueryParams();

            if (empty($parameters)) {
                @parse_str($request->getUri()->getQuery(), $parameters);
            }

            return $queryLimit->appliedTo(fields: $parameters)->toContext(name: self::NAME);
        })->outcomeOr(fallback: Omission::UNREADABLE->toContext(name: self::NAME));

        return new LoggedQuery(context: $context);
    }

    public function toContext(): array
    {
        return $this->context;
    }
}
