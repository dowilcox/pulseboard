<?php

namespace App\Mcp\Support;

use Laravel\Mcp\Server\Registrar;

/**
 * Access levels a user can grant an OAuth-connected MCP client on the
 * consent screen, and the token scopes each one issues.
 *
 * The scopes reuse the Sanctum ability names (read, write, manage), so
 * PulseBoardTool::ensureTokenAbility() checks Passport and Sanctum tokens
 * the same way through $user->tokenCan(). Each level includes the ones
 * below it, like Sanctum tokens created in the UI ("read" + "write").
 * Every OAuth token also carries laravel/mcp's "mcp:use" scope.
 */
final class OAuthAccess
{
    /**
     * Level => token abilities, lowest first.
     *
     * @var array<string, list<string>>
     */
    public const LEVELS = [
        'read' => ['read'],
        'write' => ['read', 'write'],
        'manage' => ['read', 'write', 'manage'],
    ];

    public const DEFAULT_LEVEL = 'read';

    /**
     * Scope descriptions registered with Passport (Passport::tokensCan()).
     *
     * @return array<string, string>
     */
    public static function scopeDescriptions(): array
    {
        return [
            Registrar::OAUTH_SCOPE => 'Use the PulseBoard MCP server',
            'read' => 'Read your teams, boards and tasks',
            'write' => 'Create and change tasks, comments and checklists',
            'manage' => 'Change team structure: boards, columns, labels and members',
        ];
    }

    /**
     * @return list<string>
     */
    public static function scopesFor(string $level): array
    {
        return [Registrar::OAUTH_SCOPE, ...(self::LEVELS[$level] ?? self::LEVELS[self::DEFAULT_LEVEL])];
    }

    /**
     * The highest level the given scopes add up to (null if none).
     *
     * @param  array<int, string>  $scopes
     */
    public static function levelFor(array $scopes): ?string
    {
        foreach (array_reverse(self::LEVELS, true) as $level => $abilities) {
            if (array_diff($abilities, $scopes) === []) {
                return $level;
            }
        }

        return null;
    }
}
