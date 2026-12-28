<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareRequestFieldsTest extends TestCase
{
    public function testRequestFieldsWhenPathIsIgnoredThenNeverRead(): void
    {
        /** @Given a source of fields */
        $fields = new TenantFields();

        /** @And a middleware that never logs the path */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withIgnoredPaths('/health')
            ->withRequestFields(requestFields: $fields)
            ->build();

        /** @When the middleware processes a request to that path */
        $middleware->process(new ServerRequest('GET', '/health'), new CapturingHandler());

        /** @Then the fields were not read */
        self::assertSame(0, $fields->readings());
    }

    public function testRequestFieldsWhenReadThenBothEntriesHaveThem(): void
    {
        /** @Given a source of fields that reads the tenant of the request */
        $fields = new TenantFields();

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and that source of fields */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withRequestFields(requestFields: $fields)
            ->build();

        /** @When the middleware processes a request of a tenant */
        $middleware->process(
            new ServerRequest('POST', '/orders', ['X-Tenant' => 'acme'], '{"id":1}'),
            new CapturingHandler()
        );

        /** @Then both entries have the tenant after their own fields */
        self::assertSame(
            [
                ['method' => 'POST', 'uri' => '/orders', 'body' => ['id' => 1], 'tenant' => 'acme'],
                [
                    'method'      => 'POST',
                    'uri'         => '/orders',
                    'status_code' => 200,
                    'duration_ms' => 2.0,
                    'tenant'      => 'acme'
                ]
            ],
            array_column($logger->entries(), 'context')
        );

        /** @And the fields were read once */
        self::assertSame(1, $fields->readings());
    }

    public function testRequestFieldsWhenReadingFailsThenOnlyTheyAreLost(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose source of fields fails */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withRequestFields(requestFields: new FailingFields())
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @Then both entries have every other field and say that these could not be read */
        self::assertSame(
            [
                ['method' => 'GET', 'uri' => '/orders', 'request_fields_omitted' => 'unreadable'],
                [
                    'method'                 => 'GET',
                    'uri'                    => '/orders',
                    'status_code'            => 200,
                    'duration_ms'            => 2.0,
                    'request_fields_omitted' => 'unreadable'
                ]
            ],
            array_column($logger->entries(), 'context')
        );
    }

    public function testRequestFieldsWhenLongerThanTheQueryLimitThenCutToFit(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a query limit of 24 bytes and fields 34 bytes long */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withQueryLimit(queryLimitInBytes: 24)
            ->withRequestFields(requestFields: new FixedFields(fields: ['agent' => 'abcdefghijklmnopqrstuv']))
            ->build();

        /** @When the middleware processes a request whose query fits the limit */
        $middleware->process(new ServerRequest('GET', '/orders?page=2'), new CapturingHandler());

        /** @Then the request entry has the query whole, the fields cut, and the size they had */
        self::assertSame(
            [
                'method'                              => 'GET',
                'uri'                                 => '/orders',
                'query_parameters'                    => ['page' => '2'],
                'request_fields_truncated_from_bytes' => 34,
                'agent'                               => 'abcdefghi…'
            ],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestFieldsWhenTheirKeysAreIntegersThenTheyAreKept(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose added fields have integer keys */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withRequestFields(requestFields: new FixedFields(fields: [7 => 'seven']))
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @Then the request entry has them under the same keys */
        self::assertSame(
            ['method' => 'GET', 'uri' => '/orders', 7 => 'seven'],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestFieldsWhenAnEntryHasTheFieldThenItIsNotReplaced(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose added fields have names of the entries */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withRequestFields(
                requestFields: new FixedFields(fields: ['uri' => '/other', 'method' => 'PUT', 'status_code' => 0])
            )
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @Then the response entry has the fields of the exchange */
        self::assertSame(
            ['method' => 'GET', 'uri' => '/orders', 'status_code' => 200, 'duration_ms' => 2.0],
            $logger->entries()[1]['context']
        );
    }

    public function testRequestFieldsWhenTheBodyIsNotSeekableThenTheyAreLogged(): void
    {
        /** @Given a request whose body can be read only once */
        $request = new ServerRequest('POST', '/orders', ['X-Tenant' => 'acme'])
            ->withBody(new NoSeekStream(Utils::streamFor('{"id":1}')));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose source of fields reads the tenant of the request */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withRequestFields(requestFields: new TenantFields())
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the added field */
        self::assertSame('acme', $logger->entries()[0]['context']['tenant']);
    }

    public function testRequestFieldsWhenTheyReadTheBodyThenTheHandlerStillHasIt(): void
    {
        /** @Given a request with a body */
        $request = new ServerRequest('POST', '/orders', [], '{"id":1}');

        /** @And a middleware whose source of fields reads the body to its end */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withRequestFields(requestFields: new SignedFields())
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the body is still at its start */
        self::assertSame('{"id":1}', $request->getBody()->getContents());
    }

    public function testRequestFieldsWhenReplacedOnAMiddlewareThenTheOriginalHasNone(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware without added fields */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @And a request already processed by a copy of it with added fields */
        $middleware
            ->withRequestFields(requestFields: new FixedFields(fields: ['tenant' => 'acme']))
            ->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders'), new CapturingHandler());

        /** @Then only the request entry of the copy has the added field */
        self::assertSame(
            [
                ['method' => 'GET', 'uri' => '/orders', 'tenant' => 'acme'],
                ['method' => 'GET', 'uri' => '/orders']
            ],
            [$logger->entries()[0]['context'], $logger->entries()[2]['context']]
        );
    }

    public function testRequestFieldsWhenTheSourceNamesItsParameterThenTheyAreLogged(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose source of fields gives its parameter a name of its own */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withRequestFields(requestFields: new SignedFields())
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('POST', '/orders', [], '{"id":1}'), new CapturingHandler());

        /** @Then the request entry has the added field */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body' => ['id' => 1], 'signature' => hash('crc32b', '{"id":1}')],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestFieldsWhenReplacedOnAMiddlewareThenTheOtherOptionsAreKept(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware built in one call with a body limit and an ignored path */
        $middleware = LogMiddleware::build(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: $logger,
            bodyLimit: 0,
            ignoredPaths: ['/health']
        );

        /** @And a copy of it with a query limit and added fields */
        $copy = $middleware
            ->withQueryLimit(queryLimitInBytes: 12)
            ->withRequestFields(requestFields: new FixedFields(fields: ['tenant' => 1]))
            ->withQueryLimit(queryLimitInBytes: 13);

        /** @And a request to the ignored path already processed by the copy */
        $copy->process(new ServerRequest('GET', '/health'), new CapturingHandler());

        /** @When the copy processes a request to another path */
        $copy->process(
            new ServerRequest('GET', '/orders?q=abcdefgh'),
            new CapturingHandler(response: new Response(200, [], '{"id":1}'))
        );

        /** @Then the entries follow every option */
        self::assertSame(
            [
                [
                    'method'                                => 'GET',
                    'uri'                                   => '/orders',
                    'query_parameters'                      => ['q' => 'ab…'],
                    'query_parameters_truncated_from_bytes' => 16,
                    'tenant'                                => 1
                ],
                [
                    'method'                                => 'GET',
                    'uri'                                   => '/orders',
                    'query_parameters'                      => ['q' => 'ab…'],
                    'query_parameters_truncated_from_bytes' => 16,
                    'status_code'                           => 200,
                    'duration_ms'                           => 2.0,
                    'body_truncated_from_bytes'             => 8,
                    'tenant'                                => 1
                ]
            ],
            array_column($logger->entries(), 'context')
        );
    }
}
