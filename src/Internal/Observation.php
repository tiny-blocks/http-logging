<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Closure;
use Throwable;

/** @template TOutcome */
final readonly class Observation
{
    /** @param list<TOutcome> $outcomes */
    private function __construct(private array $outcomes)
    {
    }

    /**
     * @template TObserved
     * @param Closure(): TObserved $observe
     * @return Observation<TObserved>
     */
    public static function of(Closure $observe): Observation
    {
        try {
            return new Observation(outcomes: [$observe()]);
        } catch (Throwable) {
            return new Observation(outcomes: []);
        }
    }

    /** @param Closure(TOutcome): void $next */
    public function then(Closure $next): void
    {
        foreach ($this->outcomes as $outcome) {
            Observation::of(observe: static fn() => $next($outcome));
        }
    }

    /**
     * @param TOutcome $fallback
     * @return TOutcome
     */
    public function outcomeOr(mixed $fallback): mixed
    {
        return ($this->outcomes[0] ?? $fallback);
    }
}
