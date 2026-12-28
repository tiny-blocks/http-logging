<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging\Internal;

use Psr\Http\Message\ResponseInterface;

/**
 * Defines the logging of one request and its response, from the start of the handler to its end.
 */
interface Exchange
{
    /**
     * Writes the entries that depend on the response.
     *
     * @param ResponseInterface $response The response returned by the handler.
     */
    public function complete(ResponseInterface $response): void;
}
