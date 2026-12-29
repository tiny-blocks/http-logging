<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Integration\Drivers\Slim;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Http\ServerRequest;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Factory\UriFactory;
use Slim\Psr7\Stream;
use Test\TinyBlocks\Http\Logging\Unit\CapturingHandler;
use Test\TinyBlocks\Http\Logging\Unit\CapturingLogger;
use TinyBlocks\Http\Logging\LogMiddleware;

final class SlimTest extends TestCase
{
    public function testBasicAuthenticationWhenSentThenItsCredentialsAreNotLogged(): void
    {
        /** @Given the URI Slim builds for a request with basic authentication */
        $uri = new UriFactory()->createFromGlobals([
            'HTTP_HOST'     => 'api.example.com',
            'REQUEST_URI'   => '/orders?page=2',
            'QUERY_STRING'  => 'page=2',
            'PHP_AUTH_PW'   => 's3cret',
            'PHP_AUTH_USER' => 'bob'
        ]);

        /** @And a request to that URI */
        $request = new ServerRequestFactory()->createServerRequest('GET', $uri);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has neither the user nor the password */
        self::assertSame(
            ['method' => 'GET', 'uri' => 'http://api.example.com/orders', 'query_parameters' => ['page' => '2']],
            $logger->entries()[0]['context']
        );

        /** @And the response entry has the same URI */
        self::assertSame('http://api.example.com/orders', $logger->entries()[1]['context']['uri']);
    }

    #[DataProvider('decoratedBodyDataProvider')]
    public function testDecoratedRequestWhenItsBodyIsSeekableThenItsPositionIsKept(
        string $content,
        string $contentType,
        array $expected
    ): void {
        /** @Given a request that parses the content of the data set only when its fields are asked for */
        $request = new ServerRequest(
            new ServerRequestFactory()
                ->createServerRequest('POST', '/orders')
                ->withHeader('Content-Type', $contentType)
                ->withBody(new StreamFactory()->createStream($content))
        );

        /** @And its body at the third byte */
        $request->getBody()->seek(3);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry is the one of the data set */
        self::assertSame(['method' => 'POST', 'uri' => '/orders', ...$expected], $logger->entries()[0]['context']);

        /** @And the body is still at its third byte */
        self::assertSame(3, $request->getBody()->tell());
    }

    public function testRequestWhenItsBodyWasReadBeforeThenTheHandlerReceivesItOnce(): void
    {
        /** @Given a body that keeps a copy of what is read, as Slim creates it from php://input */
        $body = new Stream(fopen('data://text/plain,{"id":1}', 'r'), new Stream(fopen('php://temp', 'wb+')));

        /** @And a request with that body, whose fields the framework already parsed */
        $request = new ServerRequestFactory()
            ->createServerRequest('POST', '/orders')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($body)
            ->withParsedBody(json_decode((string) $body, true));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the body has its content once */
        self::assertSame('{"id":1}', (string) $request->getBody());

        /** @And the request entry has its fields */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body' => ['id' => 1]],
            $logger->entries()[0]['context']
        );
    }

    public function testDecoratedRequestWhenItsBodyIsAPipeThenThePipeIsLeftUntouched(): void
    {
        /** @Given a request that parses a pipe only when its fields are asked for */
        $request = new ServerRequest(
            new ServerRequestFactory()
                ->createServerRequest('POST', '/orders')
                ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
                ->withBody(new StreamFactory()->createStreamFromResource(popen('echo status=paid', 'r')))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry says why the body is not there */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'not_seekable'],
            $logger->entries()[0]['context']
        );

        /** @And the pipe still holds all of its content */
        self::assertSame("status=paid\n", $request->getBody()->getContents());
    }

    public static function decoratedBodyDataProvider(): array
    {
        return [
            'XML'            => [
                'content'     => '<order>1</order>',
                'contentType' => 'application/xml',
                'expected'    => ['body_omitted' => 'content_type', 'body_bytes' => 16]
            ],
            'Form'           => [
                'content'     => 'status=paid&total=10',
                'contentType' => 'application/x-www-form-urlencoded',
                'expected'    => ['body' => ['status' => 'paid', 'total' => '10']]
            ],
            'JSON too large' => [
                'content'     => (string) json_encode(['text' => str_repeat('a', 262134)]),
                'contentType' => 'application/json',
                'expected'    => ['body_omitted' => 'too_large', 'body_bytes' => 262145]
            ]
        ];
    }
}
