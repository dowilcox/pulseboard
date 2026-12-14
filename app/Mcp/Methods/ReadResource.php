<?php

namespace App\Mcp\Methods;

use App\Mcp\Exceptions\ResourceNotFound;
use Laravel\Mcp\Enums\ErrorCode;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server\Methods\ReadResource as BaseReadResource;
use Throwable;

/**
 * resources/read, reporting ResourceNotFound from a resource template with
 * the same error code, message shape and data as laravel/mcp uses for a
 * URI that matches no resource (otherwise it would become an internal
 * error). A board on another team and a board that does not exist are
 * indistinguishable.
 */
class ReadResource extends BaseReadResource
{
    protected function toJsonRpcException(Throwable $e, mixed $requestId): JsonRpcException
    {
        if ($e instanceof ResourceNotFound) {
            return new JsonRpcException($e->getMessage(), ErrorCode::INVALID_PARAMS->value, $requestId, ['uri' => $e->uri]);
        }

        return parent::toJsonRpcException($e, $requestId);
    }
}
