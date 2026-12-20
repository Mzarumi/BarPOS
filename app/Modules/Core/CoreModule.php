<?php

declare(strict_types=1);

namespace App\Modules\Core;

use App\Modules\Core\Contracts\PosModuleContract;

class CoreModule implements PosModuleContract
{
    public function key(): string
    {
        return 'core';
    }

    public function name(): string
    {
        return 'Platform Core & Setup';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'core', 'name' => 'Platform Core', 'parent' => null, 'node_type' => 'module', 'description' => 'System setup, feature flags, number series, and audit logs.'],
            ['code' => 'core.settings', 'name' => 'System Settings', 'parent' => 'core', 'node_type' => 'submodule'],
            ['code' => 'core.settings.view', 'name' => 'View Settings', 'parent' => 'core.settings', 'node_type' => 'action'],
            ['code' => 'core.settings.edit', 'name' => 'Edit Settings', 'parent' => 'core.settings', 'node_type' => 'action'],
            ['code' => 'core.features', 'name' => 'Feature Flags & Tiers', 'parent' => 'core', 'node_type' => 'submodule'],
            ['code' => 'core.features.manage', 'name' => 'Toggle Features & Experience Tier', 'parent' => 'core.features', 'node_type' => 'action'],
            ['code' => 'core.no_series', 'name' => 'Number Series', 'parent' => 'core', 'node_type' => 'submodule'],
            ['code' => 'core.no_series.manage', 'name' => 'Manage Number Series', 'parent' => 'core.no_series', 'node_type' => 'action'],
            ['code' => 'core.audit_log', 'name' => 'Audit Trail', 'parent' => 'core', 'node_type' => 'submodule'],
            ['code' => 'core.audit_log.view', 'name' => 'View Audit Log', 'parent' => 'core.audit_log', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'multi_branch_tills',
                'name' => 'Multi-Branch & Multi-Till',
                'module' => 'core',
                'description' => 'Operate multiple branches, bar locations, and cashier tills with dimension tracking.',
                'default_simple' => false,
                'default_full' => true,
            ],
        ];
    }

    public function register(): void
    {
    }
}
