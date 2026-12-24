<?php

declare(strict_types=1);

namespace App\Livewire\Security;

use App\Models\User;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Services\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Users & Company Role Access')]
class UserRoleManager extends Component
{
    public bool $showCreateModal = false;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public ?int $initialRoleId = null;

    public ?string $feedback = null;

    public function openCreateModal(): void
    {
        $this->reset(['name', 'email', 'password', 'initialRoleId']);
        $this->showCreateModal = true;
    }

    public function createUser(CompanyContext $companyContext, PermissionResolver $resolver): void
    {
        abort_unless(auth()->user()->hasPermission('security.users.create'), 403);

        $company = $companyContext->current();
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $user = User::firstOrCreate(
            ['email' => $this->email],
            ['name' => $this->name, 'password' => Hash::make($this->password)]
        );

        $hasAnyDefault = DB::table('company_user')
            ->where('user_id', $user->id)
            ->where('is_default', true)
            ->exists();

        DB::table('company_user')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user->id],
            [
                'is_active' => true,
                'is_default' => ! $hasAnyDefault,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        if ($this->initialRoleId) {
            DB::table('company_user_roles')->updateOrInsert(
                ['company_id' => $company->id, 'user_id' => $user->id, 'role_id' => $this->initialRoleId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        $resolver->forgetUserCache($company->id, $user->id);
        $this->showCreateModal = false;
        $this->feedback = "User [{$user->email}] added to {$company->name}.";
    }

    public function toggleRole(int $userId, int $roleId, CompanyContext $companyContext, PermissionResolver $resolver): void
    {
        abort_unless(auth()->user()->hasPermission('security.users.assign_roles'), 403);

        $company = $companyContext->current();
        $exists = DB::table('company_user_roles')
            ->where('company_id', $company->id)
            ->where('user_id', $userId)
            ->where('role_id', $roleId)
            ->exists();

        if ($exists) {
            DB::table('company_user_roles')
                ->where('company_id', $company->id)
                ->where('user_id', $userId)
                ->where('role_id', $roleId)
                ->delete();
        } else {
            DB::table('company_user_roles')->insert([
                'company_id' => $company->id,
                'user_id' => $userId,
                'role_id' => $roleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $resolver->forgetUserCache($company->id, $userId);
        $this->feedback = 'Updated role assignments.';
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        $roles = Role::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->orderBy('code')
            ->get();

        $users = $company->users()->orderBy('name')->get();
        $assignments = DB::table('company_user_roles')
            ->where('company_id', $company->id)
            ->get()
            ->groupBy('user_id')
            ->map(fn ($group) => $group->pluck('role_id')->all())
            ->all();

        return view('livewire.security.user-role-manager', [
            'company' => $company,
            'roles' => $roles,
            'users' => $users,
            'assignments' => $assignments,
        ]);
    }
}
