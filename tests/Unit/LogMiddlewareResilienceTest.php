<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use DomainException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use JsonSerializable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareResilienceTest extends TestCase
{
    #[DataProvider('failingReadingDataProvider')]
    public function testClockWhenItFailsThenTheResponseIsReturned(int $readings): void
    {
        /** @Given a request */
        $request = new ServerRequest('GET', '/orders');

        /** @And a response to be returned by the handler */
        $response = new Response(200);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose clock fails after the readings of the data set */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new FailingClock(readingsLeft: $readings))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then the response of the handler is returned */
        self::assertSame($response, $actual);

        /** @And the request entry is the only one written */
        self::assertSame(['request'], array_column($logger->entries(), 'message'));
    }

    public function testHandlerWhenItFailsThenItsExceptionIsRaised(): void
    {
        /** @Given a request */
        $request = new ServerRequest('POST', '/orders');

        /** @And a middleware configured with a logger */
        $middleware = LogMiddleware::create()->withLogger(logger: new CapturingLogger())->build();

        /** @Then the exception of the handler is raised */
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Order is already paid.');

        /** @When the middleware processes the request with a handler that fails */
        $middleware->process($request, new FailingHandler());
    }

    public function testBodyWhenReadingItFailsThenItIsReportedAsUnreadable(): void
    {
        /** @Given a stream that fails when it is read */
        $stream = FnStream::decorate(Utils::streamFor('{"id":1}'), [
            'read'        => static fn(int $length): string => throw new RuntimeException(message: 'Unable to read.'),
            'getContents' => static fn(): string => throw new RuntimeException(message: 'Unable to read.')
        ]);

        /** @And that stream at its third byte */
        $stream->seek(3);

        /** @And a request with that stream as its body */
        $request = new ServerRequest('POST', '/orders')->withBody($stream);

        /** @And a response with the same stream as its body */
        $response = new Response(200)->withBody($stream);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then both entries say that the body could not be read */
        self::assertSame(
            ['unreadable', 'unreadable'],
            array_column(array_column($logger->entries(), 'context'), 'body_omitted')
        );

        /** @And the stream is still at its third byte */
        self::assertSame(3, $stream->tell());

        /** @And the response of the handler is returned */
        self::assertSame($response, $actual);
    }

    public function testBodyWhenItsNumbersHaveNoJsonFormThenTheyAreLoggedAsText(): void
    {
        /** @Given a request whose JSON body has a number larger than a float can hold */
        $request = new ServerRequest('POST', '/orders', [], '{"total":1e999,"items":[-1e999,2.5,"x"]}');

        /** @And a handler that returns a response with such a number */
        $handler = new CapturingHandler(response: new Response(200, [], '{"total":1e999}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, $handler);

        /** @Then the numbers JSON cannot represent are text in both entries, and the others are unchanged */
        self::assertSame(
            [['total' => 'INF', 'items' => ['-INF', 2.5, 'x']], ['total' => 'INF']],
            array_column(array_column($logger->entries(), 'context'), 'body')
        );
    }

    public function testBodyWhenItsNumbersAreWrittenAsTextThenItsSizeCountsTheText(): void
    {
        /** @Given a request with a parsed body holding a value that is not a number, 13 bytes long as text */
        $request = new ServerRequest('POST', '/orders')->withParsedBody(['total' => NAN]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 13 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 13)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries no part of the body and its size with the text */
        self::assertSame(
            [
                'method'                    => 'POST',
                'uri'                       => '/orders',
                'body_truncated_from_bytes' => 15
            ],
            $logger->entries()[0]['context']
        );
    }

    public function testParsedBodyWhenItsEncodingFailsThenItIsReportedAsUnreadable(): void
    {
        /** @Given an object whose conversion to JSON fails */
        $order = $this->createStub(JsonSerializable::class);
        $order->method('jsonSerialize')->willThrowException(new RuntimeException(message: 'Order is not loaded.'));

        /** @And a request that carries it in the parsed body */
        $request = new ServerRequest('POST', '/orders')->withParsedBody(['order' => $order]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry says that the body could not be read */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'unreadable'],
            $logger->entries()[0]['context']
        );
    }

    #[DataProvider('failingEntryDataProvider')]
    public function testLoggerWhenItFailsThenTheOtherEntryIsWrittenAndTheResponseIsReturned(
        string $failsOn,
        array $written
    ): void {
        /** @Given a request */
        $request = new ServerRequest('GET', '/orders');

        /** @And a response to be returned by the handler */
        $response = new Response(200);

        /** @And a logger that captures every entry it is given */
        $logger = new CapturingLogger();

        /** @And a middleware whose logger fails on the entry of the data set */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: new FailingLogger(logger: $logger, failsOn: $failsOn))
            ->build();

        /** @When the middleware processes the request */
        $actual = $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then the response of the handler is returned */
        self::assertSame($response, $actual);

        /** @And the other entry is written */
        self::assertSame($written, array_column($logger->entries(), 'message'));
    }

    public static function failingEntryDataProvider(): array
    {
        return [
            'Request entry'  => ['failsOn' => 'request', 'written' => ['response']],
            'Response entry' => ['failsOn' => 'response', 'written' => ['request']]
        ];
    }

    public static function failingReadingDataProvider(): array
    {
        return [
            'First reading'  => ['readings' => 0],
            'Second reading' => ['readings' => 1]
        ];
    }
}
