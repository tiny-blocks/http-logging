<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TinyBlocks\Http\Logging\LogMiddleware;

final class LogMiddlewareBodyTest extends TestCase
{
    #[DataProvider('positionDataProvider')]
    public function testBodyWhenLoggedThenItsPositionIsRestored(int $position): void
    {
        /** @Given a request with a JSON body */
        $request = new ServerRequest('POST', '/orders', [], '{"id":1}');

        /** @And a response with a JSON body */
        $response = new Response(200, [], '{"id":2}');

        /** @And the body of the request at the position of the data set */
        $request->getBody()->seek($position);

        /** @And the body of the response at the same position */
        $response->getBody()->seek($position);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler(response: $response));

        /** @Then both bodies are logged from their beginning */
        self::assertSame(
            [['id' => 1], ['id' => 2]],
            array_column(array_column($logger->entries(), 'context'), 'body')
        );

        /** @And both bodies are at the position they had */
        self::assertSame([$position, $position], [$request->getBody()->tell(), $response->getBody()->tell()]);
    }

    public function testRequestBodyWhenNotSeekableThenLeftUntouched(): void
    {
        /** @Given a request whose body can be read only once */
        $request = new ServerRequest('POST', '/orders')->withBody(new NoSeekStream(Utils::streamFor('{"id":1}')));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry says why the body is not there */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'not_seekable', 'body_bytes' => 8],
            $logger->entries()[0]['context']
        );

        /** @And the whole body is still there to be read */
        self::assertSame('{"id":1}', $request->getBody()->getContents());
    }

    public function testResponseBodyWhenNotSeekableThenLeftUntouched(): void
    {
        /** @Given a handler that returns a response whose body can be read only once */
        $handler = new CapturingHandler(
            response: new Response(200)->withBody(new NoSeekStream(Utils::streamFor('{"id":1}')))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $actual = $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry says why the body is not there */
        self::assertSame(
            [
                'method'       => 'GET',
                'uri'          => '/reports/1',
                'status_code'  => 200,
                'duration_ms'  => 2.0,
                'body_omitted' => 'not_seekable',
                'body_bytes'   => 8
            ],
            $logger->entries()[1]['context']
        );

        /** @And the whole body is still there to be sent */
        self::assertSame('{"id":1}', $actual->getBody()->getContents());
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('unknownSizeDataProvider')]
    public function testRequestBodyWhenItsSizeIsUnknownThenReadAtOnce(
        array $headers,
        string $content,
        array $expected
    ): void {
        /** @Given a body with the content of the data set that does not tell its size */
        $body = new StreamSpy(stream: Utils::streamFor($content));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes a request with that body */
        $middleware->process(new ServerRequest('POST', '/orders', $headers, $body), new CapturingHandler());

        /** @Then the request entry is the one of the data set */
        self::assertSame(['method' => 'POST', 'uri' => '/orders', ...$expected], $logger->entries()[0]['context']);

        /** @And the body was never read in parts, which a body that keeps a copy of itself would duplicate */
        self::assertSame([], $body->requestedLengths());
    }

    #[DataProvider('formDataProvider')]
    public function testRequestBodyWhenItIsAFormThenItsFieldsAreLogged(
        string $content,
        string $contentType,
        array $parsedBody
    ): void {
        /** @Given a request with the content, the content type, and the parsed body of the data set */
        $request = new ServerRequest('PUT', '/orders/1', ['Content-Type' => $contentType], $content)
            ->withParsedBody($parsedBody);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the fields of the form */
        self::assertSame(
            ['method' => 'PUT', 'uri' => '/orders/1', 'body' => ['status' => 'paid', 'total' => '10']],
            $logger->entries()[0]['context']
        );
    }

    #[DataProvider('contentWithoutFieldsDataProvider')]
    public function testResponseBodyWhenItHasNoFieldsThenTheEntrySaysWhy(string $content, string $contentType): void
    {
        /** @Given a handler that returns the content and the content type of the data set */
        $handler = new CapturingHandler(response: new Response(400, ['Content-Type' => $contentType], $content));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders/1'), $handler);

        /** @Then the response entry has the reason and the size of the body */
        self::assertSame(
            [
                'method'       => 'GET',
                'uri'          => '/orders/1',
                'status_code'  => 400,
                'duration_ms'  => 2.0,
                'body_omitted' => 'no_fields',
                'body_bytes'   => strlen($content)
            ],
            $logger->entries()[1]['context']
        );
    }

    #[DataProvider('emptyContentDataProvider')]
    public function testResponseBodyWhenItIsEmptyThenTheEntrySaysNothing(string $content, string $contentType): void
    {
        /** @Given a handler that returns the content and the content type of the data set */
        $handler = new CapturingHandler(response: new Response(200, ['Content-Type' => $contentType], $content));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders/1'), $handler);

        /** @Then the response entry says nothing about a body */
        self::assertSame(
            ['method' => 'GET', 'uri' => '/orders/1', 'status_code' => 200, 'duration_ms' => 2.0],
            $logger->entries()[1]['context']
        );
    }

    public function testBodyWhenTheLimitIsTheLargestIntegerThenLoggedWhole(): void
    {
        /** @Given a handler that returns a JSON body longer than the default limit */
        $handler = new CapturingHandler(
            response: new Response(200, [], (string) json_encode(['text' => str_repeat('a', 9000)]))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is the largest integer */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: PHP_INT_MAX)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry carries the whole body */
        self::assertSame(['text' => str_repeat('a', 9000)], $logger->entries()[1]['context']['body']);
    }

    #[DataProvider('measuredBodyDataProvider')]
    public function testRequestBodyWhenCutThenNothingThatCannotFitIsMeasured(
        int $limit,
        array $fields,
        int $measurements
    ): void {
        /** @Given a note that counts how many times it is measured, 6 bytes long once encoded */
        $note = new MeasuredNote(text: 'paid');

        /** @And the fields of the data set with the note in the place of each null */
        array_walk_recursive($fields, static function (mixed &$field) use ($note): void {
            $field ??= $note;
        });

        /** @And a middleware with the body limit of the data set */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withBodyLimit(bytes: $limit)
            ->build();

        /** @When the middleware processes a request with those fields */
        $middleware->process(new ServerRequest('POST', '/notes')->withParsedBody($fields), new CapturingHandler());

        /** @Then the note was measured as many times as the data set tells */
        self::assertSame($measurements, $note->measurements());
    }

    #[DataProvider('readContentTypeDataProvider')]
    public function testResponseBodyWhenItsContentTypeMayCarryJsonThenLogged(string $contentType): void
    {
        /** @Given a handler that returns a JSON body under the content type of the data set */
        $handler = new CapturingHandler(response: new Response(200, ['Content-Type' => $contentType], '{"id":1}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders/1'), $handler);

        /** @Then the response entry carries the body */
        self::assertSame(['id' => 1], $logger->entries()[1]['context']['body']);
    }

    #[DataProvider('nestingDataProvider')]
    public function testRequestBodyWhenNestedThenLoggedUpToTheDepthOfTheLimit(int $levels, array $expected): void
    {
        /** @Given a request with a JSON body nested as many levels as the data set tells */
        $request = new ServerRequest(
            'POST',
            '/orders',
            [],
            implode('', [str_repeat('[', $levels), str_repeat(']', $levels)])
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 6 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 6)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry is the one of the data set */
        self::assertSame(['method' => 'POST', 'uri' => '/orders', ...$expected], $logger->entries()[0]['context']);
    }

    public function testResponseBodyWhenAtTheReadCeilingThenLoggedAsAnExcerpt(): void
    {
        /** @Given a handler that returns a JSON body of 262144 bytes, the most that is read */
        $handler = new CapturingHandler(
            response: new Response(200, [], (string) json_encode(['text' => str_repeat('a', 262133)]))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 16 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 16)->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry carries the excerpt */
        self::assertSame(['text' => 'aa…'], $logger->entries()[1]['context']['body']);

        /** @And the size of the whole body */
        self::assertSame(262144, $logger->entries()[1]['context']['body_truncated_from_bytes']);
    }

    public function testRequestBodyWhenItsFormHasANulByteThenEveryFieldIsLogged(): void
    {
        /** @Given a request with a form that has a NUL byte before its last field */
        $request = new ServerRequest(
            'PUT',
            '/orders/1',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            "note=a\0b&city=sp"
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the field with the byte and the one after it */
        self::assertSame(['note' => "a\0b", 'city' => 'sp'], $logger->entries()[0]['context']['body']);
    }

    #[DataProvider('unreadContentTypeDataProvider')]
    public function testResponseBodyWhenItsContentTypeIsNotReadableThenNeverRead(string $contentType): void
    {
        /** @Given a body that keeps the lengths it was asked for */
        $body = new StreamSpy(stream: Utils::streamFor('{"id":1}'));

        /** @And a handler that returns it under the content type of the data set */
        $handler = new CapturingHandler(
            response: new Response(200, ['Content-Type' => $contentType])->withBody($body)
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/files/1'), $handler);

        /** @Then the response entry says why the body is not there */
        self::assertSame(
            [
                'method'       => 'GET',
                'uri'          => '/files/1',
                'status_code'  => 200,
                'duration_ms'  => 2.0,
                'body_omitted' => 'content_type'
            ],
            $logger->entries()[1]['context']
        );

        /** @And no byte of the body was read */
        self::assertSame([], $body->requestedLengths());
    }

    public function testFailureOnlyPathWhenResponseSucceedsThenItsBodyIsNeverRead(): void
    {
        /** @Given a body that keeps the lengths it was asked for */
        $body = new StreamSpy(stream: Utils::streamFor('{"id":1}'));

        /** @And a handler that returns it in a successful response */
        $handler = new CapturingHandler(response: new Response(200)->withBody($body));

        /** @And a middleware that logs the path only when it fails */
        $middleware = LogMiddleware::create()
            ->withLogger(logger: new CapturingLogger())
            ->withFailureOnlyPaths('/v1/outbox/dispatches')
            ->build();

        /** @When the middleware processes a request to that path */
        $middleware->process(new ServerRequest('POST', '/v1/outbox/dispatches'), $handler);

        /** @Then no byte of the body was read */
        self::assertSame([], $body->requestedLengths());
    }

    public function testRequestBodyWhenCutThenWhatFollowsTheCutIsNotMeasuredAgain(): void
    {
        /** @Given a note that counts how many times it is measured */
        $note = new MeasuredNote(text: 'paid');

        /** @And a request whose parsed body holds the note after a text longer than the limit */
        $request = new ServerRequest('POST', '/notes')->withParsedBody(['abcdefghijklmnopqrstuvwxyz', $note]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 16 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 16)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the text cut at the limit */
        self::assertSame(['abcdefghi…'], $logger->entries()[0]['context']['body']);

        /** @And the note was measured only with the whole body */
        self::assertSame(1, $note->measurements());
    }

    public function testResponseBodyWhenOverTheReadCeilingThenOnlyItsSizeIsLogged(): void
    {
        /** @Given a JSON body of 262145 bytes, one more than is read, that fails when it is read */
        $body = FnStream::decorate(Utils::streamFor((string) json_encode(['text' => str_repeat('a', 262134)])), [
            'read' => static fn(int $length): string => throw new RuntimeException(message: 'Unable to read.')
        ]);

        /** @And a handler that returns it */
        $handler = new CapturingHandler(response: new Response(200)->withBody($body));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry carries the size of the body and the reason of its absence */
        self::assertSame(
            [
                'method'       => 'GET',
                'uri'          => '/reports/1',
                'status_code'  => 200,
                'duration_ms'  => 2.0,
                'body_omitted' => 'too_large',
                'body_bytes'   => 262145
            ],
            $logger->entries()[1]['context']
        );
    }

    public function testRequestBodyWhenCutAndNotValidUtf8ThenTheExcerptIsValidUtf8(): void
    {
        /** @Given a request with a parsed body, over 24 bytes long, whose text is not valid UTF-8 */
        $request = new ServerRequest('POST', '/notes')->withParsedBody(['note' => "ab\xB1cdefghijklmnop"]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 24 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 24)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the excerpt carries the replacement character in place of the invalid byte */
        self::assertSame(['note' => 'ab�cdefg…'], $logger->entries()[0]['context']['body']);
    }

    #[DataProvider('beginningDataProvider')]
    public function testResponseBodyWhenLongAndNotCompleteThenItsBeginningIsLogged(
        int $limit,
        string $content,
        array $expected
    ): void {
        /** @Given a handler that returns JSON that never ends, longer than what is needed to fill the limit */
        $handler = new CapturingHandler(response: new Response(200, [], $content));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock and the body limit of the data set */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->withBodyLimit(bytes: $limit)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry carries the beginning that the data set tells */
        self::assertSame(
            ['method' => 'GET', 'uri' => '/reports/1', 'status_code' => 200, 'duration_ms' => 2.0, ...$expected],
            $logger->entries()[1]['context']
        );
    }

    public function testRequestBodyWhenItsSizeIsKnownThenTheDeclaredLengthIsIgnored(): void
    {
        /** @Given a request with a body of 8 bytes that declares 262145, one more than is read */
        $request = new ServerRequest('POST', '/orders', ['Content-Length' => '262145'], '{"id":1}');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the body */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body' => ['id' => 1]],
            $logger->entries()[0]['context']
        );
    }

    public function testResponseBodyWhenAnIntegerDoesNotFitThenLoggedWithEveryDigit(): void
    {
        /** @Given a handler that returns an identifier larger than an integer can hold */
        $handler = new CapturingHandler(response: new Response(200, [], '{"id":12345678901234567890}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/orders/1'), $handler);

        /** @Then the response entry carries every digit */
        self::assertSame(['id' => '12345678901234567890'], $logger->entries()[1]['context']['body']);
    }

    public function testRequestBodyWhenNotSeekableAndParsedThenTheParsedBodyIsLogged(): void
    {
        /** @Given a request whose body can be read only once and has parsed fields */
        $request = new ServerRequest('POST', '/orders')
            ->withBody(new NoSeekStream(Utils::streamFor('{"id":1}')))
            ->withParsedBody(['id' => 1]);

        /** @And that body already read to its end by whoever parsed it */
        $request->getBody()->getContents();

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the parsed body */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body' => ['id' => 1]],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestBodyWhenItIsPlainTextThenTheEntrySaysThatItHasNoFields(): void
    {
        /** @Given a request with a plain text body */
        $request = new ServerRequest('POST', '/notes', ['Content-Type' => 'text/plain'], 'paid=yes');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry says why the body is not there */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/notes', 'body_omitted' => 'no_fields', 'body_bytes' => 8],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestBodyWhenOverTheReadCeilingThenItsParsedBodyIsNotLogged(): void
    {
        /** @Given a request with a JSON body of 262145 bytes, one more than is read, that was already parsed */
        $request = new ServerRequest('POST', '/orders', [], (string) json_encode(['text' => str_repeat('a', 262134)]))
            ->withParsedBody(['text' => 'a']);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the size of the body and the reason of its absence */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'too_large', 'body_bytes' => 262145],
            $logger->entries()[0]['context']
        );
    }

    public function testResponseBodyWhenItsSizeIsUnknownThenReadInPartsUpToTheCeiling(): void
    {
        /** @Given a JSON body of 300011 bytes that does not tell its size */
        $body = new StreamSpy(stream: Utils::streamFor((string) json_encode(['text' => str_repeat('a', 300000)])));

        /** @And a handler that returns it */
        $handler = new CapturingHandler(response: new Response(200)->withBody($body));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with a deterministic clock */
        $middleware = LogMiddleware::create()
            ->withClock(clock: new ClockFake(initial: 0, increment: 2_000_000))
            ->withLogger(logger: $logger)
            ->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry says that the body is too large */
        self::assertSame(
            [
                'method'       => 'GET',
                'uri'          => '/reports/1',
                'status_code'  => 200,
                'duration_ms'  => 2.0,
                'body_omitted' => 'too_large'
            ],
            $logger->entries()[1]['context']
        );

        /** @And the body was read in parts of 8192 bytes, up to one byte over the ceiling of 262144 */
        self::assertSame([...array_fill(0, 32, 8192), 1], $body->requestedLengths());
    }

    public function testBodyWhenItsJsonHasAByteThatIsNotUtf8ThenLoggedWithAReplacement(): void
    {
        /** @Given a request with a JSON body that has a byte that is not valid UTF-8 */
        $request = new ServerRequest('POST', '/users', [], "{\"user\":\"Jos\xE9\",\"id\":7}");

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the body with the replacement character in place of the byte */
        self::assertSame(['user' => "Jos\u{FFFD}", 'id' => 7], $logger->entries()[0]['context']['body']);
    }

    public function testRequestBodyWhenItsFormHasTooManyFieldsThenTheOnesReadAreLogged(): void
    {
        /** @Given a request with a form of 1001 fields, one more than PHP reads */
        $request = new ServerRequest(
            'POST',
            '/orders',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            str_repeat('p[]&', 1001)
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware with room for every field */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 100_000)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the 1000 fields that PHP read, and no warning was raised */
        self::assertSame(['p' => array_fill(0, 1000, '')], $logger->entries()[0]['context']['body']);
    }

    public function testRequestBodyWhenItsJsonIsBrokenThenTheEntrySaysThatItHasNoFields(): void
    {
        /** @Given a request with a JSON body cut in half and a size that is not known */
        $request = new ServerRequest('POST', '/orders', ['Content-Type' => 'application/json'])
            ->withBody(new StreamSpy(stream: Utils::streamFor('{"id":1,')));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry has the reason and the size of what was read */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'no_fields', 'body_bytes' => 8],
            $logger->entries()[0]['context']
        );
    }

    public function testRequestBodyWhenItsDeclaredLengthIsOverTheReadCeilingThenNeverRead(): void
    {
        /** @Given a body that does not tell its size and fails when it is read */
        $body = FnStream::decorate(Utils::streamFor('{"id":1}'), [
            'getSize'     => static fn(): ?int => null,
            'getContents' => static fn(): string => throw new RuntimeException(message: 'Unable to read.')
        ]);

        /** @And a request that declares a body of 262145 bytes, one more than is read */
        $request = new ServerRequest('POST', '/orders', ['Content-Length' => '262145'], $body);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware configured with the logger */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the declared size and the reason of the absence of the body */
        self::assertSame(
            ['method' => 'POST', 'uri' => '/orders', 'body_omitted' => 'too_large', 'body_bytes' => 262145],
            $logger->entries()[0]['context']
        );
    }

    #[DataProvider('nestedNoteDataProvider')]
    public function testRequestBodyWhenDeeplyNestedThenItsContentIsNotMeasuredAtEveryLevel(
        int $letters,
        int $measurements
    ): void {
        /** @Given a note, as long as the data set tells, that counts how many times it is measured */
        $note = new MeasuredNote(text: str_repeat('a', $letters));

        /** @And a request whose parsed body holds the note three levels down */
        $request = new ServerRequest('POST', '/notes')->withParsedBody(['n' => ['n' => ['n' => $note]]]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 40 bytes, so no more than 320 are spent on what does not fit */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 40)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the request entry carries the levels that fit, without the note */
        self::assertSame(['n' => ['n' => []]], $logger->entries()[0]['context']['body']);

        /** @And the note was measured as many times as the data set tells */
        self::assertSame($measurements, $note->measurements());
    }

    public function testResponseBodyWhenTheBodyLimitIsOverTheReadCeilingThenReadUpToTheLimit(): void
    {
        /** @Given a handler that returns a JSON body of 300000 bytes */
        $handler = new CapturingHandler(
            response: new Response(200, [], (string) json_encode(['text' => str_repeat('a', 299989)]))
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 300000 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 300000)->build();

        /** @When the middleware processes a request */
        $middleware->process(new ServerRequest('GET', '/reports/1'), $handler);

        /** @Then the response entry carries the whole body */
        self::assertSame(['text' => str_repeat('a', 299989)], $logger->entries()[1]['context']['body']);
    }

    public function testRequestBodyWhenCutAndWithoutAWholeCharacterThenOnlyTheEllipsisIsLogged(): void
    {
        /** @Given a request with a parsed body, over 24 bytes long, whose text has no byte that starts a character */
        $request = new ServerRequest('POST', '/notes')->withParsedBody(['note' => str_repeat("\x80", 40)]);

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a middleware whose body limit is 24 bytes */
        $middleware = LogMiddleware::create()->withLogger(logger: $logger)->withBodyLimit(bytes: 24)->build();

        /** @When the middleware processes the request */
        $middleware->process($request, new CapturingHandler());

        /** @Then the text is only the sign of the cut */
        self::assertSame(['note' => '…'], $logger->entries()[0]['context']['body']);
    }

    public static function formDataProvider(): array
    {
        return [
            'Form without a parsed body' => [
                'content'     => 'status=paid&total=10',
                'contentType' => 'application/x-www-form-urlencoded',
                'parsedBody'  => []
            ],
            'Form with a parsed body'    => [
                'content'     => 'status=raw',
                'contentType' => 'application/x-www-form-urlencoded; charset=utf-8',
                'parsedBody'  => ['status' => 'paid', 'total' => '10']
            ],
            'JSON declared as a form'    => [
                'content'     => '{"status":"paid","total":"10"}',
                'contentType' => 'Application/X-WWW-Form-Urlencoded',
                'parsedBody'  => ['{"status":"paid","total":"10"}' => '']
            ],
            'Multipart form'             => [
                'content'     => '--boundary',
                'contentType' => 'multipart/form-data; boundary=boundary',
                'parsedBody'  => ['status' => 'paid', 'total' => '10']
            ]
        ];
    }

    public static function nestingDataProvider(): array
    {
        return [
            'Deepest body that is decoded whole' => [
                'levels'   => 499,
                'expected' => ['body' => [[[]]], 'body_truncated_from_bytes' => 998]
            ],
            'One level deeper'                   => [
                'levels'   => 500,
                'expected' => ['body' => [[[]]], 'body_truncated_from_bytes' => 1000]
            ]
        ];
    }

    public static function positionDataProvider(): array
    {
        return [
            'Beginning' => [0],
            'Middle'    => [3],
            'End'       => [8]
        ];
    }

    public static function beginningDataProvider(): array
    {
        return [
            'Read whole, so it is not JSON'     => [
                'limit'    => 6,
                'content'  => implode('', ['[1', str_repeat(',1', 37)]),
                'expected' => ['body_omitted' => 'no_fields', 'body_bytes' => 76]
            ],
            'One byte longer than what is read' => [
                'limit'    => 6,
                'content'  => implode('', ['[11', str_repeat(',1', 37)]),
                'expected' => ['body' => [11, 1], 'body_truncated_from_bytes' => 77]
            ],
            'Closed objects and lists'          => [
                'limit'    => 40,
                'content'  => implode('', ['{"a":{"b":[1,{"c":2}],"d":3},"e":[[4],5', str_repeat(',6', 100)]),
                'expected' => [
                    'body'                      => ['a' => ['b' => [1, ['c' => 2]], 'd' => 3], 'e' => [[4]]],
                    'body_truncated_from_bytes' => 239
                ]
            ],
            'Punctuation inside a text'         => [
                'limit'    => 40,
                'content'  => implode('', ['{"a":"]},{[\\"","b":["\\\\",{"c":"}\n"}],"d":[3', str_repeat(',4', 100)]),
                'expected' => [
                    'body'                      => ['a' => ']},{["', 'b' => ['\\', ['c' => "}\n"]]],
                    'body_truncated_from_bytes' => 244
                ]
            ],
            'End inside a text'                 => [
                'limit'    => 6,
                'content'  => implode('', ['[1,22,33,"', str_repeat('{,', 100)]),
                'expected' => ['body' => [1, 22], 'body_truncated_from_bytes' => 210]
            ],
            'End after a backslash'             => [
                'limit'    => 6,
                'content'  => implode('', ['[1,22,33,"', str_repeat('{', 65), '\\"', str_repeat(',', 20)]),
                'expected' => ['body' => [1, 22], 'body_truncated_from_bytes' => 97]
            ],
            'End inside the first field'        => [
                'limit'    => 19,
                'content'  => implode('', ['{"a":1234567,"b":{"', str_repeat('k', 200)]),
                'expected' => ['body' => ['a' => 1234567], 'body_truncated_from_bytes' => 219]
            ],
            'Limit of zero'                     => [
                'limit'    => 0,
                'content'  => implode('', ['[1', str_repeat(',1', 100)]),
                'expected' => ['body_truncated_from_bytes' => 202]
            ]
        ];
    }

    public static function nestedNoteDataProvider(): array
    {
        return [
            'Second level spends the 320 bytes'  => ['letters' => 306, 'measurements' => 3],
            'Second level leaves one byte of it' => ['letters' => 305, 'measurements' => 4]
        ];
    }

    public static function unknownSizeDataProvider(): array
    {
        return [
            'Small'                           => [
                'headers'  => [],
                'content'  => '{"id":1}',
                'expected' => ['body' => ['id' => 1]]
            ],
            'Over the read ceiling'           => [
                'headers'  => [],
                'content'  => (string) json_encode(['text' => str_repeat('a', 262134)]),
                'expected' => ['body_omitted' => 'too_large']
            ],
            'Declared length'                 => [
                'headers'  => ['Content-Length' => '8'],
                'content'  => '{"id":1}',
                'expected' => ['body' => ['id' => 1]]
            ],
            'Declared length is not a number' => [
                'headers'  => ['Content-Length' => 'eight'],
                'content'  => '{"id":1}',
                'expected' => ['body' => ['id' => 1]]
            ]
        ];
    }

    public static function emptyContentDataProvider(): array
    {
        return [
            'Spaces'       => ['content' => " \n", 'contentType' => 'application/json'],
            'Empty list'   => ['content' => '[]', 'contentType' => 'application/json'],
            'Empty video'  => ['content' => '', 'contentType' => 'video/mp4'],
            'Empty object' => ['content' => ' {} ', 'contentType' => 'application/json']
        ];
    }

    public static function measuredBodyDataProvider(): array
    {
        return [
            'List that may fit'             => [
                'limit'        => 16,
                'fields'       => [[null, 1, 1, 1, 1, 1, 1]],
                'measurements' => 3
            ],
            'List too long to fit'          => [
                'limit'        => 16,
                'fields'       => [[null, 1, 1, 1, 1, 1, 1, 1]],
                'measurements' => 2
            ],
            'Lists inside a list'           => [
                'limit'        => 16,
                'fields'       => [[[null, 1, 1], [1, 1, 1, 1]]],
                'measurements' => 2
            ],
            'Field with no byte left'       => [
                'limit'        => 6,
                'fields'       => ['a' => null],
                'measurements' => 2
            ],
            'Field after the last byte'     => [
                'limit'        => 5,
                'fields'       => ['a' => null],
                'measurements' => 1
            ],
            'Element after a text left out' => [
                'limit'        => 5,
                'fields'       => ['abcdefghijklmnop', null],
                'measurements' => 1
            ]
        ];
    }

    public static function readContentTypeDataProvider(): array
    {
        return [
            'JSON'                   => ['application/json'],
            'Text'                   => ['text/plain;charset=UTF-8'],
            'Upper case'             => ['Application/JSON'],
            'Not declared'           => [''],
            'Declared twice'         => ['application/json, application/json'],
            'Structured suffix'      => ['application/problem+json'],
            'Space before a charset' => [' application/json ; charset=utf-8'],
            'Form'                   => [' application/x-www-form-urlencoded ']
        ];
    }

    public static function unreadContentTypeDataProvider(): array
    {
        return [
            'Video'                      => ['video/mp4'],
            'HTML'                       => ['text/html; charset=utf-8'],
            'Multipart'                  => ['multipart/form-data; boundary=json'],
            'Binary'                     => ['application/octet-stream'],
            'Event stream'               => ['text/event-stream'],
            'JSON lines'                 => ['application/jsonlines'],
            'JSON named by a parameter'  => ['video/mp4; type=application/json'],
            'Text with a longer subtype' => ['text/plainer'],
            'Form with a longer subtype' => ['application/x-www-form-urlencoded-v2'],
            'Form named by a parameter'  => ['video/mp4; type=application/x-www-form-urlencoded']
        ];
    }

    public static function contentWithoutFieldsDataProvider(): array
    {
        return [
            'Text'               => ['content' => 'accepted', 'contentType' => 'text/plain'],
            'JSON text'          => ['content' => '"accepted"', 'contentType' => 'application/json'],
            'Broken JSON'        => ['content' => '{"id":1,}', 'contentType' => 'application/json'],
            'JSON after a mark'  => ['content' => "\u{FEFF}{\"id\":1}", 'contentType' => 'application/json'],
            'Form in a response' => ['content' => 'a=1', 'contentType' => 'application/x-www-form-urlencoded'],
            'Type not declared'  => ['content' => '<h1>Hello</h1>', 'contentType' => '']
        ];
    }
}
