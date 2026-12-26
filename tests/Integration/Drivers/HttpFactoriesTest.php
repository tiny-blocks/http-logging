<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Integration\Drivers;

use GuzzleHttp\Psr7\HttpFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Test\TinyBlocks\Http\Logging\Unit\CapturingHandler;
use Test\TinyBlocks\Http\Logging\Unit\CapturingLogger;
use TinyBlocks\Http\Logging\LogMiddleware;

final class HttpFactoriesTest extends TestCase
{
    #[DataProvider('httpFactoriesDataProvider')]
    public function testExchangeWhenItsBodiesArePipesThenBothAreLeftUntouched(
        StreamFactoryInterface $streams,
        ResponseFactoryInterface $responses,
        ServerRequestFactoryInterface $requests
    ): void {
        /** @Given a request whose body is a pipe */
        $request = $requests->createServerRequest('POST', '/reports')
            ->withBody($streams->createStreamFromResource(popen('echo request', 'r')));

        /** @And a response whose body is a pipe */
        $response = $responses->createResponse()
            ->withBody($streams->createStreamFromResource(popen('echo response', 'r')));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then both entries say why the body is not there */
        self::assertSame(
            ['not_seekable', 'not_seekable'],
            array_column(array_column($logger->entries(), 'context'), 'body_omitted')
        );

        /** @And both pipes still hold all of their content */
        self::assertSame(
            ["request\n", "response\n"],
            [$request->getBody()->getContents(), $actual->getBody()->getContents()]
        );
    }

    #[DataProvider('httpFactoriesDataProvider')]
    public function testExchangeWhenItsUriHasUserInfoAndItsBodiesAreJsonThenOnlyTheBodiesAreLogged(
        StreamFactoryInterface $streams,
        ResponseFactoryInterface $responses,
        ServerRequestFactoryInterface $requests
    ): void {
        /** @Given a request with a user and a password in its URI, an uncommon method, and a JSON body */
        $request = $requests->createServerRequest('QUERY', 'https://bob:s3cret@api.example.com/orders')
            ->withBody($streams->createStream('{"page":1}'));

        /** @And a response with a JSON body */
        $response = $responses->createResponse()->withBody($streams->createStream('{"total":2}'));

        /** @And the body of the request at its fourth byte */
        $request->getBody()->seek(4);

        /** @And the body of the response at its fourth byte */
        $response->getBody()->seek(4);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then the request entry carries the method, the URI without the user, and the body */
        self::assertSame(
            ['method' => 'QUERY', 'uri' => 'https://api.example.com/orders', 'body' => ['page' => 1]],
            $logger->entries()[0]['context']
        );

        /** @And the response entry carries its body */
        self::assertSame(['total' => 2], $logger->entries()[1]['context']['body']);

        /** @And both bodies are still at their fourth byte */
        self::assertSame([4, 4], [$request->getBody()->tell(), $response->getBody()->tell()]);
    }

    public static function httpFactoriesDataProvider(): array
    {
        return [
            'Slim'   => [new StreamFactory(), new ResponseFactory(), new ServerRequestFactory()],
            'Guzzle' => [new HttpFactory(), new HttpFactory(), new HttpFactory()],
            'Nyholm' => [new Psr17Factory(), new Psr17Factory(), new Psr17Factory()]
        ];
    }
}
