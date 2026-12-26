<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ServerRequestInterface;

final readonly class RequestTarget
{
    private function __construct(private string $uri, private string $method, private array $queryParameters)
    {
    }

    public static function of(ServerRequestInterface $request): RequestTarget
    {
        $uri = $request->getUri();
        $queryParameters = $request->getQueryParams();

        if (empty($queryParameters)) {
            parse_str($uri->getQuery(), $queryParameters);
        }

        return new RequestTarget(
            uri: $uri->withQuery('')->withFragment('')->withUserInfo('')->__toString(),
            method: $request->getMethod(),
            queryParameters: $queryParameters
        );
    }

    public function toContext(): array
    {
        $context = ['method' => $this->method, 'uri' => $this->uri];

        return empty($this->queryParameters) ? $context : [...$context, 'query_parameters' => $this->queryParameters];
    }
}
