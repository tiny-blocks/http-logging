<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Logging\RequestFields;
use TinyBlocks\Time\Elapsed;

final readonly class EntryContent
{
    private function __construct(
        private BodyLimit $bodyLimit,
        private QueryLimit $queryLimit,
        private ?RequestFields $requestFields
    ) {
    }

    public static function limitedTo(BodyLimit $bodyLimit): EntryContent
    {
        return new EntryContent(
            bodyLimit: $bodyLimit,
            queryLimit: QueryLimit::from(bytes: QueryLimit::DEFAULT_BYTES),
            requestFields: null
        );
    }

    public function ofRequest(ServerRequestInterface $request): LogRequest
    {
        return LogRequest::from(
            body: LoggedBody::ofRequest(request: $request, bodyLimit: $this->bodyLimit),
            shared: SharedFields::of(
                request: $request,
                queryLimit: $this->queryLimit,
                requestFields: $this->requestFields
            )
        );
    }

    public function ofResponse(SharedFields $shared, Elapsed $elapsed, ResponseInterface $response): LogResponse
    {
        return LogResponse::from(
            body: LoggedBody::ofResponse(response: $response, bodyLimit: $this->bodyLimit),
            shared: $shared,
            elapsed: $elapsed,
            statusCode: $response->getStatusCode()
        );
    }

    public function withQueryLimit(QueryLimit $queryLimit): EntryContent
    {
        return new EntryContent(
            bodyLimit: $this->bodyLimit,
            queryLimit: $queryLimit,
            requestFields: $this->requestFields
        );
    }

    public function withRequestFields(RequestFields $requestFields): EntryContent
    {
        return new EntryContent(
            bodyLimit: $this->bodyLimit,
            queryLimit: $this->queryLimit,
            requestFields: $requestFields
        );
    }
}
