# Http Logging

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-logging/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Registering](#registering)
        - [Pipeline order](#pipeline-order)
    + [Configuring](#configuring)
        - [withLogger](#withlogger)
        - [withBodyLimit](#withbodylimit)
        - [withIgnoredPaths](#withignoredpaths)
        - [withFailureOnlyPaths](#withfailureonlypaths)
        - [withClock](#withclock)
        - [Without the builder](#without-the-builder)
    + [Logging](#logging)
        - [Levels](#levels)
        - [Fields](#fields)
        - [Bodies that are not logged](#bodies-that-are-not-logged)
        - [Sensitive data](#sensitive-data)
        - [Correlation identifier](#correlation-identifier)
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

Build `LogMiddleware` with a logger and add it to the pipeline of your framework. This example calls it directly, as a
framework does, with a small logger that prints each entry.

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

$logger = new class extends AbstractLogger {
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $fields = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        echo $level, ' ', $message, ' ', $fields, PHP_EOL;
    }
};

$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(404, [], '{"error":"Order not found."}');
    }
};

$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

$middleware->process(new ServerRequest('GET', 'https://api.example.com/orders?page=2'), $handler);
# info request {"method":"GET","uri":"https://api.example.com/orders","query_parameters":{"page":"2"}}
# warning response {"method":"GET","uri":"https://api.example.com/orders","query_parameters":{"page":"2"},
# "status_code":404,"duration_ms":0.021,"body":{"error":"Order not found."}}
```

The examples use the messages of `guzzlehttp/psr7`. Any PSR-7 implementation works. The short examples below use the
same imports and variables.

### Registering

#### Pipeline order

The position of the middleware decides what it sees. In Slim, the last middleware added runs first:

```php
$application->add($errorMiddleware);
$application->add($logMiddleware);
$application->add($correlationIdMiddleware); # Runs first.
```

| Other middleware                                       | Runs                                                  |
|--------------------------------------------------------|-------------------------------------------------------|
| `CorrelationIdMiddleware`                              | Before this one, so both entries have the identifier. |
| One that answers exceptions, such as `ErrorMiddleware` | After this one, so the error response is logged.      |

`ErrorMiddleware` is in [tiny-blocks/http-error-handler](https://github.com/tiny-blocks/http-error-handler). An
exception that reaches this middleware goes through untouched, and only the `request` entry is written.

### Configuring

`LogMiddleware::create()` returns the builder. Its exceptions are raised by `build()`.

#### withLogger

Sets the PSR-3 logger that receives the entries. It is the only required option.

```php
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();
```

Raises `TinyBlocks\Http\Logging\Exceptions\LoggerNotConfigured` when it is missing.

#### withBodyLimit

Sets the size, in bytes of JSON, up to which a body is logged whole. It is 2048 when omitted. A longer body is cut to
fit, and `body_truncated_from_bytes` has its full size. A limit of zero logs only the size.

```php
$limited = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 40)->build();
$body = '{"id":42,"text":"By accepting these terms you agree","status":"ok"}';
$limited->process(new ServerRequest('POST', '/terms', [], $body), $handler);
# info request {"method":"POST","uri":"/terms","body":{"id":42,"text":"By accepting these…"},
# "body_truncated_from_bytes":67}
```

The body is read in its own order until the limit is reached:

| Part of the body                  | In the entry                             |
|-----------------------------------|------------------------------------------|
| Fields and elements that fit      | Whole, with their field names.           |
| The text where the limit falls    | Cut after a whole character, with a `…`. |
| The object or list where it falls | Read the same way, one level down.       |
| Everything after the limit        | Left out.                                |

The result is still valid JSON with its field names, so a logger that masks by field name still works on it.

Raises `BodyLimitOutOfRange` when the limit is negative.

#### withIgnoredPaths

Never logs the given paths, whatever the status. Use it for health checks, which fill the log with entries nobody reads.

```php
$quiet = LogMiddleware::create()->withLogger(logger: $logger)->withIgnoredPaths('/health/live', '/jobs')->build();
$quiet->process(new ServerRequest('GET', '/health/live'), $handler); # No entry.
```

The whole path must be equal, without the query, so `/health` does not match `/health/live`.

#### withFailureOnlyPaths

Logs the given paths only when the status is 4xx or 5xx. Use it for scheduled calls that almost always succeed. The
paths are compared as in [withIgnoredPaths](#withignoredpaths), which wins when a path is in both.

```php
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->withFailureOnlyPaths('/outbox/dispatches')->build();
```

Both entries are written after the handler returns, because the status is known only then. A handler that throws leaves
no entry on these paths.

#### withClock

Replaces the `MonotonicClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that measures `duration_ms`.
Use it to have a fixed duration in tests. The default is the monotonic clock of the system, so an
adjustment of the date and time does not change a duration.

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

#### Without the builder

`LogMiddleware::build` takes the same options in one call, for a container that prefers a factory. The clock and the
logger are required, and `TinyBlocks\Time\SystemMonotonicClock` is the clock of the system.

```php
$middleware = LogMiddleware::build(clock: new SystemMonotonicClock(), logger: $logger, ignoredPaths: ['/health/live']);
```

The other options are `bodyLimit` and `failureOnlyPaths`.

### Logging

#### Levels

The `request` entry is written before the handler runs, and the `response` entry after it.

| Entry                            | Level     |
|----------------------------------|-----------|
| `request`                        | `info`    |
| `response` with a status of 5xx  | `error`   |
| `response` with a status of 4xx  | `warning` |
| `response` with any other status | `info`    |

A mistake of the client, such as a wrong password, is a `warning`, so it does not reach an alert that watches `error`.

#### Fields

| Field              | Entry      | Content                                                                       |
|--------------------|------------|-------------------------------------------------------------------------------|
| `method`           | Both       | The HTTP method, as it was received.                                          |
| `uri`              | Both       | The scheme, host, port, and path. Never the user, the password, or the query. |
| `query_parameters` | Both       | The query by field name. Absent when there is none.                           |
| `body`             | Both       | The JSON or form fields. Absent when the body is empty or is not one of them. |
| `status_code`      | `response` | The status code.                                                              |
| `duration_ms`      | `response` | The time the handler took, in milliseconds.                                   |

A number that JSON cannot represent, such as `1e999`, is logged as the text `INF`. An integer too large for PHP is
logged as text with every digit.

#### Bodies that are not logged

A body is read only when that is safe and cheap. Otherwise, the entry has the reason in `body_omitted`, and the size in
`body_bytes` when it is known.

```php
$request = new ServerRequest('POST', '/reports', ['Content-Type' => 'text/csv'], 'id,total');
$middleware->process($request, $handler);
# info request {"method":"POST","uri":"/reports","body_omitted":"content_type","body_bytes":8}
```

| `body_omitted` | Reason                                                                                |
|----------------|---------------------------------------------------------------------------------------|
| `not_seekable` | The body can be read only once, so it is left for the application.                    |
| `content_type` | The declared content type is not JSON, a form, or plain text.                         |
| `too_large`    | The body is longer than 262144 bytes, or than the body limit when that one is larger. |
| `unreadable`   | Reading or encoding the body failed.                                                  |

When the framework already parsed the fields of the request, as with a multipart form, they are logged in `body`
instead, unless the body is `too_large`.

#### Sensitive data

**The middleware masks nothing.** Bodies and query parameters are logged as they were sent, passwords and tokens
included. Give it a logger that masks by field name, and one rule covers the request body, the response body, and the
query.

With [tiny-blocks/logger](https://github.com/tiny-blocks/logger), `TinyBlocks\Logger\Redactions\SecretRedaction` masks
the usual secret fields. The logger is `TinyBlocks\Logger\StreamLogger`:

```php
$logger = StreamLogger::builder()->withRedactions(SecretRedaction::default())->build();
$request = new ServerRequest('POST', '/sessions?token=abc', [], '{"user":"bob","password":"correct horse"}');
LogMiddleware::create()->withLogger(logger: $logger)->build()->process($request, $handler);
# {"method":"POST","uri":"/sessions","query_parameters":{"token":"********"},
# "body":{"user":"bob","password":"********"}}
```

The path is always logged as it is, so keep secrets out of it.

#### Correlation identifier

Both entries have the identifier of the request in `correlation_id` when `CorrelationIdMiddleware` runs before this
middleware. It comes from [tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id), which
is installed with this library, and there is nothing else to configure.

## FAQ

### 01. Can a problem in the log break a request?

No. An error raised while an entry is prepared or written is discarded, and the response of the handler is returned.
At most the entries of that request are lost, with no sign of it, so watch the logger itself.

### 02. Which body limit is safe?

Check the longest line that your log driver accepts. Docker's `awslogs` driver, for example, splits lines above 16 KB,
and the pieces are not valid JSON. The default of 2048 bytes leaves room for the other fields, even with a logger that
escapes every character outside ASCII, which can triple the size of a body.

## License

**Http Logging** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
