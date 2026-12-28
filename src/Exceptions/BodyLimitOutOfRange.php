<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the limit of the logged body is negative.
 */
final class BodyLimitOutOfRange extends InvalidArgumentException
{
}
