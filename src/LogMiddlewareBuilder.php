<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging;

use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Logging\Exceptions\BodyLimitOutOfRange;
use TinyBlocks\Http\Logging\Exceptions\LoggerNotConfigured;
use TinyBlocks\Http\Logging\Exceptions\QueryLimitOutOfRange;
use TinyBlocks\Http\Logging\Internal\QueryLimit;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\SystemMonotonicClock;

/**
 * Fluent builder that assembles a LogMiddleware from a logger and the options that differ from their defaults.
 *
 * <p>The methods change the builder, so each middleware needs its own {@see LogMiddleware::create()}.</p>
 */
final class LogMiddlewareBuilder
{
    private MonotonicClock $clock;
    private ?LoggerInterface $logger = null;
    private ?int $bodyLimit = null;
    private int $queryLimit = QueryLimit::DEFAULT_BYTES;

    /** @var array<string> */
    private array $ignoredPaths = [];

    private ?RequestFields $requestFields = null;

    /** @var array<string> */
    private array $failureOnlyPaths = [];

    public function __construct()
    {
        $this->clock = new SystemMonotonicClock();
    }

    /**
     * Builds a LogMiddleware from the configured options.
     *
     * @return LogMiddleware The configured middleware instance.
     * @throws LoggerNotConfigured If no logger was configured.
     * @throws BodyLimitOutOfRange If the configured body limit is negative.
     * @throws QueryLimitOutOfRange If the configured query limit is negative.
     */
    public function build(): LogMiddleware
    {
        if (is_null($this->logger)) {
            throw new LoggerNotConfigured(message: 'A Logger must be provided to build the LogMiddleware.');
        }

        $middleware = LogMiddleware::build(
            clock: $this->clock,
            logger: $this->logger,
            bodyLimit: $this->bodyLimit,
            ignoredPaths: $this->ignoredPaths,
            failureOnlyPaths: $this->failureOnlyPaths
        )->withQueryLimit(queryLimitInBytes: $this->queryLimit);

        return is_null($this->requestFields)
            ? $middleware
            : $middleware->withRequestFields(requestFields: $this->requestFields);
    }

    /**
     * Sets the monotonic clock used to measure request duration and returns the builder.
     *
     * @param MonotonicClock $clock The monotonic clock used to measure request duration.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withClock(MonotonicClock $clock): LogMiddlewareBuilder
    {
        $this->clock = $clock;
        return $this;
    }

    /**
     * Sets the PSR-3 logger used for request and response logging and returns the builder.
     *
     * @param LoggerInterface $logger The logger to use for request and response logging.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withLogger(LoggerInterface $logger): LogMiddlewareBuilder
    {
        $this->logger = $logger;
        return $this;
    }

    /**
     * Sets the largest request or response body logged whole and returns the builder.
     *
     * <p>The size of a body is the length in bytes of its JSON encoding, written the way a JSON logger writes it
     * (unescaped slashes and unescaped UTF-8). A body within the limit is logged whole. A longer body is logged as an
     * excerpt that fits within the limit, together with <code>body_truncated_from_bytes</code>, the size of the body as
     * it was received. The excerpt is the body read in document order up to the limit: it stays a JSON object or array
     * with its field names, a string cut short ends in <code>…</code> on a whole UTF-8 character, and the fields past
     * the limit are left out. Without this call the limit is 2048 bytes. A limit of zero logs the size of every body
     * and none of its content.</p>
     *
     * <p>A raw body longer than 262144 bytes, or than this limit when that is larger, is not read. The entry then has
     * <code>body_omitted</code> in place of the body.</p>
     *
     * @param int $bytes The largest body, in bytes of its JSON encoding, that is logged whole.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withBodyLimit(int $bytes): LogMiddlewareBuilder
    {
        $this->bodyLimit = $bytes;
        return $this;
    }

    /**
     * Sets the largest query logged whole and returns the builder.
     *
     * <p>The size is measured, and a longer query is cut as {@see LogMiddlewareBuilder::withBodyLimit()} does with a
     * body, together with <code>query_parameters_truncated_from_bytes</code>, the size of the whole query. Without
     * this call the limit is 2048 bytes. A limit of zero logs the size of every query and none of its content.</p>
     *
     * @param int $queryLimitInBytes The largest query, in bytes of its JSON encoding, that is logged whole.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withQueryLimit(int $queryLimitInBytes): LogMiddlewareBuilder
    {
        $this->queryLimit = $queryLimitInBytes;
        return $this;
    }

    /**
     * Sets the request paths that are never logged and returns the builder.
     *
     * <p>A request whose URI path equals one of these paths produces neither the <code>request</code> entry nor
     * the <code>response</code> entry, whatever the response status. The comparison is an exact string equality
     * with the URI path, which PSR-7 percent-encodes, so <code>/health</code> does not match
     * <code>/health/readiness</code>. Suited to health checks and other probes that carry nothing worth reading.
     * A second call replaces the paths given before.</p>
     *
     * @param string ...$paths The exact request paths that are never logged.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withIgnoredPaths(string ...$paths): LogMiddlewareBuilder
    {
        $this->ignoredPaths = $paths;
        return $this;
    }

    /**
     * Sets the source of the fields added to both entries and returns the builder.
     *
     * <p>The fields are read once, before the handler runs, and a field that an entry already has is not replaced.
     * They have a limit of their own, with the value of {@see LogMiddlewareBuilder::withQueryLimit()}. Longer fields
     * are cut to fit, and <code>request_fields_truncated_from_bytes</code> has their size. When reading them fails,
     * the entries have <code>request_fields_omitted</code> in their place.</p>
     *
     * @param RequestFields $requestFields The source of the fields added to both entries.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withRequestFields(RequestFields $requestFields): LogMiddlewareBuilder
    {
        $this->requestFields = $requestFields;
        return $this;
    }

    /**
     * Sets the request paths that are logged only when the response is an error and returns the builder.
     *
     * <p>A request whose URI path equals one of these paths produces no entry while its response is not an
     * error. When the response status is in the 4xx or 5xx range, the <code>request</code> entry and the
     * <code>response</code> entry are both written after the handler returns, with the same context as on any
     * other path. The comparison is an exact string equality with the URI path, which PSR-7 percent-encodes. A path
     * also set through {@see LogMiddlewareBuilder::withIgnoredPaths()} is never logged. A second call replaces the
     * paths given before.</p>
     *
     * @param string ...$paths The exact request paths that are logged only when the response is an error.
     * @return LogMiddlewareBuilder The builder instance for fluent configuration.
     */
    public function withFailureOnlyPaths(string ...$paths): LogMiddlewareBuilder
    {
        $this->failureOnlyPaths = $paths;
        return $this;
    }
}
