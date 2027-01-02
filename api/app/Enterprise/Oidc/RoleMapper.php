<?php

namespace App\Enterprise\Oidc;

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Models\User;

class RoleMapper
{
    private const array PRIORITY = [
        User::ROLE_ADMIN => 3,
        User::ROLE_USER => 2,
        User::ROLE_READONLY => 1,
    ];

    /**
     * Legacy "owner" never granted workspace admin rights. Preserve effective
     * access for old configurations and clients without promoting anyone.
     * @param array<string, mixed> $options
     */
    public static function normalizeOptions(array $options): array
    {
        if (!is_array($options['group_role_mappings'] ?? null)) {
            return $options;
        }

        // Sparse numeric keys would serialize to an object rather than a list.
        $options['group_role_mappings'] = array_values($options['group_role_mappings']);
        foreach ($options['group_role_mappings'] as $index => $mapping) {
            if (in_array($mapping['role'] ?? null, ['owner', 'editor', 'member'], true)) {
                $options['group_role_mappings'][$index]['role'] = User::ROLE_USER;
            }
        }

        return $options;
    }

    public function mapGroupsToRole(IdentityConnection $connection, array $groups): ?string
    {
        if (!$groups || !is_array($connection->options['group_role_mappings'] ?? null)) {
            return null;
        }

        $options = self::normalizeOptions($connection->options);
        $highestRole = null;
        $highestPriority = 0;

        foreach ($options['group_role_mappings'] as $mapping) {
            if (!isset($mapping['idp_group']) || !in_array($mapping['idp_group'], $groups, true)) {
                continue;
            }

            $role = $mapping['role'] ?? null;
            $priority = is_string($role) ? (self::PRIORITY[$role] ?? 0) : 0;
            if ($priority > $highestPriority) {
                $highestPriority = $priority;
                $highestRole = $role;
            }
        }

        return $highestRole;
    }
}
