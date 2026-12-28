<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Logging\LoggingTransport;
use TinyBlocks\Http\Method;

final class LoggingTransportTest extends TestCase
{
    #[DataProvider('clockReadingsDataProvider')]
    public function testSendWhenTheClockFailsThenTheResponseIsReturned(int $readings): void
    {
        /** @Given a response */
        $response = Response::with(code: Code::OK);

        /** @And a transport whose clock fails after the readings of the data set */
        $transport = LoggingTransport::from(
            clock: new FailingClock(readingsLeft: $readings),
            logger: new CapturingLogger(),
            transport: InMemoryTransport::with(responses: [$response])
        );

        /** @When a request is sent */
        $received = $transport->send(request: Request::get(url: 'https://api.example.com/charges'));

        /** @Then the response of the decorated transport is returned */
        self::assertSame($response, $received);
    }

    public function testSendWhenTheLoggerFailsThenTheResponseIsReturned(): void
    {
        /** @Given a response */
        $response = Response::with(code: Code::OK);

        /** @And a transport whose logger always fails */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: new FailingLogger(logger: new CapturingLogger(), failsOn: 'outgoing_request'),
            transport: InMemoryTransport::with(responses: [$response])
        );

        /** @When a request is sent */
        $received = $transport->send(request: Request::get(url: 'https://api.example.com/charges'));

