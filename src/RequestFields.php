<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Logging;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Defines the fields of the application that the request entry and the response entry carry.
 */
interface RequestFields
{
    /**
     * Returns the fields added to both entries of a request.
     *
     * <p>It is called once for each logged request, before the handler runs. A field that an entry already has is
     * never replaced. An exception raised here loses only the added fields.</p>
     *
     * <p>A seekable body returns to its position after this call. Do not read one that is not seekable, because the
     * handler would receive it empty.</p>
     *
     * @param ServerRequestInterface $request The request being logged.
     * @return array<array-key, mixed> The fields by name.
     */
    public function fieldsOf(ServerRequestInterface $request): array;
}
