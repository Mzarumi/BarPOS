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

    public ?string $errorMessage = null;

    public bool $showPasswordModal = false;

    public ?int $passwordUserId = null;

    public string $passwordUserEmail = '';

    public string $resetPasswordValue = '';

    public function openCreateModal(): void
    {
        $this->reset(['name', 'email', 'password', 'initialRoleId', 'errorMessage']);
        $this->showCreateModal = true;
    }

    public function openPasswordModal(int $userId, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('security.users.edit'), 403);
        $this->reset(['resetPasswordValue', 'errorMessage']);
        $company = $companyContext->current();
        $user = $company->users()->where('users.id', $userId)->firstOrFail();

        $this->passwordUserId = $user->id;
        $this->passwordUserEmail = $user->email;
        $this->showPasswordModal = true;
    }

    public function saveResetPassword(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('security.users.edit'), 403);
        $this->errorMessage = null;

        $this->validate([
            'resetPasswordValue' => ['required', 'string', 'min:8'],
        ]);

        $company = $companyContext->current();
        $user = $company->users()->where('users.id', $this->passwordUserId)->firstOrFail();
        $user->update(['password' => Hash::make($this->resetPasswordValue)]);

        $this->showPasswordModal = false;
        $this->reset(['passwordUserId', 'passwordUserEmail', 'resetPasswordValue']);
        $this->feedback = "Updated password for [{$user->email}].";
    }

    public function toggleUserActive(int $userId, CompanyContext $companyContext, PermissionResolver $resolver): void
    {
        abort_unless(auth()->user()->hasPermission('security.users.edit'), 403);
        $this->errorMessage = null;

        if ($userId === auth()->id()) {
            $this->errorMessage = 'You cannot suspend your own signed-in user account.';

            return;
        }

        $company = $companyContext->current();
        $user = $company->users()->where('users.id', $userId)->firstOrFail();
        $nextActive = ! (bool) $user->pivot->is_active;

        DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->update(['is_active' => $nextActive, 'updated_at' => now()]);

        $resolver->forgetUserCache($company->id, $user->id);
        $this->feedback = $nextActive
            ? "Reactivated [{$user->email}] in {$company->name}."
            : "Suspended [{$user->email}] from accessing {$company->name}.";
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
        $this->errorMessage = null;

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
