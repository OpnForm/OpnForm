<?php

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\RoleMapper;

uses()->group('oidc', 'feature');

describe('RoleMapper', function (): void {
    it('returns null when no groups provided', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [
                'group_role_mappings' => [
                    ['idp_group' => 'admins', 'role' => 'admin'],
                ],
            ],
        ]);

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, []))->toBeNull();
    });

    it('returns null when no mappings configured', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [],
        ]);

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, ['admins']))->toBeNull();
    });

    it('returns null when groups do not match any mapping', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [
                'group_role_mappings' => [
                    ['idp_group' => 'admins', 'role' => 'admin'],
                ],
            ],
        ]);

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, ['users']))->toBeNull();
    });

    it('maps single group to role', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [
                'group_role_mappings' => [
                    ['idp_group' => 'admins', 'role' => 'admin'],
                ],
            ],
        ]);

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, ['admins']))->toBe('admin');
    });

    it('prioritizes workspace roles regardless of mapping order', function (): void {
        $connection = IdentityConnection::factory()->withRoleMappings([
            ['idp_group' => 'admins', 'role' => 'admin'],
            ['idp_group' => 'readers', 'role' => 'readonly'],
            ['idp_group' => 'writers', 'role' => 'user'],
        ])->make();

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, ['readers']))->toBe('readonly')
            ->and($mapper->mapGroupsToRole($connection, ['writers', 'readers']))->toBe('user')
            ->and($mapper->mapGroupsToRole($connection, ['readers', 'admins', 'writers']))->toBe('admin');
    });

    it('preserves legacy editing rights without masking an admin mapping', function (string $legacy): void {
        $connection = IdentityConnection::factory()->withRoleMappings([
            ['idp_group' => 'legacy', 'role' => $legacy],
            ['idp_group' => 'admins', 'role' => 'admin'],
        ])->make();

        $mapper = new RoleMapper();
        expect($mapper->mapGroupsToRole($connection, ['legacy']))->toBe('user')
            ->and($mapper->mapGroupsToRole($connection, ['legacy', 'admins']))->toBe('admin');
    })->with(['owner', 'editor', 'member']);

    it('handles invalid mapping entries gracefully', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [
                'group_role_mappings' => [
                    ['idp_group' => 'admins', 'role' => 'admin'],
                    ['invalid' => 'mapping'], // Missing required fields
                    ['idp_group' => 'users'], // Missing role
                    ['role' => 'member'], // Missing idp_group
                ],
            ],
        ]);

        $mapper = new RoleMapper();
        // Should still work with valid mappings
        expect($mapper->mapGroupsToRole($connection, ['admins']))->toBe('admin');
        expect($mapper->mapGroupsToRole($connection, ['users']))->toBeNull();
    });

    it('handles case-sensitive group matching', function (): void {
        $connection = IdentityConnection::factory()->create([
            'options' => [
                'group_role_mappings' => [
                    ['idp_group' => 'Admins', 'role' => 'admin'],
                ],
            ],
        ]);

        $mapper = new RoleMapper();
        // Should be case-sensitive
        expect($mapper->mapGroupsToRole($connection, ['Admins']))->toBe('admin');
        expect($mapper->mapGroupsToRole($connection, ['admins']))->toBeNull();
    });
});
