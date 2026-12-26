# Http Logging

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-logging/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Logging requests and responses](#logging-requests-and-responses)
    + [Masking sensitive data](#masking-sensitive-data)
    + [Choosing which paths are logged](#choosing-which-paths-are-logged)
    + [Limiting logged bodies](#limiting-logged-bodies)
    + [Bodies that are not logged](#bodies-that-are-not-logged)
    + [Correlating the entries](#correlating-the-entries)
    + [Replacing the clock](#replacing-the-clock)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

A PSR-15 middleware that writes every HTTP request and its response to a PSR-3 logger, with the status code and the
time the handler took. It never changes a message, and a failure of the logger never reaches the client.

It does not mask passwords, tokens, or personal data. Use it with a logger that does, such as
[tiny-blocks/logger](https://github.com/tiny-blocks/logger).

## Installation

```bash
composer require tiny-blocks/http-logging
```

## How to use

The examples use the messages of `guzzlehttp/psr7` and a small logger that prints each entry. Any PSR-7 and PSR-3
implementations work.

### Logging requests and responses

Build the middleware with a logger and add it to the pipeline of your framework. This example calls it directly, as a
framework does.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use TinyBlocks\Http\Logging\LogMiddleware;

$logger = new class () extends AbstractLogger {
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        echo $level, ' ', $message, ' ', json_encode($context, JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
};

$handler = new class () implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(404, [], '{"error":"Order not found."}');
    }
};

$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

$middleware->process(new ServerRequest('GET', 'https://api.example.com/orders?page=2'), $handler);

# info request {"method":"GET","uri":"https://api.example.com/orders","query_parameters":{"page":"2"}}
# warning response {"method":"GET","uri":"https://api.example.com/orders","query_parameters":{"page":"2"},
#     "status_code":404,"duration_ms":0.021,"body":{"error":"Order not found."}}
```

The `request` entry is written before the handler runs, always at `info`. The `response` entry is written after it, at
a level that depends on the status:

| Status        | Level     |
|---------------|-----------|
| 500 to 599    | `error`   |
| 400 to 499    | `warning` |
| Any other one | `info`    |

| Field              | Entry      | Content                                                                       |
|--------------------|------------|-------------------------------------------------------------------------------|
| `method`           | Both       | The HTTP method.                                                              |
| `uri`              | Both       | The scheme, host, port, and path. Never the user, the password, or the query. |
| `query_parameters` | Both       | The query by field name. Absent when there is none.                           |
| `body`             | Both       | The JSON or form fields. Absent when the body is empty or is not one of them. |
| `status_code`      | `response` | The status code.                                                              |
| `duration_ms`      | `response` | The time the handler took, in milliseconds.                                   |

When the handler throws, the exception goes through and only the `request` entry is written. `build()` raises
`LoggerNotConfigured` without a logger. The exceptions are in `TinyBlocks\Http\Logging\Exceptions`.

### Masking sensitive data

> [!WARNING]
> Bodies and query parameters are logged as they were sent, passwords and tokens included. The middleware masks
> nothing by itself.

Give it a logger that masks by field name. One rule then covers the request body, the response body, and the query. With
[tiny-blocks/logger](https://github.com/tiny-blocks/logger), `SecretRedaction::default()` masks the usual secret fields,
such as `password` and `token`. The classes are `TinyBlocks\Logger\StreamLogger` and
`TinyBlocks\Logger\Redactions\SecretRedaction`:

```php
$logger = StreamLogger::builder()->withRedactions(SecretRedaction::default())->build();

$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();
```

The path is always logged as it is, so keep secrets out of it.

### Choosing which paths are logged

Health checks and scheduled calls can fill the log with entries nobody reads. Two options keep them out:

| Method                      | Effect on the given paths                                                        |
|-----------------------------|----------------------------------------------------------------------------------|
| `withIgnoredPaths(...)`     | Never logged, whatever the status. Wins when a path is in both lists.            |
| `withFailureOnlyPaths(...)` | Both entries are written, after the handler, only when the status is 4xx or 5xx. |

```php
<?php

declare(strict_types=1);

use Psr\Log\NullLogger;
use TinyBlocks\Http\Logging\LogMiddleware;

$middleware = LogMiddleware::create()
    ->withLogger(logger: new NullLogger())
    ->withIgnoredPaths('/health/liveness', '/health/readiness')
    ->withFailureOnlyPaths('/v1/outbox/dispatches')
    ->build();
```

The whole path must be equal, without the query, so `/health` does not match `/health/readiness`. On a failure-only
path, a handler that throws leaves no entry.

### Limiting logged bodies

A body is logged whole up to 2048 bytes, measured as JSON. A longer one is cut to fit, and `body_truncated_from_bytes`
has its full size. Change the limit with `withBodyLimit(...)`:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use TinyBlocks\Http\Logging\LogMiddleware;

$logger = new class () extends AbstractLogger {
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        unset($context['method'], $context['uri'], $context['duration_ms']);
        echo $message, ' ', json_encode($context, JSON_UNESCAPED_UNICODE), PHP_EOL;
    }
};

$handler = new class () implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], '{"id":42,"text":"By accepting these terms you agree","status":"ok"}');
    }
};

$middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 40)->build();

$middleware->process(new ServerRequest('GET', '/terms'), $handler);

# request []
# response {"status_code":200,"body":{"id":42,"text":"By accepting these…"},"body_truncated_from_bytes":67}
```

The cut body is still valid JSON with its field names, so a logger that masks by field name still works on it. A limit
of zero logs only the size. A negative limit raises `BodyLimitOutOfRange` in `build()`.

Before raising the limit, check the longest line your log driver accepts. Docker's `awslogs` driver, for example, splits
lines above 16 KB, and the pieces are not valid JSON.

### Bodies that are not logged

Some bodies are not read. The entry then has the reason in `body_omitted`, and the size in `body_bytes` when it is
known:

| `body_omitted` | Reason                                                                                |
|----------------|---------------------------------------------------------------------------------------|
| `not_seekable` | The body can be read only once, so it is left for the application.                    |
| `content_type` | The declared content type is not JSON, a form, or plain text.                         |
| `too_large`    | The body is longer than 262144 bytes, or than the body limit when that one is larger. |
| `unreadable`   | Reading or encoding the body failed.                                                  |

When the framework already parsed the fields of such a request, as with a multipart form, they are logged in `body`.

### Correlating the entries

Add `CorrelationIdMiddleware` of
[tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id) to the pipeline so that it runs
before this middleware. Both entries then have the identifier of the request in `correlation_id`. The library is
already installed with this one, and there is nothing else to configure.

### Replacing the clock

`duration_ms` comes from a `MonotonicClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time). Replace the
system one to have a fixed duration in tests:

```php
<?php

declare(strict_types=1);

use Psr\Log\NullLogger;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Time\MonotonicClock;

final readonly class FrozenClock implements MonotonicClock
{
    public function nanoseconds(): int
    {
        return 0;
    }
}

# Every response entry has "duration_ms":0.
$middleware = LogMiddleware::create()
    ->withClock(clock: new FrozenClock())
    ->withLogger(logger: new NullLogger())
    ->build();
```

`LogMiddleware::build(...)` takes the clock, the logger, and the same options in one call, for a container that prefers
a factory.

## FAQ

### 01. Can a problem in the log break a request?

No. An error raised while an entry is prepared or written is discarded, and the response of the handler is returned.
At most the entries of that request are lost, with no sign of it, so watch the logger itself.

## License

**Http Logging** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
