# Http Logging

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-logging/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [LogMiddleware](#logmiddleware)
    + [LogMiddlewareBuilder](#logmiddlewarebuilder)
    + [RequestFields](#requestfields)
    + [LoggingTransport](#loggingtransport)
    + [RetryLogger](#retrylogger)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

[Http Logging](https://tiny-blocks.github.io/http-logging/) is a PSR-15 middleware that writes every HTTP request and
its response to a PSR-3 logger, with the status code and the time the handler took. It never changes a message, and a
failure of the logger never reaches the client.

It does not mask passwords, tokens, or personal data. Use it with a logger that does, such as
[tiny-blocks/logger](https://github.com/tiny-blocks/logger).

## Installation

```bash
composer require tiny-blocks/http-logging
```

## How to use

Build [LogMiddleware](#logmiddleware) with a logger and add it to the pipeline of your framework. This example calls it
directly, as a framework does, with a small logger that prints each entry.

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
same imports and variables, and break a long entry only to fit the page.

The exceptions are in `TinyBlocks\Http\Logging\Exceptions`.

### LogMiddleware

Logs each request and its response, in two entries. It implements `MiddlewareInterface` of PSR-15.

The `request` entry is written before the handler runs, and the `response` entry after it.

| Entry                            | Level     |
|----------------------------------|-----------|
| `request`                        | `info`    |
| `response` with a status of 5xx  | `error`   |
| `response` with a status of 4xx  | `warning` |
| `response` with any other status | `info`    |

A mistake of the client, such as a wrong password, is a `warning`, so it does not reach an alert that watches `error`.

| Field                                   | Entry      | Content                                                                       |
|-----------------------------------------|------------|-------------------------------------------------------------------------------|
| `method`                                | Both       | The HTTP method, as it was received.                                          |
| `uri`                                   | Both       | The scheme, host, port, and path. Never the user, the password, or the query. |
| `query_parameters`                      | Both       | The query by field name. Absent when there is none.                           |
| `query_parameters_truncated_from_bytes` | Both       | The full size of a query that was cut.                                        |
| `query_parameters_omitted`              | Both       | `unreadable`, when reading the query failed.                                  |
| `body`                                  | Both       | The JSON or form fields. Absent when the body is empty or is not one of them. |
| `status_code`                           | `response` | The status code.                                                              |
| `duration_ms`                           | `response` | The time the handler took, in milliseconds.                                   |

A number that JSON cannot represent, such as `1e999`, is logged as the text `INF`. An integer too large for PHP is
logged as text with every digit.

A body is read only when that is safe and cheap. When it is left out, the entry has the reason in `body_omitted`, and
the size in `body_bytes` when it is known.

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
| `no_fields`    | The body was read and has no fields, as in plain text or broken JSON.                 |
| `unreadable`   | Reading or encoding the body failed.                                                  |

When the framework already parsed the fields of the request, as with a multipart form, they are logged in `body`
instead, unless the body is `too_large`.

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

The position of the middleware decides what it sees. In Slim, the last middleware added runs first:

```php
$application->add($errorMiddleware);
$application->add($logMiddleware);
# Runs first.
$application->add($correlationIdMiddleware);
```

| Other middleware                                       | Runs                                                  |
|--------------------------------------------------------|-------------------------------------------------------|
| `CorrelationIdMiddleware`                              | Before this one, so both entries have the identifier. |
| One that answers exceptions, such as `ErrorMiddleware` | After this one, so the error response is logged.      |

With `CorrelationIdMiddleware`, both entries have the identifier of the request in `correlation_id`, and there is
nothing else to configure. It comes from
[tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id), which is installed with this
library.

`ErrorMiddleware` is in [tiny-blocks/http-error-handler](https://github.com/tiny-blocks/http-error-handler). An
exception that reaches this middleware goes through untouched, and only the `request` entry is written.

#### LogMiddleware::create

Returns a [LogMiddlewareBuilder](#logmiddlewarebuilder), which configures the middleware.

```php
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();
```

#### LogMiddleware::build

Creates the middleware in one call, for a container that prefers a factory. The clock and the logger are required, and
`TinyBlocks\Time\SystemMonotonicClock` is the clock of the system.

```php
$middleware = LogMiddleware::build(clock: new SystemMonotonicClock(), logger: $logger, ignoredPaths: ['/health/live']);
```

The other options are `bodyLimit` and `failureOnlyPaths`. Each option has the rules of its method in
[LogMiddlewareBuilder](#logmiddlewarebuilder).

Raises `BodyLimitOutOfRange` when the body limit is negative.

#### LogMiddleware::withQueryLimit

Returns a copy with another limit for the query, by the rules of
[LogMiddlewareBuilder::withQueryLimit](#logmiddlewarebuilderwithquerylimit).

```php
$limited = $middleware->withQueryLimit(queryLimitInBytes: 4096);
```

Raises `QueryLimitOutOfRange` when the limit is negative.

#### LogMiddleware::withRequestFields

Returns a copy that adds the fields of a [RequestFields](#requestfields), by the rules of
[LogMiddlewareBuilder::withRequestFields](#logmiddlewarebuilderwithrequestfields).

```php
$tenants = $middleware->withRequestFields(requestFields: new TenantFields());
$tenants->process(new ServerRequest('GET', '/orders', ['X-Tenant' => 'acme']), $handler);
# info request {"method":"GET","uri":"/orders","tenant":"acme"}
```

### LogMiddlewareBuilder

Configures a [LogMiddleware](#logmiddleware). The methods change the builder itself, so start each middleware with its
own [LogMiddleware::create](#logmiddlewarecreate).

#### LogMiddlewareBuilder::withLogger

Sets the PSR-3 logger that receives the entries. It is the only required option.

```php
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();
```

#### LogMiddlewareBuilder::withBodyLimit

Sets the size, in bytes of JSON, up to which a body is logged whole. It is 2048 when omitted. A longer body is cut to
fit, and `body_truncated_from_bytes` has the size of the body as it was received. A limit of zero logs only the size.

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

#### LogMiddlewareBuilder::withQueryLimit

Sets the size, in bytes of JSON, up to which the query is logged whole. It is 2048 when omitted. A longer query is cut
like a [body](#logmiddlewarebuilderwithbodylimit), and `query_parameters_truncated_from_bytes` has its full size.

```php
$limited = LogMiddleware::create()->withLogger(logger: $logger)->withQueryLimit(queryLimitInBytes: 32)->build();
$limited->process(new ServerRequest('GET', '/orders?page=2&search=blue+cotton+shirt'), $handler);
# info request {"method":"GET","uri":"/orders","query_parameters":{"page":"2","search":"blue …"},
# "query_parameters_truncated_from_bytes":41}
```

#### LogMiddlewareBuilder::withIgnoredPaths

Never logs the given paths, whatever the status. Use it for health checks, which fill the log with entries nobody reads.
A second call replaces the paths of the first.

```php
$quiet = LogMiddleware::create()->withLogger(logger: $logger)->withIgnoredPaths('/health/live', '/jobs')->build();
$quiet->process(new ServerRequest('GET', '/health/live'), $handler);
# No entry.
```

The whole path must be equal, without the query, so `/health` does not match `/health/live`.

#### LogMiddlewareBuilder::withFailureOnlyPaths

Logs the given paths only when the status is 4xx or 5xx. Use it for scheduled calls that almost always succeed. The
paths are compared as in [LogMiddlewareBuilder::withIgnoredPaths](#logmiddlewarebuilderwithignoredpaths), which wins
when a path is in both, and a second call replaces them too.

```php
$middleware = LogMiddleware::create()->withLogger(logger: $logger)->withFailureOnlyPaths('/outbox/dispatches')->build();
```

Both entries are written after the handler returns, because the status is known only then. A handler that throws leaves
no entry on these paths.

#### LogMiddlewareBuilder::withRequestFields

Adds the fields of a [RequestFields](#requestfields) to both entries, such as the tenant or the address of the client. A
field that the entry already has is not replaced.

They have a limit of their own, with the value of
[LogMiddlewareBuilder::withQueryLimit](#logmiddlewarebuilderwithquerylimit). When they are cut, the entry has their full
size in `request_fields_truncated_from_bytes`. When reading them fails, it has `request_fields_omitted` instead.

```php
$builder = LogMiddleware::create()->withLogger(logger: $logger)->withQueryLimit(queryLimitInBytes: 24);
$tenants = $builder->withRequestFields(requestFields: new TenantFields())->build();
$tenants->process(new ServerRequest('GET', '/orders', ['X-Tenant' => 'acme-of-brazil']), $handler);
# info request {"method":"GET","uri":"/orders","request_fields_truncated_from_bytes":27,"tenant":"acme-of-…"}
```

#### LogMiddlewareBuilder::withClock

Replaces the `MonotonicClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that measures `duration_ms`.
Use it to have a fixed duration in tests. The default is the monotonic clock of the system, so an adjustment of the date
and time does not change a duration.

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

#### LogMiddlewareBuilder::build

Creates the [LogMiddleware](#logmiddleware).

```php
$middleware = LogMiddleware::create()
    ->withLogger(logger: $logger)
    ->withBodyLimit(bytes: 4096)
    ->withIgnoredPaths('/health/live', '/health/ready')
    ->build();
```

Raises `LoggerNotConfigured` when there is no logger, `BodyLimitOutOfRange` when the body limit is negative, and
`QueryLimitOutOfRange` when the query limit is negative.

### RequestFields

The interface of a class that gives fields of your application to the entries. Implement it, and pass the object to
[LogMiddlewareBuilder::withRequestFields](#logmiddlewarebuilderwithrequestfields).

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;
use TinyBlocks\Http\Logging\LogMiddleware;
use TinyBlocks\Http\Logging\RequestFields;

final readonly class TenantFields implements RequestFields
{
    public function fieldsOf(ServerRequestInterface $request): array
    {
        return ['tenant' => $request->getHeaderLine('X-Tenant')];
    }
}

# Both entries of a request with the header "X-Tenant: acme" have "tenant":"acme".
$middleware = LogMiddleware::create()
    ->withLogger(logger: new NullLogger())
    ->withRequestFields(requestFields: new TenantFields())
    ->build();
```

#### RequestFields::fieldsOf

Receives the request and returns the fields by name. It is called once for each logged request, before the handler runs.
An exception raised here loses only these fields.

```php
$request = new ServerRequest('GET', '/orders', ['X-Tenant' => 'acme']);
new TenantFields()->fieldsOf(request: $request); # ['tenant' => 'acme']
```

A seekable body returns to its position after the call. **Do not read a body that is not seekable, because the handler
would receive it empty.**

### LoggingTransport

Logs each request that the client of [tiny-blocks/http](https://github.com/tiny-blocks/http) sends, in one entry written
after it. It implements `Transport` of that library, and wraps the transport that sends the requests.

The levels are the same as for a response in [LogMiddleware](#logmiddleware), and a request that fails is an `error`,
with `message` and `exception` in place of `status_code`.

```php
<?php

declare(strict_types=1);

use Psr\Log\AbstractLogger;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\Logging\LoggingTransport;
use TinyBlocks\Time\SystemMonotonicClock;

$logger = new class extends AbstractLogger {
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        echo $level, ' ', $message, ' ', json_encode($context, JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
};

# Use a NetworkTransport here to send the requests.
$transport = InMemoryTransport::with(responses: [Response::with(code: Code::PAYMENT_REQUIRED)]);
$logging = LoggingTransport::from(clock: new SystemMonotonicClock(), logger: $logger, transport: $transport);

$http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $logging);
$http->send(request: Request::post(url: '/charges?token=abc', body: ['amount' => 1000]));
# warning outgoing_request {"method":"POST","host":"api.example.com","path":"/v1/charges",
# "status_code":402,"duration_ms":0.002}
```

The query, the headers, and the bodies are never in the entry. **The path is, so do not use it for an address whose path
is a secret**, such as a webhook with a token.

The attempts of a client that retries are one entry. To log each attempt, use [RetryLogger](#retrylogger).

#### LoggingTransport::from

Creates the transport from a clock, a logger, and the transport that sends the requests.

```php
$network = NetworkTransport::with(client: $client, factory: new HttpFactory());
$transport = LoggingTransport::from(clock: new SystemMonotonicClock(), logger: $logger, transport: $network);
Http::with(baseUrl: 'https://api.example.com', transport: $transport)->send(request: Request::get(url: '/charges/42'));
# info outgoing_request {"method":"GET","host":"api.example.com","path":"/charges/42",
# "status_code":200,"duration_ms":7.96}
```

### RetryLogger

Logs each failed attempt of the `RetryingClient` of [tiny-blocks/http](https://github.com/tiny-blocks/http), the last
one included. It is a `RetryListener`, so give it to `withListener`.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Logging\RetryLogger;

$logger = new class extends AbstractLogger {
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        echo $level, ' ', $message, ' ', json_encode($context, JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
};

# Stands for a server that fails once. Use a PSR-18 client here to send the requests.
$client = new class implements ClientInterface {
    private int $requests = 0;

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return new Response(++$this->requests === 1 ? 503 : 200);
    }
};

$retrying = RetryingClient::create()
    ->withClient(client: $client)
    ->withListener(listener: RetryLogger::from(logger: $logger))
    ->build();

$retrying->sendRequest(new Request('GET', 'https://api.example.com/charges?token=abc'));
# warning outgoing_attempt_failed {"host":"api.example.com","method":"GET","attempt":1,"outcome":"5xx"}
```

| Field     | Content                                                                    |
|-----------|----------------------------------------------------------------------------|
| `host`    | The host of the request.                                                   |
| `method`  | The HTTP method.                                                           |
| `attempt` | The number of the attempt that failed, from 1.                             |
| `outcome` | `timeout`, `5xx`, or `connection_reset`, the value of an `AttemptOutcome`. |

The level is always `warning`. The path, the query, the headers, and the bodies are never in the entry. A 4xx other than
408 is an answer about the request and has no entry, even when it is a 429 that is retried.

#### RetryLogger::from

Creates the listener from the logger that receives the entries.

```php
$listener = RetryLogger::from(logger: $logger);
$request = new HttpFactory()->createRequest('GET', 'https://api.example.com/charges/42');
$listener->attemptFailed(Elapsed::fromNanoseconds(nanoseconds: 1), AttemptOutcome::TIMEOUT, $request, 2);
# warning outgoing_attempt_failed {"host":"api.example.com","method":"GET","attempt":2,"outcome":"timeout"}
```

## FAQ

### 01. Can a problem in the log break a request?

No. An error raised while an entry is prepared or written is discarded, and the response of the handler is returned. At
most the entries of that request are lost, with no sign of it, so watch the logger itself.

### 02. Which limits are safe?

Check the longest line that your log driver accepts. Docker's `awslogs` driver, for example, splits lines above 16 KB,
and the pieces are not valid JSON. The defaults of 2048 bytes for the body and for the query leave room for the other
fields, even with a logger that escapes every character outside ASCII, which can triple their size.

## License

**Http Logging** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
