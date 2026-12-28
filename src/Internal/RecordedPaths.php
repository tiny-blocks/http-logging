<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

final readonly class RecordedPaths
{
    private function __construct(private array $ignored, private array $failureOnly)
    {
    }

    public static function ignoring(string ...$paths): RecordedPaths
    {
        return new RecordedPaths(ignored: array_flip($paths), failureOnly: []);
    }

    public function recordingOf(string $path): Recording
    {
        return match (true) {
            isset($this->ignored[$path])     => Recording::NEVER,
            isset($this->failureOnly[$path]) => Recording::ON_FAILURE,
            default                          => Recording::ALWAYS
        };
    }

    public function withFailureOnly(string ...$paths): RecordedPaths
    {
        return new RecordedPaths(ignored: $this->ignored, failureOnly: array_flip($paths));
    }
}
