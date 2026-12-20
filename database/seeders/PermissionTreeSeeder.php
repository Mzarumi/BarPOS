<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Core\Services\ModuleRegistry;
use App\Modules\Security\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionTreeSeeder extends Seeder
{
    public function run(): void
    {
        $registry = app(ModuleRegistry::class);
        $definitions = $registry->permissions();
        $codeToId = [];

        $order = 10;
        foreach ($definitions as $def) {
            $parentCode = $def['parent'] ?? null;
            $parentId = $parentCode ? ($codeToId[$parentCode] ?? Permission::where('code', $parentCode)->value('id')) : null;
            $depth = substr_count($def['code'], '.');
            $moduleKey = explode('.', $def['code'])[0];

            $perm = Permission::query()->updateOrCreate(
                ['code' => $def['code']],
                [
                    'parent_id' => $parentId,
                    'name' => $def['name'],
                    'description' => $def['description'] ?? null,
                    'module_key' => $moduleKey,
                    'node_type' => $def['node_type'] ?? 'action',
                    'depth' => $depth,
                    'sort_order' => $order,
                    'constraint_schema' => $def['constraint_schema'] ?? null,
                ]
            );

            $codeToId[$perm->code] = $perm->id;
            $order += 10;
        }
    }
}