        /** @Then the response of the decorated transport is returned */
        self::assertSame($response, $received);
    }

    public function testSendWhenTheTransportFailsThenTheEntryHasTheFailure(): void
    {
        /** @Given a failure whose previous exception has the complete URL */
        $failure = HttpNetworkFailed::from(
            url: 'https://user:secret@api.example.com/charges?token=abc',
            method: Method::POST,
            reason: 'Timeout.',
            previous: new RuntimeException(message: 'https://user:secret@api.example.com/charges?token=abc')
        );

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a transport that logs each request, with a deterministic clock */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: $logger,
            transport: new FailingTransport(failure: $failure)
        );

        try {
            /** @When a request is sent */
            $transport->send(request: Request::post(url: 'https://user:secret@api.example.com/charges?token=abc'));
        } catch (HttpNetworkFailed) {
            /** @Then the only entry is an error with the class and the message of the failure */
            self::assertSame(
                [
                    [
                        'level'   => 'error',
                        'message' => 'outgoing_request',
                        'context' => [
                            'method'      => 'POST',
                            'host'        => 'api.example.com',
                            'path'        => '/charges',
                            'duration_ms' => 2.0,
                            'message'     => 'Network failure for POST https://api.example.com/charges: Timeout.',
                            'exception'   => HttpNetworkFailed::class
                        ]
                    ]
                ],
                $logger->entries()
            );
        }
    }

    #[DataProvider('statusDataProvider')]
    public function testSendWhenAnsweredThenOneEntryHasTheStatusAndItsLevel(int $statusCode, string $level): void
    {
        /** @Given a response with the status of the data set */
        $response = Response::from(response: new PsrResponse($statusCode, [], '{"id":"ch_1"}'));

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a transport that logs each request, with a deterministic clock */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: $logger,
            transport: InMemoryTransport::with(responses: [$response])
        );

        /** @When a request with a body is sent */
        $transport->send(request: Request::post(url: 'https://api.example.com/charges', body: ['card' => '4111']));

        /** @Then the only entry has the status and the duration, with the level of the data set */
        self::assertSame(
            [
                [
                    'level'   => $level,
                    'message' => 'outgoing_request',
                    'context' => [
                        'method'      => 'POST',
                        'host'        => 'api.example.com',
                        'path'        => '/charges',
                        'status_code' => $statusCode,
                        'duration_ms' => 2.0
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    public function testSendWhenTheResponseIsStreamedThenItGoesThroughUnread(): void
    {
        /** @Given a body that remembers what was read from it */
        $body = new StreamSpy(stream: Utils::streamFor('{"id":"ch_1"}'));

        /** @And a streamed response with this body */
        $response = Response::streamed(response: new PsrResponse(200, [], $body));

        /** @And a transport that logs each request */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: new CapturingLogger(),
            transport: InMemoryTransport::with(responses: [$response])
        );

        /** @When a request is sent */
        $received = $transport->send(request: Request::get(url: 'https://api.example.com/charges'));

        /** @Then the response is the one of the decorated transport */
        self::assertSame($response, $received);

        /** @And nothing was read from its body */
        self::assertSame([], $body->requestedLengths());
    }

    public function testSendWhenTheFailureIsNotAnHttpExceptionThenNothingIsLogged(): void
    {
        /** @Given a failure that is not an HttpException and has the complete URL in its message */
        $failure = new RuntimeException(message: 'https://user:secret@api.example.com/charges?token=abc');

        /** @And a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a transport that logs each request */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: $logger,
            transport: new FailingTransport(failure: $failure)
        );

        try {
            /** @When a request is sent */
            $transport->send(request: Request::get(url: 'https://user:secret@api.example.com/charges?token=abc'));
        } catch (RuntimeException $exception) {
            /** @Then the same failure is raised */
            self::assertSame($failure, $exception);

            /** @And there is no entry */
            self::assertSame([], $logger->entries());
        }
    }

    #[DataProvider('urlDataProvider')]
    public function testSendWhenLoggedThenOnlyTheHostAndThePathOfTheUrlAreInTheEntry(
        string $url,
        string $host,
        string $path
    ): void {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a transport that logs each request, with a deterministic clock */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: $logger,
            transport: InMemoryTransport::with(responses: [Response::with(code: Code::OK)])
        );

        /** @When a request to the URL of the data set is sent */
        $transport->send(request: Request::get(url: $url));

        /** @Then the entry has the host and the path of the data set, and nothing else of the URL */
        self::assertSame(
            ['method' => 'GET', 'host' => $host, 'path' => $path, 'status_code' => 200, 'duration_ms' => 2.0],
            $logger->entries()[0]['context']
        );
    }

    public function testSendWhenTheTransportRenamesItsParameterThenTheResponseIsReturned(): void
    {
        /** @Given a response */
        $response = Response::with(code: Code::OK);

        /** @And a decorated transport whose parameter has a name of its own */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: new CapturingLogger(),
            transport: new RenamedParameterTransport(response: $response)
        );

        /** @When a request is sent */
        $received = $transport->send(request: Request::get(url: 'https://api.example.com/charges'));

        /** @Then the response of the decorated transport is returned */
        self::assertSame($response, $received);
    }

    public function testSendWhenTheTransportAndTheLoggerFailThenTheFailureOfTheTransportIsRaised(): void
    {
        /** @Given a failure of the decorated transport */
        $failure = HttpNetworkFailed::from(
            url: 'https://api.example.com/charges',
            method: Method::GET,
            reason: 'Timeout.'
        );

        /** @And a transport whose logger always fails too */
        $transport = LoggingTransport::from(
            clock: new ClockFake(initial: 0, increment: 2_000_000),
            logger: new FailingLogger(logger: new CapturingLogger(), failsOn: 'outgoing_request'),
            transport: new FailingTransport(failure: $failure)
        );

        /** @Then the failure of the decorated transport is raised */
        $this->expectExceptionObject($failure);

        /** @When a request is sent */
        $transport->send(request: Request::get(url: 'https://api.example.com/charges'));
    }

    public static function urlDataProvider(): array
    {
        return [
            'No path'                         => [
                'url'  => 'https://api.example.com',
                'host' => 'api.example.com',
                'path' => ''
            ],
            'No host'                         => [
                'url'  => '/orders/1',
                'host' => '',
                'path' => '/orders/1'
            ],
            'Not a URL'                       => [
                'url'  => 'https:///orders?token=abc',
                'host' => '',
                'path' => ''
            ],
            'User, password, query, fragment' => [
                'url'  => 'https://user:secret@api.example.com:8443/orders/1?token=abc#total',
                'host' => 'api.example.com',
                'path' => '/orders/1'
            ]
        ];
    }

    public static function statusDataProvider(): array
    {
        return [
            'Success'                   => ['statusCode' => 200, 'level' => 'info'],
            'Redirection'               => ['statusCode' => 399, 'level' => 'info'],
            'First client error'        => ['statusCode' => 400, 'level' => 'warning'],
            'Last client error'         => ['statusCode' => 499, 'level' => 'warning'],
            'First server error'        => ['statusCode' => 500, 'level' => 'error'],
            'Server error with no name' => ['statusCode' => 522, 'level' => 'error']
        ];
    }

    public static function clockReadingsDataProvider(): array
    {
        return [
            'Before the request is sent' => ['readings' => 0],
            'After the response arrives' => ['readings' => 1]
        ];
    }
}
