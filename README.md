# Http Logging

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-logging/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Wiring the middleware](#wiring-the-middleware)
    + [Correlated logs](#correlated-logs)
    + [Customizing the clock](#customizing-the-clock)
    + [Ignoring paths](#ignoring-paths)
    + [Logging paths only on failure](#logging-paths-only-on-failure)
    + [Limiting logged bodies](#limiting-logged-bodies)
    + [Bodies that are not captured](#bodies-that-are-not-captured)
    + [Masking sensitive fields](#masking-sensitive-fields)
* [License](#license)
* [Contributing](#contributing)

## Overview

Provides a PSR-15 middleware that records every inbound HTTP exchange. Before invoking the next handler, the middleware
logs the request method, URI, query parameters, and body. After the handler runs, it logs the same method, URI, and
query parameters with the response status code, the JSON body when present, and the elapsed duration in milliseconds.
Responses in the 5xx range are logged at `error` level, responses in the 4xx range at `warning` level, and every other
response at `info` level, so a client mistake (a wrong password, a failed validation, an unknown resource) does not
reach the alerts that watch the `error` level. Chosen paths can be left out of the log entirely, or logged only when
their response is an error, so health checks and routes called on a schedule do not bury the entries that matter. A body
longer than 2048 bytes is logged as an excerpt that fits within that limit, so a single entry stays well under the line
length a log driver accepts.

The middleware only observes the exchange. It never changes a message, never consumes a body that can be read only
once, and leaves every other body at the position it had. A failure of the logging itself, such as a logger that cannot
write, loses at most the entries of that exchange, with no error raised, and the response of the handler is still
returned. An exception raised by the handler goes through untouched, and only the `request` entry is written then. Any
HTTP method is logged, exactly as it was received.

Duration is measured through a `TinyBlocks\Time\MonotonicClock` and a `Stopwatch`, so the reading is unaffected
by wall-clock adjustments. When the request carries a correlation identifier (under the `correlationId`
attribute, as exposed by [tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id)),
every log entry produced by this middleware is automatically tagged with the `correlation_id` context key
through the `CorrelatedLogger` collaborator.

## Installation

```bash
composer require tiny-blocks/http-logging
```

## How to use

Any PSR-3 logger works. The examples write with [tiny-blocks/logger](https://github.com/tiny-blocks/logger) and use the
messages of `guzzlehttp/psr7`:

```bash
composer require tiny-blocks/logger guzzlehttp/psr7
```

### Wiring the middleware

Builds the middleware with a PSR-3 logger and processes a request through it.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# Build the middleware with the default system monotonic clock and a PSR-3 logger.
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

# Process an inbound request through the middleware.
$response = $middleware->process(
    new ServerRequest('GET', 'https://api.example.com/orders?page=2'),
    new class () implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return new Response(200, [], '{"status":"ok"}');
        }
    }
);

# The middleware logged a `request` entry before, and a `response` entry after the handler call.
$response->getStatusCode();
```

The two entries carry this context:

| Field              | Entry      | Meaning                                                                       |
|--------------------|------------|-------------------------------------------------------------------------------|
| `method`           | Both       | The HTTP method, as it was received.                                          |
| `uri`              | Both       | The scheme, host, port, and path. Never the user, the password, or the query. |
| `query_parameters` | Both       | The query by field name, when there is one.                                   |
| `body`             | Both       | The body by field name, when there is one, whole or as an excerpt.            |
| `status_code`      | `response` | The status code.                                                              |
| `duration_ms`      | `response` | The time the handler took, in milliseconds.                                   |

### Correlated logs

When this middleware runs downstream from `CorrelationIdMiddleware`, every log entry it emits carries the
request's correlation identifier under the `correlation_id` context key, with no extra plumbing.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TinyBlocks\Http\CorrelationId\CorrelationIdMiddleware;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# The correlation identifier is resolved first, so it exists by the time the logging runs.
$correlation = CorrelationIdMiddleware::build();
$logging = LogMiddleware::create()->withLogger(logger: $logger)->build();

# A framework does this chaining when both middlewares are added to its pipeline.
$response = $correlation->process(
    new ServerRequest('GET', '/orders', ['Correlation-Id' => 'req-abc-123']),
    new readonly class ($logging) implements RequestHandlerInterface {
        public function __construct(private LogMiddleware $logging)
        {
        }

        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return $this->logging->process($request, new class () implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new Response(200);
                }
            });
        }
    }
);

# Both entries carry "correlation_id":"req-abc-123", and so does the response.
$response->getHeaderLine('Correlation-Id');
```

### Customizing the clock

Replaces the default `SystemMonotonicClock` with a custom monotonic clock (for example, a deterministic
clock in tests).

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;
use TinyBlocks\Time\MonotonicClock;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# Custom monotonic clock that returns a fixed reading on each call.
$clock = new readonly class () implements MonotonicClock {
    public function nanoseconds(): int
    {
        return 0;
    }
};

# Build the middleware with the custom clock.
$middleware = LogMiddleware::create()
    ->withClock(clock: $clock)
    ->withLogger(logger: $logger)
    ->build();
```

### Ignoring paths

Leaves the given paths out of the log entirely. Neither the `request` entry nor the `response` entry is written for
them, whatever the response status, which suits health checks that a load balancer or an orchestrator polls every few
seconds. Each path is compared by exact equality with the request URI path, so `/health` does not match
`/health/readiness`, and the query string plays no part in the comparison.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# Requests to the health check paths never produce a log entry, whether they succeed or fail.
$middleware = LogMiddleware::create()
    ->withLogger(logger: $logger)
    ->withIgnoredPaths('/health/liveness', '/health/readiness')
    ->build();
```

### Logging paths only on failure

Logs the given paths only when their response is an error, meaning a status in the 4xx/5xx range. Any other response
produces no entry. An error response produces both the `request` entry and the `response` entry, with the same context
as on any other path, so the failure stays fully visible. This suits internal routes called on a schedule that almost
always succeed with nothing to report. Each path is compared by exact equality with the request URI path.

The outcome is known only once the handler returns, so on these paths the `request` entry is written after the handler
runs instead of before it. A handler that throws instead of returning a response leaves no entry on these paths. A
path that is also ignored is never logged.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# Health checks are never logged, and the scheduled dispatch route is logged only when it fails.
$middleware = LogMiddleware::create()
    ->withLogger(logger: $logger)
    ->withIgnoredPaths('/health/readiness')
    ->withFailureOnlyPaths('/v1/outbox/dispatches')
    ->build();
```

### Limiting logged bodies

Caps the size of every request and response body written to the log. The size of a body is the length in bytes of its
JSON encoding, written the way a JSON logger writes it (unescaped slashes and unescaped UTF-8). A body within the limit
is logged whole. A longer body is logged as an excerpt that fits within the limit, and the entry gains
`body_truncated_from_bytes`, the size of the whole body. Without `withBodyLimit` the limit is 2048 bytes.

The excerpt is the body read in document order until the limit is reached:

| Part of the body                   | In the excerpt                                     |
|------------------------------------|----------------------------------------------------|
| Fields and elements that fit       | Kept as they are, with their field names.          |
| The string where the limit falls   | Cut on a whole UTF-8 character and ended with `…`. |
| The object or array where it falls | Read the same way, one level down.                 |
| Everything after the limit         | Left out.                                          |

The excerpt stays a JSON object or array, never a string holding broken JSON, so the entry remains valid JSON and a
logger that redacts fields by name, such as the redactions of
[tiny-blocks/logger](https://github.com/tiny-blocks/logger), still finds and masks them in the excerpt.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'orders')->build();

# Bodies up to 4096 bytes are logged whole. A longer body is logged as an excerpt of at most 4096 bytes.
$middleware = LogMiddleware::create()
    ->withLogger(logger: $logger)
    ->withBodyLimit(bytes: 4096)
    ->build();

# A response body of 18342 bytes is then logged as, for example:
# "body":{"version":"3","text":"Ao aceitar estes termos…"},"body_truncated_from_bytes":18342
```

A limit of zero logs the size of every body and none of its content. A negative limit raises `BodyLimitOutOfRange`
when the middleware is built.

The default leaves room for the rest of the entry. Docker's `awslogs` driver splits a line longer than 16 KB into
fragments that are no longer valid JSON, and an entry carries one body next to the method, the URI, the query
parameters and the correlation identifier. 2048 bytes keeps the whole entry well under that line length, even when a
logger escapes every non-ASCII character and the body triples in size.

A number that JSON cannot represent, such as `1e999`, is logged as text (`INF`), so that the entry can be written by any
logger. An integer too large for PHP is logged as text with every digit.

### Bodies that are not captured

A body is read only when reading it is safe and cheap. When it is not, the entry says so in `body_omitted`, with
`body_bytes`, the size of the raw body, when the stream tells it:

| `body_omitted` | When                                                                                    |
|----------------|-----------------------------------------------------------------------------------------|
| `not_seekable` | The body can be read only once, such as a pipe or a proxied stream. It stays untouched. |
| `content_type` | A content type is declared, and it is not JSON, a form, or plain text.                  |
| `too_large`    | The raw body is longer than 262144 bytes, or than the body limit when that is larger.   |
| `unreadable`   | Reading or encoding the body failed.                                                    |

The fields that a framework parsed from a request are logged when its body has another content type, such as a multipart
form, or can be read only once and was already read to its end. The middleware never makes a request parse a JSON or
form body that is too large, or a body that can be read only once and is still unread. A body that was read and holds no
JSON object, JSON array, or form leaves no trace in the entry, and neither does an empty one.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'reports')->build();
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

$response = $middleware->process(
    new ServerRequest('GET', '/reports/42'),
    new class () implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return new Response(200, ['Content-Type' => 'text/csv'], Utils::streamFor('id,total'));
        }
    }
);

# The response entry carries "body_omitted":"content_type","body_bytes":8.
$response->getStatusCode();
```

### Masking sensitive fields

Request bodies, response bodies, and query parameters are logged as they are, and they often carry passwords, tokens,
and personal data. The middleware masks nothing by itself. Give it a logger that masks by field name, such as
[tiny-blocks/logger](https://github.com/tiny-blocks/logger) with its redactions. Everything the caller sent is logged
under its field name, so one rule covers the body and the query. The path is logged as it is, so keep secrets out of it.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'identity')
    ->withRedactions(SecretRedaction::default())
    ->build();

$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

$response = $middleware->process(
    new ServerRequest('POST', '/sessions?token=abc', [], '{"user":"bob","password":"correct horse"}'),
    new class () implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return new Response(204);
        }
    }
);

# The token and the password are masked in both entries.
$response->getStatusCode();
```

## License

Http Logging is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
