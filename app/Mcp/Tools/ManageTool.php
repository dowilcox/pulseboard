<?php

namespace App\Mcp\Tools;

use App\Mcp\Exceptions\ToolException;
use App\Models\User;
use Laravel\Mcp\Request;

/**
 * Base class for structural / administrative tools (boards, columns, custom
 * fields, members), the REST API's "manage" tier.
 *
 * These tools are only registered for tokens with the "manage" ability, so
 * ordinary read/write agents never see them in tools/list (and cannot call
 * them). The ability is still enforced in PulseBoardTool::handle(), and
 * team policies apply on top, exactly as in the web UI and REST API.
 */
abstract class ManageTool extends PulseBoardTool
{
    protected ?string $ability = 'manage';

    /**
     * Called by laravel/mcp (through the container) for tools/list and
     * tools/call; returning false hides the tool for this request.
     */
    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        try {
            $this->ensureTokenAbility($user, 'manage');
        } catch (ToolException) {
            return false;
        }

        return true;
    }
}
