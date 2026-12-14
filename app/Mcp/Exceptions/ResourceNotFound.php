<?php

namespace App\Mcp\Exceptions;

use RuntimeException;

/**
 * A resource URI that matches a template but names nothing the user can
 * see. App\Mcp\Methods\ReadResource reports it exactly like a URI that
 * matches no resource at all, so the two cannot be told apart.
 */
class ResourceNotFound extends RuntimeException
{
    public function __construct(public readonly string $uri)
    {
        parent::__construct("Resource [{$uri}] not found.");
    }
}
