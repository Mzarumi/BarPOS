<?php

declare(strict_types=1);

namespace App\Modules\Security;

use App\Modules\Core\Contracts\PosModuleContract;

class SecurityModule implements PosModuleContract
{
    public function key(): string
    {
        return 'security';
    }

    public function name(): string
    {
        return 'Roles & Pyramid Permissions';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'security', 'name' => 'Security & Roles', 'parent' => null, 'node_type' => 'module', 'description' => 'Manage users, custom roles, and pyramid permission sets.'],
            ['code' => 'security.users', 'name' => 'Users', 'parent' => 'security', 'node_type' => 'submodule'],
            ['code' => 'security.users.view', 'name' => 'View Users', 'parent' => 'security.users', 'node_type' => 'action'],
            ['code' => 'security.users.create', 'name' => 'Create Users', 'parent' => 'security.users', 'node_type' => 'action'],
            ['code' => 'security.users.edit', 'name' => 'Edit Users', 'parent' => 'security.users', 'node_type' => 'action'],
            ['code' => 'security.users.assign_roles', 'name' => 'Assign Company Roles', 'parent' => 'security.users', 'node_type' => 'action'],
            ['code' => 'security.roles', 'name' => 'Roles & Permission Sets', 'parent' => 'security', 'node_type' => 'submodule'],
            ['code' => 'security.roles.view', 'name' => 'View Roles', 'parent' => 'security.roles', 'node_type' => 'action'],
            ['code' => 'security.roles.create', 'name' => 'Create Custom Roles', 'parent' => 'security.roles', 'node_type' => 'action'],
            ['code' => 'security.roles.edit', 'name' => 'Edit Role Details', 'parent' => 'security.roles', 'node_type' => 'action'],
            ['code' => 'security.roles.clone', 'name' => 'Clone Role', 'parent' => 'security.roles', 'node_type' => 'action'],
            ['code' => 'security.roles.delete', 'name' => 'Delete Custom Role', 'parent' => 'security.roles', 'node_type' => 'action'],
            ['code' => 'security.permissions', 'name' => 'Permission Tree Configuration', 'parent' => 'security', 'node_type' => 'submodule'],
            ['code' => 'security.permissions.configure', 'name' => 'Configure Role Pyramid Permissions', 'parent' => 'security.permissions', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [];
    }

    public function register(): void
    {
    }
}
