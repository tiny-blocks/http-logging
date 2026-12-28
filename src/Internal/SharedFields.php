<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class SharedFields
{
    private function __construct(private array $added, private array $target)
    {
    }

    public static function of(
        ServerRequestInterface $request,
        QueryLimit $queryLimit,
        ?RequestFields $requestFields
    ): SharedFields {
        $uri = $request->getUri()->withQuery('')->withFragment('')->withUserInfo('');

        return new SharedFields(
            added: is_null($requestFields) ? [] : AddedFields::of(
                request: $request,
                queryLimit: $queryLimit,
                requestFields: $requestFields
            )->toContext(),
            target: [
                'method' => $request->getMethod(),
                'uri'    => $uri->__toString(),
                ...LoggedQuery::of(request: $request, queryLimit: $queryLimit)->toContext()
            ]
        );
    }

    public function joinedWith(array $fields): array
    {
        return ([...$this->target, ...$fields] + $this->added);
    }
}
