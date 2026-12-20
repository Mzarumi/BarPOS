<?php

declare(strict_types=1);

namespace App\Modules\Security\Services;

use App\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Security\Models\Permission;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Models\RolePermission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PermissionResolver
{
    public function isSuper(User $user, Company $company): bool
    {
        return (bool) $this->userPermissionProfile($user, $company)['is_super'];
    }

    public function can(User $user, Company $company, string $permissionCode): bool
    {
        $profile = $this->userPermissionProfile($user, $company);

        if ($profile['is_super']) {
            return true;
        }

        if (empty($profile['rules'])) {
            return false;
        }

        // Walk from most-specific permission code up through dot ancestors
        foreach ($this->ancestryChain($permissionCode) as $code) {
            if (! isset($profile['rules'][$code])) {
                continue;
            }

            $effects = $profile['rules'][$code]['effects'];
            if (in_array('deny', $effects, true)) {
                return false;
            }

            if (in_array('allow', $effects, true)) {
                return true;
            }
        }

        return false;
    }

    public function constraint(User $user, Company $company, string $permissionCode, string $key, mixed $default = null): mixed
    {
        $profile = $this->userPermissionProfile($user, $company);

        if ($profile['is_super']) {
            return $default === null ? 100 : max(100, (float) $default);
        }

        if (! $this->can($user, $company, $permissionCode)) {
            return $default;
        }

        $values = [];
        foreach ($this->ancestryChain($permissionCode) as $code) {
            if (! isset($profile['rules'][$code])) {
                continue;
            }

            foreach ($profile['rules'][$code]['constraints'] as $constraintSet) {
                if (is_array($constraintSet) && array_key_exists($key, $constraintSet)) {
                    $values[] = $constraintSet[$key];
                }
            }

            if (! empty($values)) {
                break;
            }
        }

        if (empty($values)) {
            return $default;
        }

        $numeric = array_filter($values, fn ($v) => is_numeric($v));
        if (count($numeric) === count($values)) {
            return max(array_map('floatval', $numeric));
        }

        return end($values);
    }

    /**
     * Build nested pyramid permission tree annotated with a role's explicit and inherited states.
     *
     * @return array<int, array<string, mixed>>
     */
    public function treeForRole(Role $role): array
    {
        $permissions = Permission::query()
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $explicit = RolePermission::withoutGlobalScopes()
            ->where('role_id', $role->id)
            ->get()
            ->keyBy('permission_id');

        $byParent = $permissions->groupBy(fn (Permission $p) => $p->parent_id ?? 0);

        $build = function (int $parentId, ?string $inheritedEffect) use (&$build, $byParent, $explicit, $role): array {
            /** @var Collection<int, Permission> $children */
            $children = $byParent->get($parentId, collect());
            $nodes = [];

            foreach ($children as $perm) {
                /** @var RolePermission|null $rp */
                $rp = $explicit->get($perm->id);
                $explicitEffect = $rp?->effect;
                $effectiveEffect = $role->is_super
                    ? 'allow'
                    : ($explicitEffect ?? $inheritedEffect ?? 'none');

                $nodes[] = [
                    'id' => $perm->id,
                    'code' => $perm->code,
                    'name' => $perm->name,
                    'description' => $perm->description,
                    'module_key' => $perm->module_key,
                    'node_type' => $perm->node_type,
                    'depth' => $perm->depth,
                    'constraint_schema' => $perm->constraint_schema,
                    'explicit_effect' => $explicitEffect, // allow | deny | null
                    'effective_effect' => $effectiveEffect, // allow | deny | none
                    'constraints' => $rp?->constraints ?? [],
                    'children' => $build($perm->id, $explicitEffect ?? $inheritedEffect),
                ];
            }

            return $nodes;
        };

        return $build(0, null);
    }

    public function setRolePermission(Role $role, int $permissionId, ?string $effect, ?array $constraints = null): void
    {
        if ($effect === null || $effect === 'inherit' || $effect === 'none') {
            RolePermission::withoutGlobalScopes()
                ->where('role_id', $role->id)
                ->where('permission_id', $permissionId)
                ->delete();
        } else {
            $effect = in_array($effect, ['allow', 'deny'], true) ? $effect : 'allow';
            RolePermission::withoutGlobalScopes()->updateOrCreate(
                [
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                ],
                [
                    'company_id' => $role->company_id,
                    'effect' => $effect,
                    'constraints' => $constraints,
                ]
            );
        }

        $this->forgetCompanyCache($role->company_id);
    }

    public function forgetCompanyCache(int $companyId): void
    {
        $versionKey = "perm_cache_ver:{$companyId}";
        $current = (int) Cache::get($versionKey, 1);
        Cache::forever($versionKey, $current + 1);
    }

    public function forgetUserCache(int $companyId, int $userId): void
    {
        $version = (int) Cache::get("perm_cache_ver:{$companyId}", 1);
        Cache::forget("perm_profile:{$companyId}:{$userId}:v{$version}");
    }

    /**
     * @return array<int, string>
     */
    private function ancestryChain(string $code): array
    {
        $parts = explode('.', trim($code));
        $chain = [];
        while (count($parts) > 0) {
            $chain[] = implode('.', $parts);
            array_pop($parts);
        }

        return $chain;
    }

    /**
     * @return array{is_super: bool, rules: array<string, array{effects: array<int, string>, constraints: array<int, array|null>}>}
     */
    private function userPermissionProfile(User $user, Company $company): array
    {
        $version = (int) Cache::get("perm_cache_ver:{$company->id}", 1);
        $cacheKey = "perm_profile:{$company->id}:{$user->id}:v{$version}";

        return Cache::remember($cacheKey, 300, function () use ($user, $company): array {
            $roleIds = DB::table('company_user_roles')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->pluck('role_id')
                ->all();

            if (empty($roleIds)) {
                return ['is_super' => false, 'rules' => []];
            }

            $roles = Role::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('id', $roleIds)
                ->get();

            if ($roles->contains(fn (Role $r) => $r->is_super)) {
                return ['is_super' => true, 'rules' => []];
            }

            $rows = RolePermission::withoutGlobalScopes()
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->where('role_permissions.company_id', $company->id)
                ->whereIn('role_permissions.role_id', $roles->pluck('id')->all())
                ->select([
                    'permissions.code',
                    'role_permissions.effect',
                    'role_permissions.constraints',
                ])
                ->get();

            $rules = [];
            foreach ($rows as $row) {
                $rules[$row->code]['effects'][] = $row->effect;
                $constraints = is_string($row->constraints)
                    ? json_decode($row->constraints, true)
                    : $row->constraints;
                if ($row->effect === 'allow' && is_array($constraints)) {
                    $rules[$row->code]['constraints'][] = $constraints;
                } else {
                    $rules[$row->code]['constraints'] ??= [];
                }
            }

            return ['is_super' => false, 'rules' => $rules];
        });
    }
}
