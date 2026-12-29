<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Logging\Unit;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Logging\RetryLogger;
use TinyBlocks\Time\Elapsed;

final class RetryLoggerTest extends TestCase
{
    public function testAttemptFailedWhenAClientErrorThenNothingIsLogged(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @When an attempt answered with a client error is reported */
        RetryLogger::from(logger: $logger)->attemptFailed(
            elapsed: Elapsed::fromNanoseconds(nanoseconds: 2_000_000),
            outcome: AttemptOutcome::CLIENT_ERROR,
            request: new Request('GET', 'https://api.example.com/charges'),
            attemptNumber: 1
        );

        /** @Then there is no entry */
        self::assertSame([], $logger->entries());
    }

    #[DataProvider('outcomesDataProvider')]
    public function testAttemptFailedWhenRetryableThenTheOnlyEntryIsAWarning(
        AttemptOutcome $outcome,
        string $expected
    ): void {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a request with secrets in its URL, its headers, and its body */
        $request = new Request(
            method: 'POST',
            uri: 'https://user:secret@api.example.com:8443/hooks/secret?token=secret#secret',
            headers: ['Authorization' => 'Bearer secret'],
            body: '{"card":"secret"}'
        );

        /** @When the failure of its second attempt is reported */
        RetryLogger::from(logger: $logger)->attemptFailed(
            elapsed: Elapsed::fromNanoseconds(nanoseconds: 2_000_000),
            outcome: $outcome,
            request: $request,
            attemptNumber: 2
        );

        /** @Then the only entry is a warning with the host, the method, the attempt, and the outcome */
        self::assertSame(
            [
                [
                    'level'   => 'warning',
                    'message' => 'outgoing_attempt_failed',
                    'context' => [
                        'host'    => 'api.example.com',
                        'method'  => 'POST',
                        'attempt' => 2,
                        'outcome' => $expected
                    ]
                ]
            ],
            $logger->entries()
        );
    }

    public function testSendRequestWhenTheLoggerFailsThenTheRequestIsRetried(): void
    {
        /** @Given the response to a second attempt */
        $response = new Response(200);

        /** @And a client that retries, whose logger always fails */
        $client = RetryingClient::create()
            ->withClient(client: new ScriptedClient(first: new Response(503), second: $response))
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 0))
            ->withListener(listener: RetryLogger::from(
                logger: new FailingLogger(logger: new CapturingLogger(), failsOn: 'outgoing_attempt_failed')
            ))
            ->build();

        /** @When a request whose first attempt fails is sent */
        $received = $client->sendRequest(new Request('GET', 'https://api.example.com/charges'));

        /** @Then the response to the second attempt is returned */
        self::assertSame($response, $received);
    }

    public function testSendRequestWhenEveryAttemptFailsThenEachOneHasItsEntry(): void
    {
        /** @Given a logger that captures every entry */
        $logger = new CapturingLogger();

        /** @And a client that makes two attempts, and both fail */
        $client = RetryingClient::create()
            ->withClient(client: new ScriptedClient(first: new Response(503), second: new Response(504)))
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 0))
            ->withListener(listener: RetryLogger::from(logger: $logger))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Request('GET', 'https://api.example.com/charges'));

        /** @Then there is one entry for each attempt */
        self::assertCount(2, $logger->entries());

        /** @And the first one has its number and its outcome */
        self::assertSame(
            ['host' => 'api.example.com', 'method' => 'GET', 'attempt' => 1, 'outcome' => '5xx'],
            $logger->entries()[0]['context']
        );

        /** @And the last one too */
        self::assertSame(
            ['host' => 'api.example.com', 'method' => 'GET', 'attempt' => 2, 'outcome' => 'timeout'],
            $logger->entries()[1]['context']
        );
    }

    public static function outcomesDataProvider(): array
    {
        return [
            'Timeout'          => ['outcome' => AttemptOutcome::TIMEOUT, 'expected' => 'timeout'],
            'Server error'     => ['outcome' => AttemptOutcome::SERVER_ERROR, 'expected' => '5xx'],
            'Connection reset' => ['outcome' => AttemptOutcome::CONNECTION_RESET, 'expected' => 'connection_reset']
        ];
    }
}
