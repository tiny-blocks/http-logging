<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\CorrelationId\CorrelationId;
use TinyBlocks\Http\Logging\Exceptions\BodyLimitOutOfRange;
use TinyBlocks\Http\Logging\Exceptions\LoggerNotConfigured;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareTest extends TestCase
{
    public function testLogsDifferentHttpMethods(): void
    {
        /** @Given a logger that captures all request contexts */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedMethods = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedMethods): void {
                if ($message === 'request') {
                    $capturedMethods[] = $context['method'];
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes requests with different HTTP methods */
        $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

        foreach ($methods as $method) {
            $request = new ServerRequest($method, '/resource');
            $handler = new CapturingHandler(response: new Response(200));
            $middleware->process($request, $handler);
        }

        /** @Then all methods should have been logged */
        self::assertSame($methods, $capturedMethods);
    }

    public function testLogsQueryParamsWhenPresent(): void
    {
        /** @Given a GET request with query parameters */
        $request = new ServerRequest('GET', '/users?page=1&limit=10')
            ->withQueryParams(['page' => '1', 'limit' => '10']);

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the request context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'request') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request context should contain the query parameters */
        self::assertArrayHasKey('query_parameters', $capturedContext);
        self::assertSame('1', $capturedContext['query_parameters']['page']);
        self::assertSame('10', $capturedContext['query_parameters']['limit']);
    }

    public function testLogsRequestBodyWhenPresent(): void
    {
        /** @Given a POST request with a parsed JSON body */
        $request = new ServerRequest('POST', '/users')
            ->withParsedBody(['name' => 'John', 'email' => 'john@example.com']);

        /** @And a handler that returns a 201 response */
        $handler = new CapturingHandler(response: new Response(201));

        /** @And a logger that captures the request context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'request') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request context should contain the body */
        self::assertArrayHasKey('body', $capturedContext);
        self::assertSame('John', $capturedContext['body']['name']);
        self::assertSame('john@example.com', $capturedContext['body']['email']);
    }

    public function testLogsResponseBodyWhenPresent(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/users/1');

        /** @And a handler that returns a response with a JSON body */
        $responseBody = (string) json_encode(['id' => 1, 'name' => 'John']);
        $handler = new CapturingHandler(
            response: new Response(200, ['Content-Type' => 'application/json'], $responseBody)
        );

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response context should contain the decoded body */
        self::assertArrayHasKey('body', $capturedContext);
        self::assertSame(1, $capturedContext['body']['id']);
        self::assertSame('John', $capturedContext['body']['name']);
    }

    public function testLogsOmitsQueryParamsWhenAbsent(): void
    {
        /** @Given a GET request without query parameters */
        $request = new ServerRequest('GET', '/users');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the request context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'request') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request context should not contain query_parameters */
        self::assertArrayNotHasKey('query_parameters', $capturedContext);
    }

    public function testLogsOmitsRequestBodyWhenAbsent(): void
    {
        /** @Given a GET request without a body */
        $request = new ServerRequest('GET', '/users');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the request context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'request') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request context should not contain body */
        self::assertArrayNotHasKey('body', $capturedContext);
    }

    public function testLogsOmitsResponseBodyWhenEmpty(): void
    {
        /** @Given a DELETE request */
        $request = new ServerRequest('DELETE', '/users/1');

        /** @And a handler that returns a 204 No Content response */
        $handler = new CapturingHandler(response: new Response(204));

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response context should not contain body */
        self::assertArrayNotHasKey('body', $capturedContext);
    }

    public function testLogsRequestAndResponseOnSuccess(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/users');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200, [], '{"status":"ok"}'));

        /** @And a logger that expects to log request and response */
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::exactly(2))
            ->method('info')
            ->willReturnCallback(function (string $message, array $context): void {
                match ($message) {
                    'request'  => self::assertSame('GET', $context['method']),
                    'response' => self::assertSame(200, $context['status_code']),
                    default    => self::fail("Unexpected log message: $message")
                };
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then the response should be returned unchanged */
        self::assertSame(200, $actual->getStatusCode());
    }

    public function testLogsResponseIsReturnedUnchanged(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/data');

        /** @And a handler that returns a response with custom headers and body */
        $expectedResponse = new Response(
            200,
            ['X-Custom' => 'value', 'Content-Type' => 'application/json'],
            '{"data":"test"}'
        );
        $handler = new CapturingHandler(response: $expectedResponse);

        /** @And a logger */
        $logger = $this->createStub(LoggerInterface::class);

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then the response should be the exact same instance returned by the handler */
        self::assertSame($expectedResponse, $actual);

        /** @And the custom header should be preserved */
        self::assertSame('value', $actual->getHeaderLine('X-Custom'));
    }

    public function testLogsOmitsResponseBodyWhenNotJson(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/page');

        /** @And a handler that returns an HTML response */
        $handler = new CapturingHandler(
            response: new Response(200, ['Content-Type' => 'text/html'], '<h1>Hello</h1>')
        );

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response context should not contain body since it's not JSON */
        self::assertArrayNotHasKey('body', $capturedContext);
    }

    public function testLogsWithCorrelationIdWhenPresent(): void
    {
        /** @Given a correlation ID */
        $correlationId = $this->createStub(CorrelationId::class);
        $correlationId->method('toString')->willReturn('req-abc-123');

        /** @And a GET request carrying the correlation ID */
        $request = new ServerRequest('GET', '/users')
            ->withAttribute('correlationId', $correlationId);

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that expects correlated log() calls and no direct level methods */
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())->method('info');
        $logger->expects(self::never())->method('error');
        $logger->expects(self::exactly(2))
            ->method('log')
            ->with(
                'info',
                self::anything(),
                self::callback(function (array $context): bool {
                    return isset($context['correlation_id'])
                        && $context['correlation_id'] === 'req-abc-123';
                })
            );

        /** @And a middleware configured with the base logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);
        /** @Then the correlation ID is present in each log call context (verified by mock expectations) */
    }

    public function testLogsErrorLevelOnServerErrorResponse(): void
    {
        /** @Given a DELETE request */
        $request = new ServerRequest('DELETE', '/account/123');

        /** @And a handler that returns a 500 response */
        $handler = new CapturingHandler(
            response: new Response(500, [], '{"error":"Internal Server Error"}')
        );

        /** @And a logger that expects info for request and error for response */
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('info')
            ->with('request');

        $logger->expects(self::once())
            ->method('error')
            ->with(
                'response',
                self::callback(function (array $context): bool {
                    return $context['status_code'] === 500;
                })
            );

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then the response should be returned with status 500 */
        self::assertSame(500, $actual->getStatusCode());
    }

    public function testLogsResponseContextContainsDuration(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/health');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response context should contain a non-negative duration in milliseconds */
        self::assertArrayHasKey('duration_ms', $capturedContext);
        self::assertIsFloat($capturedContext['duration_ms']);
        self::assertGreaterThanOrEqual(0.0, $capturedContext['duration_ms']);
        self::assertLessThan(60000.0, $capturedContext['duration_ms']);
    }

    public function testBuilderThrowsWhenLoggerNotConfigured(): void
    {
        /** @Given a builder with no logger configured */
        $builder = LogMiddleware::create();

        /** @Then an exception indicating missing logger configuration is raised */
        $this->expectException(LoggerNotConfigured::class);
        $this->expectExceptionMessage('A Logger must be provided to build the LogMiddleware.');

        /** @When attempting to build the middleware */
        $builder->build();
    }

    public function testLogsWarningLevelOnClientErrorResponse(): void
    {
        /** @Given a POST request */
        $request = new ServerRequest('POST', '/users');

        /** @And a handler that returns a 422 response */
        $handler = new CapturingHandler(
            response: new Response(422, [], '{"error":"Unprocessable Entity"}')
        );

        /** @And a logger that expects info for request, warning for response, and no error */
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('info')
            ->with('request');

        $logger->expects(self::once())
            ->method('warning')
            ->with(
                'response',
                self::callback(function (array $context): bool {
                    return $context['status_code'] === 422;
                })
            );

        $logger->expects(self::never())->method('error');

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then the response should be returned with status 422 */
        self::assertSame(422, $actual->getStatusCode());
    }

    #[DataProvider('anyStatusDataProvider')]
    public function testIgnoredPathWhenProcessedThenNothingIsLogged(int $statusCode): void
    {
        /** @Given a health check request */
        $request = new ServerRequest('GET', '/health/readiness');

        /** @And a response with the status code of the data set */
        $response = new Response($statusCode);

        /** @And a handler that answers with that response */
        $handler = new CapturingHandler(response: $response);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware that never logs the health check paths */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withIgnoredPaths('/health/liveness', '/health/readiness')
            ->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then no entry is written */
        self::assertSame([], $logger->entries());

        /** @And the response of the handler is returned unchanged */
        self::assertSame($response, $actual);
    }

    public function testLogsWithBaseLoggerWhenCorrelationIdIsAbsent(): void
    {
        /** @Given a request without a correlation ID attribute */
        $request = new ServerRequest('GET', '/health');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that expects info to be called directly */
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::exactly(2))
            ->method('info')
            ->willReturnCallback(function (string $message): void {
                self::assertContains($message, ['request', 'response']);
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);
        /** @Then the base logger should have been used directly (verified by mock expectations) */
    }

    public function testBodyLimitWhenZeroThenOnlyTheBodySizeIsLogged(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/documents/1');

        /** @And a handler that returns a response whose JSON body is 8 bytes long */
        $handler = new CapturingHandler(response: new Response(200, [], '{"id":1}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock whose body limit is zero */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: 0)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response entry keeps no part of the body and carries the size of the whole body */
        self::assertSame(
            [
                'method'                    => 'GET',
                'uri'                       => '/documents/1',
                'status_code'               => 200,
                'duration_ms'               => 2.0,
                'body'                      => [],
                'body_truncated_from_bytes' => 8
            ],
            $logger->entries()[1]['context']
        );
    }

    public function testLogsRequestContextAlwaysContainsMethodAndUri(): void
    {
        /** @Given a PUT request to a specific URI */
        $request = new ServerRequest('PUT', '/orders/42');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the request context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'request') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the context should always contain method and uri */
        self::assertSame('PUT', $capturedContext['method']);
        self::assertSame('/orders/42', $capturedContext['uri']);
    }

    public function testResponseBodyWhenAtDefaultLimitThenLoggedWhole(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/documents/1');

        /** @And a handler that returns a response whose JSON body is 2048 bytes long, the default limit */
        $handler = new CapturingHandler(
            response: new Response(200, [], (string) json_encode(['text' => str_repeat('a', 2037)]))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and the default body limit */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response entry carries the whole body and no truncation marker */
        self::assertSame(
            [
                'method'      => 'GET',
                'uri'         => '/documents/1',
                'status_code' => 200,
                'duration_ms' => 2.0,
                'body'        => ['text' => str_repeat('a', 2037)]
            ],
            $logger->entries()[1]['context']
        );
    }

    public function testResponseBodyWhenExactlyAtLimitThenLoggedWhole(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/documents/1');

        /** @And a handler that returns a response whose JSON body is 44 bytes long */
        $handler = new CapturingHandler(
            response: new Response(200, [], '{"id":7,"text":"abcdefghijklmnopqrstuvwxyz"}')
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock whose body limit is 44 bytes */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: 44)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response entry carries the whole body and no truncation marker */
        self::assertSame(
            [
                'method'      => 'GET',
                'uri'         => '/documents/1',
                'status_code' => 200,
                'duration_ms' => 2.0,
                'body'        => ['id' => 7, 'text' => 'abcdefghijklmnopqrstuvwxyz']
            ],
            $logger->entries()[1]['context']
        );
    }

    public function testDurationIsComputedWithTwoDecimalPlacePrecision(): void
    {
        /** @Given a clock that advances by 1,267,000 nanoseconds per reading */
        $clock = new ClockFake(initial: 0, increment: 1_267_000);

        /** @And a GET request */
        $request = new ServerRequest('GET', '/health');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger and deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: $clock)
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the duration is 1.27 ms (1,267,000 ns rounded to two decimal places) */
        self::assertSame(1.27, $capturedContext['duration_ms']);
    }

    public function testRequestBodyWhenOverLimitThenTruncatedWithItsSize(): void
    {
        /** @Given a POST request whose parsed body is 37 bytes long once encoded */
        $request = new ServerRequest('POST', '/notes')
            ->withParsedBody(['note' => 'abcdefghijklmnopqrstuvwxyz']);

        /** @And a handler that returns a 201 response */
        $handler = new CapturingHandler(response: new Response(201));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 20 bytes */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: 20)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry carries an excerpt within 20 bytes and the size of the whole body */
        self::assertSame(
            [
                'method'                    => 'POST',
                'uri'                       => '/notes',
                'body'                      => ['note' => 'abcdef…'],
                'body_truncated_from_bytes' => 37
            ],
            $logger->entries()[0]['context']
        );
    }

    public function testLogsResponseBodyStreamRemainsReadableAfterLogging(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/users');

        /** @And a handler that returns a response with a JSON body */
        $bodyContent = '{"id":1}';
        $handler = new CapturingHandler(
            response: new Response(200, ['Content-Type' => 'application/json'], $bodyContent)
        );

        /** @And a logger */
        $logger = $this->createStub(LoggerInterface::class);

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, $handler);

        /** @Then the response body should still be fully readable after logging consumed it */
        self::assertSame($bodyContent, $actual->getBody()->__toString());
    }

    public function testBuildWhenBodyLimitIsNegativeThenBodyLimitOutOfRange(): void
    {
        /** @Given a builder configured with a logger and a negative body limit */
        $builder = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withBodyLimit(bytes: -1);

        /** @Then an exception indicating the body limit is out of range should be thrown */
        $this->expectException(BodyLimitOutOfRange::class);
        $this->expectExceptionMessage('Body limit must be zero or more bytes, got -1.');

        /** @When building the middleware */
        $builder->build();
    }

    public function testBuilderWhenNoPathsAreGivenThenEveryExchangeIsLogged(): void
    {
        /** @Given a health check request */
        $request = new ServerRequest('GET', '/health/readiness');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose path filters were given no paths */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withIgnoredPaths()
            ->withFailureOnlyPaths()
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry are both written */
        self::assertSame(['request', 'response'], array_column($logger->entries(), 'message'));
    }

    public function testPathInBothListsWhenResponseFailsThenNothingIsLogged(): void
    {
        /** @Given a health check request */
        $request = new ServerRequest('GET', '/health/readiness');

        /** @And a handler that returns a 503 response */
        $handler = new CapturingHandler(response: new Response(503));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware that lists the same path as ignored and as failure-only */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withIgnoredPaths('/health/readiness')
            ->withFailureOnlyPaths('/health/readiness')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then no entry is written, since ignoring the path takes precedence */
        self::assertSame([], $logger->entries());
    }

    public function testRequestBodyWhenNotValidUtf8ThenLoggedWithoutFailing(): void
    {
        /** @Given a POST request whose parsed body holds bytes that are not valid UTF-8 */
        $request = new ServerRequest('POST', '/notes')->withParsedBody(['note' => "\xB1\x31"]);

        /** @And a handler that returns a 201 response */
        $handler = new CapturingHandler(response: new Response(201));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with the default body limit */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry carries the body untouched */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/notes', 'body' => ['note' => "\xB1\x31"]],
            $logger->entries()[0]['context']
        );
    }

    #[DataProvider('overLimitBodyDataProvider')]
    public function testResponseBodyWhenOverLimitThenExcerptFitsWithinLimit(
        int $limit,
        array $body,
        array $excerpt,
        int $bytes
    ): void {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/documents/1');

        /** @And a handler that returns a response whose JSON body is longer than the limit of the data set */
        $handler = new CapturingHandler(response: new Response(200, [], (string) json_encode($body)));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and the body limit of the data set */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: $limit)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response entry carries the excerpt of the data set and the size of the whole body */
        self::assertSame(
            [
                'method'                    => 'GET',
                'uri'                       => '/documents/1',
                'status_code'               => 200,
                'duration_ms'               => 2.0,
                'body'                      => $excerpt,
                'body_truncated_from_bytes' => $bytes
            ],
            $logger->entries()[1]['context']
        );

        /** @And the excerpt, encoded the way a JSON logger writes it, stays within the limit */
        self::assertLessThanOrEqual(
            $limit,
            strlen((string) json_encode($excerpt, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
        );
    }

    public function testResponseBodyWhenOneByteOverDefaultLimitThenTruncated(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/documents/1');

        /** @And a handler that returns a response whose JSON body is 2049 bytes long, one over the default limit */
        $handler = new CapturingHandler(
            response: new Response(200, [], (string) json_encode(['text' => str_repeat('a', 2038)]))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and the default body limit */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response entry carries an excerpt cut to 2048 bytes and the size of the whole body */
        self::assertSame(
            [
                'method'                    => 'GET',
                'uri'                       => '/documents/1',
                'status_code'               => 200,
                'duration_ms'               => 2.0,
                'body'                      => ['text' => implode('', [str_repeat('a', 2034), '…'])],
                'body_truncated_from_bytes' => 2049
            ],
            $logger->entries()[1]['context']
        );
    }

    #[DataProvider('nonErrorStatusDataProvider')]
    public function testFailureOnlyPathWhenResponseSucceedsThenNothingIsLogged(int $statusCode): void
    {
        /** @Given a request to a periodic sweep route */
        $request = new ServerRequest('POST', '/v1/outbox/dispatches');

        /** @And a handler that answers with the status code of the data set, outside the error range */
        $handler = new CapturingHandler(response: new Response($statusCode));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware that logs the sweep route only when it fails */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then no entry is written */
        self::assertSame([], $logger->entries());
    }

    public function testTruncatedBodyWhenLoggerRedactsFieldsThenExcerptIsRedacted(): void
    {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/legal-acceptances/1');

        /** @And a handler that returns a response with an email and a text, 64 bytes long in all */
        $handler = new CapturingHandler(
            response: new Response(200, [], '{"email":"john@example.com","text":"abcdefghijklmnopqrstuvwxyz"}')
        );

        /** @And a logger that masks every email field before writing the entry */
        $logger = new RedactingLogger();

        /** @And a middleware with a deterministic clock whose body limit is 50 bytes */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: 50)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the excerpt keeps its fields, so the email is masked by the logger and the text is cut */
        self::assertSame(
            [
                'method'                    => 'GET',
                'uri'                       => '/legal-acceptances/1',
                'status_code'               => 200,
                'duration_ms'               => 2.0,
                'body'                      => ['email' => '***', 'text' => 'abcdefghi…'],
                'body_truncated_from_bytes' => 64
            ],
            $logger->entries()[1]['context']
        );
    }

    public function testFailureOnlyPathWhenCorrelationIdIsPresentThenEntriesCarryIt(): void
    {
        /** @Given a correlation ID */
        $correlationId = $this->createStub(CorrelationId::class);
        $correlationId->method('toString')->willReturn('req-abc-123');

        /** @And a request to a periodic sweep route carrying the correlation ID */
        $request = new ServerRequest('POST', '/v1/outbox/dispatches')
            ->withAttribute('correlationId', $correlationId);

        /** @And a handler that returns a 500 response */
        $handler = new CapturingHandler(response: new Response(500));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock that logs the sweep route only when it fails */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry both carry the correlation ID */
        self::assertSame(
            [
                [
                    'level'   => 'info',
                    'message' => 'request',
                    'context' => [
                        'method'         => 'POST',
                        'uri'            => '/v1/outbox/dispatches',
                        'correlation_id' => 'req-abc-123'
                    ]
                ],
                [
                    'level'   => 'error',
                    'message' => 'response',
                    'context' => [
                        'method'         => 'POST',
                        'uri'            => '/v1/outbox/dispatches',
                        'status_code'    => 500,
                        'duration_ms'    => 2.0,
                        'correlation_id' => 'req-abc-123'
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    #[DataProvider('responseLevelDataProvider')]
    public function testResponseWhenStatusCodeIsInRangeThenLoggedAtLevelOfThatRange(
        int $statusCode,
        string $level
    ): void {
        /** @Given a GET request */
        $request = new ServerRequest('GET', '/v1/orders');

        /** @And a handler that answers with the status code of the data set */
        $handler = new CapturingHandler(response: new Response($statusCode));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry is logged at info and the response entry at the level of the status range */
        self::assertSame(['info', $level], array_column($logger->entries(), 'level'));
    }

    public function testBuildWhenOnlyClockAndLoggerAreGivenThenEveryExchangeIsLogged(): void
    {
        /** @Given a health check request */
        $request = new ServerRequest('GET', '/health/readiness');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware built from a clock and a logger only, as before path filters existed */
        $middleware = LogMiddleware::build(clock: new ClockFake(initial: 0, increment: 2_000_000), logger: $logger);

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry are both written */
        self::assertSame(['request', 'response'], array_column($logger->entries(), 'message'));
    }

    #[DataProvider('partialMatchDataProvider')]
    public function testIgnoredPathsWhenPathOnlyPartiallyMatchesThenExchangeIsLogged(string $path): void
    {
        /** @Given a request whose path only partially matches the ignored path */
        $request = new ServerRequest('GET', $path);

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware that never logs the readiness path */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withIgnoredPaths('/health/readiness')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry are both written */
        self::assertSame(['request', 'response'], array_column($logger->entries(), 'message'));
    }

    #[DataProvider('statusAndLevelDataProvider')]
    public function testUnlistedPathWhenPathsAreConfiguredThenExchangeIsLoggedAsBefore(
        int $statusCode,
        string $level
    ): void {
        /** @Given a request to a route that no path filter lists */
        $request = new ServerRequest('GET', '/v1/orders');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a handler that writes its own entry and answers with the status code of the data set */
        $handler = new LoggingHandler(logger: $logger, response: new Response($statusCode));

        /** @And a middleware with a deterministic clock, an ignored path, and a failure-only path */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withIgnoredPaths('/health/readiness')
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry precedes the handler and the response entry follows it at the expected level */
        self::assertSame(
            [
                [
                    'level'   => 'info',
                    'message' => 'request',
                    'context' => ['method' => 'GET', 'uri' => '/v1/orders']
                ],
                [
                    'level'   => 'info',
                    'message' => 'handled',
                    'context' => []
                ],
                [
                    'level'   => $level,
                    'message' => 'response',
                    'context' => [
                        'method'      => 'GET',
                        'uri'         => '/v1/orders',
                        'status_code' => $statusCode,
                        'duration_ms' => 2.0
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    #[DataProvider('errorStatusDataProvider')]
    public function testFailureOnlyPathWhenResponseFailsThenRequestAndResponseAreLogged(
        int $statusCode,
        string $level
    ): void {
        /** @Given a request to a periodic sweep route carrying query parameters and a body */
        $request = new ServerRequest('POST', '/v1/outbox/dispatches?batch=10')
            ->withQueryParams(['batch' => '10'])
            ->withParsedBody(['cycle' => 'weekly']);

        /** @And a handler that answers with the error status code of the data set and a JSON body */
        $handler = new CapturingHandler(response: new Response($statusCode, [], '{"reason":"dispatch failed"}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock that logs the sweep route only when it fails */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry are written with the context and level any other path gets */
        self::assertSame(
            [
                [
                    'level'   => 'info',
                    'message' => 'request',
                    'context' => [
                        'method'           => 'POST',
                        'uri'              => '/v1/outbox/dispatches',
                        'query_parameters' => ['batch' => '10'],
                        'body'             => ['cycle' => 'weekly']
                    ]
                ],
                [
                    'level'   => $level,
                    'message' => 'response',
                    'context' => [
                        'method'           => 'POST',
                        'uri'              => '/v1/outbox/dispatches',
                        'query_parameters' => ['batch' => '10'],
                        'status_code'      => $statusCode,
                        'duration_ms'      => 2.0,
                        'body'             => ['reason' => 'dispatch failed']
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    public function testFailureOnlyPathWhenResponseFailsThenRequestIsLoggedAfterHandler(): void
    {
        /** @Given a request to a periodic sweep route */
        $request = new ServerRequest('POST', '/v1/outbox/dispatches');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a handler that writes its own entry and returns a 500 response */
        $handler = new LoggingHandler(logger: $logger, response: new Response(500));

        /** @And a middleware that logs the sweep route only when it fails */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry follows the entry of the handler and precedes the response entry */
        self::assertSame(['handled', 'request', 'response'], array_column($logger->entries(), 'message'));
    }

    public function testLogsResponseContextAlwaysContainsMethodUriStatusCodeAndDuration(): void
    {
        /** @Given a PATCH request */
        $request = new ServerRequest('PATCH', '/items/7');

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures the response context */
        $logger = $this->createStub(LoggerInterface::class);

        $capturedContext = [];

        $logger->method('info')
            ->willReturnCallback(function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'response') {
                    $capturedContext = $context;
                }
            });

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the response context should contain all required keys */
        self::assertSame('PATCH', $capturedContext['method']);
        self::assertSame('/items/7', $capturedContext['uri']);
        self::assertSame(200, $capturedContext['status_code']);
        self::assertArrayHasKey('duration_ms', $capturedContext);
    }

    #[DataProvider('partialMatchDataProvider')]
    public function testFailureOnlyPathsWhenPathOnlyPartiallyMatchesThenExchangeIsLogged(string $path): void
    {
        /** @Given a request whose path only partially matches the failure-only path */
        $request = new ServerRequest('GET', $path);

        /** @And a handler that returns a successful response */
        $handler = new CapturingHandler(response: new Response(200));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware that logs the readiness path only when it fails */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withFailureOnlyPaths('/health/readiness')
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the request entry and the response entry are both written */
        self::assertSame(['request', 'response'], array_column($logger->entries(), 'message'));
    }

    public static function anyStatusDataProvider(): array
    {
        return [
            'OK'                  => [200],
            'No content'          => [204],
            'Not found'           => [404],
            'Service unavailable' => [503]
        ];
    }

    public static function errorStatusDataProvider(): array
    {
        return [
            'Bad request'           => [400, 'warning'],
            'Not found'             => [404, 'warning'],
            'Unprocessable entity'  => [422, 'warning'],
            'Highest client error'  => [499, 'warning'],
            'Internal server error' => [500, 'error'],
            'Service unavailable'   => [503, 'error']
        ];
    }

    public static function partialMatchDataProvider(): array
    {
        return [
            'Prefix of the listed path'          => ['/health'],
            'Suffix of the listed path'          => ['/readiness'],
            'Listed path with a trailing slash'  => ['/health/readiness/'],
            'Listed path followed by a segment'  => ['/health/readiness/details'],
            'Listed path in another letter case' => ['/HEALTH/READINESS']
        ];
    }

    public static function overLimitBodyDataProvider(): array
    {
        return [
            'String cut after a field that fits'            => [
                'limit'   => 30,
                'body'    => ['id' => 7, 'text' => 'abcdefghijklmnopqrstuvwxyz'],
                'excerpt' => ['id' => 7, 'text' => 'abcdefghi…'],
                'bytes'   => 44
            ],
            'List element that fits exactly'                => [
                'limit'   => 17,
                'body'    => [1000000, 2000000, 3000000],
                'excerpt' => [1000000, 2000000],
                'bytes'   => 25
            ],
            'Number that does not fit'                      => [
                'limit'   => 23,
                'body'    => [1000000, 2000000, 3000000],
                'excerpt' => [1000000, 2000000],
                'bytes'   => 25
            ],
            'Nested object cut inside'                      => [
                'limit'   => 25,
                'body'    => ['data' => ['name' => 'abcdefghij']],
                'excerpt' => ['data' => ['name' => 'ab…']],
                'bytes'   => 30
            ],
            'Nested object with room for its brackets only' => [
                'limit'   => 18,
                'body'    => ['a' => 'xyz', 'b' => ['c' => 'd']],
                'excerpt' => ['a' => 'xyz', 'b' => []],
                'bytes'   => 25
            ],
            'String with room for the ellipsis only'        => [
                'limit'   => 21,
                'body'    => ['a' => 'xyz', 'b' => 'long text'],
                'excerpt' => ['a' => 'xyz', 'b' => '…'],
                'bytes'   => 27
            ],
            'String without room for the ellipsis'          => [
                'limit'   => 20,
                'body'    => ['a' => 'xyz', 'b' => 'long text'],
                'excerpt' => ['a' => 'xyz'],
                'bytes'   => 27
            ],
            'Numeric keys counted as quoted names'          => [
                'limit'   => 22,
                'body'    => ['10' => 'abcdef', '20' => 'ghijkl'],
                'excerpt' => [10 => 'abcdef'],
                'bytes'   => 29
            ],
            'Two-byte character kept whole'                 => [
                'limit'   => 18,
                'body'    => ['text' => 'aaéaaaa'],
                'excerpt' => ['text' => 'aaé…'],
                'bytes'   => 19
            ],
            'Two-byte character left out whole'             => [
                'limit'   => 17,
                'body'    => ['text' => 'aaéaaaa'],
                'excerpt' => ['text' => 'aa…'],
                'bytes'   => 19
            ],
            'Four-byte character left out whole'            => [
                'limit'   => 19,
                'body'    => ['text' => 'ab😀cdef'],
                'excerpt' => ['text' => 'ab…'],
                'bytes'   => 21
            ],
            'Escaped characters counted at encoded size'    => [
                'limit'   => 18,
                'body'    => ['text' => '"q"rstuvwxyz'],
                'excerpt' => ['text' => '"q…'],
                'bytes'   => 25
            ],
            'Escape sequence left out whole'                => [
                'limit'   => 20,
                'body'    => ['text' => "ab\x1Fcdefgh"],
                'excerpt' => ['text' => 'ab…'],
                'bytes'   => 25
            ],
            'Escape sequence kept whole'                    => [
                'limit'   => 22,
                'body'    => ['text' => "ab\x1Fcdefgh"],
                'excerpt' => ['text' => "ab\x1F…"],
                'bytes'   => 25
            ],
            'Backslash before a letter kept whole'          => [
                'limit'   => 18,
                'body'    => ['text' => '\\u12345678'],
                'excerpt' => ['text' => '\\u1…'],
                'bytes'   => 22
            ],
            'Second backslash left out whole'               => [
                'limit'   => 17,
                'body'    => ['text' => '\\\\abcdef'],
                'excerpt' => ['text' => '\\…'],
                'bytes'   => 21
            ],
            'Character cut by an escape left out whole'     => [
                'limit'   => 18,
                'body'    => ['text' => '"aébcdef'],
                'excerpt' => ['text' => '"a…'],
                'bytes'   => 21
            ],
            'Long run of backslashes cut at an odd one'     => [
                'limit'   => 60017,
                'body'    => ['text' => str_repeat('\\', 40000)],
                'excerpt' => ['text' => implode('', [str_repeat('\\', 30001), '…'])],
                'bytes'   => 80011
            ],
            'Short field before a long one, far inside'     => [
                'limit'   => 40,
                'body'    => ['a' => ['b' => ['id' => 7, 'text' => str_repeat('x', 60)]]],
                'excerpt' => ['a' => ['b' => ['id' => 7, 'text' => 'xxxxxxx…']]],
                'bytes'   => 90
            ],
            'Sibling after a cut field left out'            => [
                'limit'   => 26,
                'body'    => ['a' => ['long' => 'abcdefghij', 'b' => 1], 'c' => 2],
                'excerpt' => ['a' => ['long' => 'abcdef…']],
                'bytes'   => 39
            ]
        ];
    }

    public static function responseLevelDataProvider(): array
    {
        return [
            'OK'                            => [200, 'info'],
            'Found'                         => [302, 'info'],
            'Highest redirection'           => [399, 'info'],
            'Bad request'                   => [400, 'warning'],
            'Unauthorized'                  => [401, 'warning'],
            'Not found'                     => [404, 'warning'],
            'Unprocessable entity'          => [422, 'warning'],
            'Highest client error'          => [499, 'warning'],
            'Internal server error'         => [500, 'error'],
            'Service unavailable'           => [503, 'error'],
            'Network authentication needed' => [511, 'error']
        ];
    }

    public static function nonErrorStatusDataProvider(): array
    {
        return [
            'OK'                  => [200],
            'Created'             => [201],
            'No content'          => [204],
            'Found'               => [302],
            'Highest redirection' => [399]
        ];
    }

    public static function statusAndLevelDataProvider(): array
    {
        return [
            'Successful response' => [200, 'info'],
            'Client error'        => [422, 'warning'],
            'Server error'        => [500, 'error']
        ];
    }
}
