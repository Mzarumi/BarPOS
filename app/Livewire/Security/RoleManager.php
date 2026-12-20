<?php

declare(strict_types=1);

namespace App\Livewire\Security;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Security\Models\Permission;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Models\RolePermission;
use App\Modules\Security\Services\PermissionResolver;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Roles & Pyramid Permissions')]
class RoleManager extends Component
{
    public ?int $selectedRoleId = null;

    public bool $showCreateModal = false;

    public string $newRoleCode = '';

    public string $newRoleName = '';

    public string $newRoleDescription = '';

    public ?int $cloneFromRoleId = null;

    /** @var array<int, string> */
    public array $constraints = [];

    public ?string $feedback = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $firstRole = Role::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->orderByDesc('is_super')
            ->orderBy('code')
            ->first();

        $this->selectedRoleId = $firstRole?->id;
        $this->loadConstraints();
    }

    public function selectRole(int $roleId): void
    {
        $this->selectedRoleId = $roleId;
        $this->feedback = null;
        $this->loadConstraints();
    }

    public function setPermissionEffect(
        int $permissionId,
        string $effect,
        CompanyContext $companyContext,
        PermissionResolver $resolver,
    ): void {
        abort_unless(auth()->user()->hasPermission('security.permissions.configure'), 403);

        $company = $companyContext->current();
        $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->selectedRoleId);

        if ($role->is_super) {
            return;
        }

        $constraintPayload = null;
        if ($effect === 'allow' && isset($this->constraints[$permissionId]) && $this->constraints[$permissionId] !== '') {
            $perm = Permission::find($permissionId);
            if ($perm && ! empty($perm->constraint_schema)) {
                $firstKey = array_key_first($perm->constraint_schema);
                $constraintPayload = [$firstKey => (float) $this->constraints[$permissionId]];
            }
        }

        $resolver->setRolePermission($role, $permissionId, $effect, $constraintPayload);
        $this->feedback = "Updated permission rule on role [{$role->code}].";
    }

    public function saveConstraint(
        int $permissionId,
        CompanyContext $companyContext,
        PermissionResolver $resolver,
    ): void {
        abort_unless(auth()->user()->hasPermission('security.permissions.configure'), 403);

        $company = $companyContext->current();
        $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->selectedRoleId);
        $perm = Permission::findOrFail($permissionId);

        if (empty($perm->constraint_schema)) {
            return;
        }

        $firstKey = array_key_first($perm->constraint_schema);
        $val = isset($this->constraints[$permissionId]) && $this->constraints[$permissionId] !== ''
            ? (float) $this->constraints[$permissionId]
            : null;

        $payload = $val !== null ? [$firstKey => $val] : null;
        $resolver->setRolePermission($role, $permissionId, 'allow', $payload);
        $this->feedback = "Saved limit [{$firstKey} = ".($val ?? 'none')."] on [{$perm->code}].";
    }

    public function openCreateModal(?int $cloneFromId = null): void
    {
        $this->reset(['newRoleCode', 'newRoleName', 'newRoleDescription']);
        $this->cloneFromRoleId = $cloneFromId;
        $this->showCreateModal = true;
    }

    public function createRole(CompanyContext $companyContext, PermissionResolver $resolver): void
    {
        $perm = $this->cloneFromRoleId ? 'security.roles.clone' : 'security.roles.create';
        abort_unless(auth()->user()->hasPermission($perm), 403);

        $company = $companyContext->current();
        $this->validate([
            'newRoleCode' => ['required', 'string', 'max:40', 'alpha_dash'],
            'newRoleName' => ['required', 'string', 'max:120'],
        ]);

        $code = strtoupper($this->newRoleCode);
        $exists = Role::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', $code)
            ->exists();

        if ($exists) {
            $this->addError('newRoleCode', "Role code [{$code}] already exists in this company.");

            return;
        }

        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => $code,
            'name' => $this->newRoleName,
            'description' => $this->newRoleDescription,
            'is_system' => false,
            'is_super' => false,
        ]);

        if ($this->cloneFromRoleId) {
            $sourceRules = RolePermission::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('role_id', $this->cloneFromRoleId)
                ->get();

            foreach ($sourceRules as $sr) {
                RolePermission::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'role_id' => $role->id,
                    'permission_id' => $sr->permission_id,
                    'effect' => $sr->effect,
                    'constraints' => $sr->constraints,
                ]);
            }
            $resolver->forgetCompanyCache($company->id);
        }

        $this->showCreateModal = false;
        $this->selectedRoleId = $role->id;
        $this->loadConstraints();
        $this->feedback = "Created role [{$role->code} - {$role->name}].";
    }

    public function deleteRole(int $roleId, CompanyContext $companyContext, PermissionResolver $resolver): void
    {
        abort_unless(auth()->user()->hasPermission('security.roles.delete'), 403);

        $company = $companyContext->current();
        $role = Role::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($roleId);

        if ($role->is_system || $role->is_super) {
            $this->feedback = 'System roles cannot be deleted.';

            return;
        }

        $role->delete();
        $resolver->forgetCompanyCache($company->id);
        $this->feedback = "Deleted custom role [{$role->code}].";

        $next = Role::withoutGlobalScopes()->where('company_id', $company->id)->first();
        $this->selectedRoleId = $next?->id;
        $this->loadConstraints();
    }

    private function loadConstraints(): void
    {
        $this->constraints = [];
        if (! $this->selectedRoleId) {
            return;
        }

        $rows = RolePermission::withoutGlobalScopes()
            ->with('permission')
            ->where('role_id', $this->selectedRoleId)
            ->get();

        foreach ($rows as $row) {
            if ($row->permission && ! empty($row->permission->constraint_schema) && is_array($row->constraints)) {
                $firstKey = array_key_first($row->permission->constraint_schema);
                $this->constraints[$row->permission_id] = (string) ($row->constraints[$firstKey] ?? '');
            }
        }
    }

    public function render(CompanyContext $companyContext, PermissionResolver $resolver): View
    {
        $company = $companyContext->current();
        $roles = Role::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->orderByDesc('is_super')
            ->orderBy('code')
            ->get();

        $selectedRole = $roles->firstWhere('id', $this->selectedRoleId);
        $tree = $selectedRole ? $resolver->treeForRole($selectedRole) : [];

        return view('livewire.security.role-manager', [
            'company' => $company,
            'roles' => $roles,
            'selectedRole' => $selectedRole,
            'tree' => $tree,
        ]);
    }
}
