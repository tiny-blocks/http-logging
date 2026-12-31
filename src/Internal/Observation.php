<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Closure;
use Throwable;

final readonly class Observation
{
    private function __construct(private array $outcomes)
    {
    }

    public static function of(Closure $observe): Observation
    {
        try {
            return new Observation(outcomes: [$observe()]);
        } catch (Throwable) {
            return new Observation(outcomes: []);
        }
    }

    public function then(Closure $next): void
    {
        foreach ($this->outcomes as $outcome) {
            Observation::of(observe: static fn() => $next($outcome));
        }
    }

    public function outcomeOr(mixed $fallback): mixed
    {
        return ($this->outcomes[0] ?? $fallback);
    }
}
