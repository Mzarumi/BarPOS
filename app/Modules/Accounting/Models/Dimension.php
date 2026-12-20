<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dimension extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'is_global_1',
        'is_global_2',
    ];

    protected function casts(): array
    {
        return [
            'is_global_1' => 'boolean',
            'is_global_2' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(DimensionValue::class)->withoutGlobalScopes();
    }
}
