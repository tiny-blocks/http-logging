<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareTargetTest extends TestCase
{
    #[DataProvider('methodDataProvider')]
    public function testMethodWhenNotAWellKnownOneThenLoggedAsReceived(string $method): void
    {
        /** @Given a request with the method of the data set */
        $request = new ServerRequest($method, '/orders');

        /** @And a response to be returned by the handler */
        $response = new Response(405);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then the request entry and the response entry carry the method as it was received */
        self::assertSame(
            [$method, $method],
            array_column(array_column($logger->entries(), 'context'), 'method')
        );

        /** @And the response of the handler is returned */
        self::assertSame($response, $actual);
    }

    public function testUriWhenItCarriesSecretsThenOnlySchemeHostPortAndPathAreLogged(): void
    {
        /** @Given a request whose URI has a user, a password, a query, and a fragment */
        $request = new ServerRequest('GET', 'https://bob:s3cret@api.example.com:8443/orders?token=abc&page=2#top');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the query is logged in both entries by field name, and never as part of the URI */
        self::assertSame(
            [
                [
                    'level'   => 'info',
                    'message' => 'request',
                    'context' => [
                        'method'           => 'GET',
                        'uri'              => 'https://api.example.com:8443/orders',
                        'query_parameters' => ['token' => 'abc', 'page' => '2']
                    ]
                ],
                [
                    'level'   => 'info',
                    'message' => 'response',
                    'context' => [
                        'method'           => 'GET',
                        'uri'              => 'https://api.example.com:8443/orders',
                        'query_parameters' => ['token' => 'abc', 'page' => '2'],
                        'status_code'      => 200,
                        'duration_ms'      => 2.0
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    public function testQueryParametersWhenGivenByTheRequestThenPreferredToTheOnesOfTheUri(): void
    {
        /** @Given a request whose query parameters differ from the query of its URI */
        $request = new ServerRequest('GET', '/orders?page=1')->withQueryParams(['page' => '2']);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the query parameters of the request */
        self::assertSame(
            ['method' => 'GET', 'uri' => '/orders', 'query_parameters' => ['page' => '2']],
            $logger->entries()[0]['context']
        );
    }

    public static function methodDataProvider(): array
    {
        return [
            'Purge'          => ['PURGE'],
            'Query'          => ['QUERY'],
            'Propfind'       => ['PROPFIND'],
            'Lower case get' => ['get']
        ];
    }
}
