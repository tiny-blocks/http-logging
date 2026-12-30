<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\CorrelationId\CorrelatedLogger;
use TinyBlocks\Http\CorrelationId\CorrelationId;
use TinyBlocks\Http\CorrelationId\CorrelationIdMiddleware;
use TinyBlocks\Http\Logging\Exceptions\BodyLimitOutOfRange;
use TinyBlocks\Http\Logging\Exceptions\QueryLimitOutOfRange;
use TinyBlocks\Http\Logging\Internal\BodyLimit;
use TinyBlocks\Http\Logging\Internal\EntryContent;
use TinyBlocks\Http\Logging\Internal\Exchange;
use TinyBlocks\Http\Logging\Internal\Observation;
use TinyBlocks\Http\Logging\Internal\QueryLimit;
use TinyBlocks\Http\Logging\Internal\RecordedPaths;
use TinyBlocks\Time\MonotonicClock;

/**
 * PSR-15 middleware that logs each HTTP request and its response, with the status, the duration, the query, and the
 * body up to a limit, and attaches <code>correlation_id</code> to every entry when a correlation identifier is present
 * on the request.
 *
 * <p>It only observes the exchange. A failure of the logging itself is never raised and loses at most the entries of
 * that exchange, while an exception of the handler goes through untouched. The URI is logged without the user, the
 * password, and the query, which is in <code>query_parameters</code>. A query longer than its limit is cut, and
 * <code>query_parameters_truncated_from_bytes</code> has its size.</p>
 */
final readonly class LogMiddleware implements MiddlewareInterface
{
    private function __construct(
        private MonotonicClock $clock,
        private LoggerInterface $logger,
        private EntryContent $content,
        private RecordedPaths $recordedPaths
    ) {
    }

    /**
     * Builds a LogMiddleware from a monotonic clock, a logger, an optional body limit, and optional path filters.
     *
     * <p>Paths are compared by exact string equality with the request URI path, which PSR-7 percent-encodes. A path
     * present in both lists is never logged.</p>
     *
     * <p>A request or response body whose JSON encoding is longer than the body limit is logged as an excerpt that
     * fits within the limit, together with <code>body_truncated_from_bytes</code>, the size of the body as it was
     * received. The excerpt is still a JSON object or array and keeps its field names, so a logger that redacts fields
     * by name keeps redacting them.</p>
     *
     * <p>A body that is not seekable, whose declared content type is not JSON, a form, or plain text, or whose raw
     * content is longer than 262144 bytes (or than the body limit when that is larger) is not read. The entry then has
     * the reason in <code>body_omitted</code>, as it has for a body that was read and has no fields.</p>
     *
     * @param MonotonicClock $clock The monotonic clock used to measure request duration.
     * @param LoggerInterface $logger The logger to use for request and response logging.
     * @param int|null $bodyLimit The largest body, in bytes of its JSON encoding, logged whole, or null for 2048.
     * @param array<string> $ignoredPaths The request paths that are never logged.
     * @param array<string> $failureOnlyPaths The request paths that are logged only when the response is an error.
     * @return LogMiddleware The configured middleware instance.
     * @throws BodyLimitOutOfRange If the body limit is negative.
     */
    public static function build(
        MonotonicClock $clock,
        LoggerInterface $logger,
        ?int $bodyLimit = null,
        array $ignoredPaths = [],
        array $failureOnlyPaths = []
    ): LogMiddleware {
        return new LogMiddleware(
            clock: $clock,
            logger: $logger,
            content: EntryContent::limitedTo(bodyLimit: BodyLimit::from(bytes: $bodyLimit)),
            recordedPaths: RecordedPaths::ignoring(...$ignoredPaths)->withFailureOnly(...$failureOnlyPaths)
        );
    }

    /**
     * Creates a LogMiddlewareBuilder for fluent configuration.
     *
     * @return LogMiddlewareBuilder The builder instance.
     */
    public static function create(): LogMiddlewareBuilder
    {
        return new LogMiddlewareBuilder();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $recording = $this->recordedPaths->recordingOf(path: $request->getUri()->getPath());

        if ($recording->isNever()) {
            return $handler->handle($request);
        }

        $correlationId = $request->getAttribute(CorrelationIdMiddleware::ATTRIBUTE_NAME);
        $logger = $correlationId instanceof CorrelationId
            ? CorrelatedLogger::from(logger: $this->logger, correlationId: $correlationId)
            : $this->logger;

        $exchange = Observation::of(observe: fn(): Exchange => $recording->start(
            clock: $this->clock,
            logger: $logger,
            content: $this->content,
            request: $request
        ));

        $response = $handler->handle($request);

        $exchange->then(next: static function (Exchange $exchange) use ($response): void {
            $exchange->complete(response: $response);
        });

        return $response;
    }

    /**
     * Returns a copy of the LogMiddleware with the query limit replaced.
     *
     * <p>It has the rules of {@see LogMiddlewareBuilder::withQueryLimit()}.</p>
     *
     * @param int $queryLimitInBytes The largest query, in bytes of its JSON encoding, that is logged whole.
     * @return LogMiddleware A new instance with the query limit replaced.
     * @throws QueryLimitOutOfRange If the query limit is negative.
     */
    public function withQueryLimit(int $queryLimitInBytes): LogMiddleware
    {
        return new LogMiddleware(
            clock: $this->clock,
            logger: $this->logger,
            content: $this->content->withQueryLimit(queryLimit: QueryLimit::from(bytes: $queryLimitInBytes)),
            recordedPaths: $this->recordedPaths
        );
    }

    /**
     * Returns a copy of the LogMiddleware with the request fields replaced.
     *
     * <p>It has the rules of {@see LogMiddlewareBuilder::withRequestFields()}.</p>
     *
     * @param RequestFields $requestFields The source of the fields added to both entries.
     * @return LogMiddleware A new instance with the request fields replaced.
     */
    public function withRequestFields(RequestFields $requestFields): LogMiddleware
    {
        return new LogMiddleware(
            clock: $this->clock,
            logger: $this->logger,
            content: $this->content->withRequestFields(requestFields: $requestFields),
            recordedPaths: $this->recordedPaths
        );
    }
}
