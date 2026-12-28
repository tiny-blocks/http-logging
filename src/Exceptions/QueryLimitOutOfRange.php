<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the limit of the logged query is negative.
 */
final class QueryLimitOutOfRange extends InvalidArgumentException
{
}
