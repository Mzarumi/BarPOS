<?php

namespace App\Models;

use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Services\PermissionResolver;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')
            ->withPivot(['is_default', 'is_active'])
            ->withTimestamps();
    }

    public function rolesInCompany(?Company $company = null): Collection
    {
        $company ??= app(CompanyContext::class)->current();
        if (! $company) {
            return new Collection;
        }

        return Role::withoutGlobalScopes()
            ->join('company_user_roles', 'company_user_roles.role_id', '=', 'roles.id')
            ->where('company_user_roles.company_id', $company->id)
            ->where('company_user_roles.user_id', $this->id)
            ->select('roles.*')
            ->get();
    }

    public function hasPermission(string $permissionCode, ?Company $company = null): bool
    {
        $company ??= app(CompanyContext::class)->current();
        if (! $company) {
            return false;
        }

        return app(PermissionResolver::class)->can($this, $company, $permissionCode);
    }

    public function permissionConstraint(string $permissionCode, string $key, mixed $default = null, ?Company $company = null): mixed
    {
        $company ??= app(CompanyContext::class)->current();
        if (! $company) {
            return $default;
        }

        return app(PermissionResolver::class)->constraint($this, $company, $permissionCode, $key, $default);
    }
}
