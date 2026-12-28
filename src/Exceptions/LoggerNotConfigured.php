<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Exceptions;

use LogicException;

/**
 * Raised when a middleware is built without a logger.
 */
final class LoggerNotConfigured extends LogicException
{
}
