<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging;

use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Http\Logging\Internal\Observation;
use TinyBlocks\Time\Elapsed;

/**
 * {@see RetryListener} that writes each failed attempt of a client that retries to a PSR-3 logger, as a warning.
 *
 * <p>The entry has the <code>host</code> and the <code>method</code> of the request, the number of the
 * <code>attempt</code>, and its <code>outcome</code>. It never has the user, password, path, or query of the URL, nor
 * any header or body.</p>
 *
 * <p>A client error is an answer about the request, and not a failure of the network or of the server, so it is not
 * logged. That includes a 429 that is retried. A failure of the logger is never raised and loses only its entry, so it
 * does not stop the retry.</p>
 */
final readonly class RetryLogger implements RetryListener
{
    private const string MESSAGE = 'outgoing_attempt_failed';

    private function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * Creates a RetryLogger from the logger receiving the failed attempts.
     *
     * @param LoggerInterface $logger The logger that receives one entry for each failed attempt.
     * @return RetryLogger The created instance.
     */
    public static function from(LoggerInterface $logger): RetryLogger
    {
        return new RetryLogger(logger: $logger);
    }

    public function attemptFailed(
        Elapsed $elapsed,
        AttemptOutcome $outcome,
        RequestInterface $request,
        int $attemptNumber
    ): void {
        if (!$outcome->isRetryable()) {
            return;
        }

        Observation::of(observe: fn() => $this->logger->warning(self::MESSAGE, [
            'host'    => $request->getUri()->getHost(),
            'method'  => $request->getMethod(),
            'attempt' => $attemptNumber,
            'outcome' => $outcome->value
        ]));
    }
}
