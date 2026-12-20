<?php

declare(strict_types=1);

namespace App\Modules\Company\Models;

use App\Models\User;
use App\Modules\Core\Models\CompanyFeature;
use App\Modules\Security\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'code',
        'name',
        'legal_name',
        'currency_code',
        'tax_pin',
        'is_demo',
        'is_active',
        'experience_tier',
        'copied_from_company_id',
        'settings',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
            'is_active' => 'boolean',
            'settings' => 'array',
            'ext_attributes' => 'array',
        ];
    }

    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_company_id');
    }

    public function features(): HasMany
    {
        return $this->hasMany(CompanyFeature::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class)->withoutGlobalScopes();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->withPivot(['is_default', 'is_active'])
            ->withTimestamps();
    }
}
