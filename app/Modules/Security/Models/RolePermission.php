<?php

declare(strict_types=1);

namespace App\Modules\Security\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RolePermission extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'role_id',
        'permission_id',
        'effect',
        'constraints',
    ];

    protected function casts(): array
    {
        return [
            'constraints' => 'array',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScopes();
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
