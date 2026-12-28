<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class AddedFields
{
    private const string NAME = 'request_fields';

    private function __construct(private array $context)
    {
    }

    public static function of(
        ServerRequestInterface $request,
        QueryLimit $queryLimit,
        RequestFields $requestFields
    ): AddedFields {
        $context = Observation::of(observe: static function () use ($request, $queryLimit, $requestFields): array {
            $fields = $queryLimit->appliedTo(
                fields: StreamPosition::of(stream: $request->getBody())
                    ->keptDuring(reading: static fn(): array => $requestFields->fieldsOf($request))
            );

            return ($fields->sizeWhenCut(name: self::NAME) + $fields->toArray());
        })->outcomeOr(fallback: Omission::UNREADABLE->toContext(name: self::NAME));

        return new AddedFields(context: $context);
    }

    public function toContext(): array
    {
        return $this->context;
    }
}
