<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use ErrorException;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Logging\Exceptions\QueryLimitOutOfRange;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareQueryTest extends TestCase
{
    #[DataProvider('defaultLimitDataProvider')]
    public function testQueryWhenNoLimitIsGivenThenCutPast2048Bytes(int $letters, array $expected): void
    {
        /** @Given a request with a query parameter of as many letters as the data set tells */
        $request = new ServerRequest('GET', '/orders')->withQueryParams(['q' => str_repeat('a', $letters)]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry is the one of the data set */
        self::assertSame(['method' => 'GET', 'uri' => '/orders', ...$expected], $logger->entries()[0]['context']);
    }

    #[DataProvider('queryLimitDataProvider')]
    public function testQueryWhenALimitIsGivenThenBothEntriesHaveWhatFits(int $limit, array $expected): void
    {
        /** @Given a request whose query is 28 bytes long as JSON */
        $request = new ServerRequest('GET', '/orders?page=2&name=abcdef');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and the query limit of the data set */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withQueryLimit(queryLimitInBytes: $limit)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then both entries have the query of the data set */
        self::assertSame(
            [
                ['method' => 'GET', 'uri' => '/orders', ...$expected],
                [
                    'method'      => 'GET',
                    'uri'         => '/orders',
                    ...$expected,
                    'status_code' => 200,
                    'duration_ms' => 2.0
                ]
            ],
            array_column($logger->entries(), 'context')
        );
    }

    public function testQueryLimitWhenZeroThenARequestWithoutQueryHasNoSign(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose query limit is zero */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withQueryLimit(queryLimitInBytes: 0)
            ->build();

        /** @When the middleware processes a request without a query */
        $middleware->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @Then the request entry has nothing about a query */
        self::assertSame(['method' => 'GET', 'uri' => '/orders'], $logger->entries()[0]['context']);
    }

    public function testBuildWhenQueryLimitIsNegativeThenQueryLimitOutOfRange(): void
    {
        /** @Given a builder configured with a logger and a negative query limit */
        $builder = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withQueryLimit(queryLimitInBytes: -1);

        /** @Then an exception indicating that the query limit is out of range is raised */
        $this->expectException(QueryLimitOutOfRange::class);
        $this->expectExceptionMessage('Query limit must be zero or more bytes, got -1.');

        /** @When building the middleware */
        $builder->build();
    }

    public function testQueryWhenItHasTooManyParametersThenTheOnesReadAreLogged(): void
    {
        /** @Given a request with 1001 query parameters, one more than PHP reads */
        $request = new ServerRequest('DELETE', sprintf('/orders/1?%s', str_repeat('p[]&', 1001)));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with room for every parameter */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withQueryLimit(queryLimitInBytes: 100_000)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the 1000 parameters that PHP read, and no warning was raised */
        self::assertSame(
            ['p' => array_fill(0, 1000, '')],
            $logger->entries()[0]['context']['query_parameters']
        );
    }

    public function testQueryWhenWarningsAreRaisedAsExceptionsThenBothEntriesAreWritten(): void
    {
        /** @Given a request with 1001 query parameters, one more than PHP reads */
        $request = new ServerRequest('DELETE', sprintf('/orders/1?%s', str_repeat('p&', 1001)));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @And an application that raises every warning as an exception, the silenced ones too */
        set_error_handler(static fn(int $severity, string $message): bool => throw new ErrorException(
            message: $message,
            severity: $severity
        ));

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());
        restore_error_handler();

        /** @Then both entries are written and say that the query could not be read */
        self::assertSame(
            [
                ['method' => 'DELETE', 'uri' => '/orders/1', 'query_parameters_omitted' => 'unreadable'],
                [
                    'method'                   => 'DELETE',
                    'uri'                      => '/orders/1',
                    'query_parameters_omitted' => 'unreadable',
                    'status_code'              => 200,
                    'duration_ms'              => 2.0
                ]
            ],
            array_column($logger->entries(), 'context')
        );
    }

    public static function queryLimitDataProvider(): array
    {
        return [
            'Nothing fits' => [
                'limit'    => 0,
                'expected' => ['query_parameters_truncated_from_bytes' => 28]
            ],
            'Cut'          => [
                'limit'    => 27,
                'expected' => [
                    'query_parameters'                      => ['page' => '2', 'name' => 'ab…'],
                    'query_parameters_truncated_from_bytes' => 28
                ]
            ],
            'Whole'        => [
                'limit'    => 28,
                'expected' => ['query_parameters' => ['page' => '2', 'name' => 'abcdef']]
            ]
        ];
    }

    public static function defaultLimitDataProvider(): array
    {
        return [
            'At the limit'  => [
                'letters'  => 2040,
                'expected' => ['query_parameters' => ['q' => str_repeat('a', 2040)]]
            ],
            'One byte over' => [
                'letters'  => 2041,
                'expected' => [
                    'query_parameters'                      => ['q' => sprintf('%s…', str_repeat('a', 2037))],
                    'query_parameters_truncated_from_bytes' => 2049
                ]
            ]
        ];
    }
}
