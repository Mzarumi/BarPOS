<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DimensionValue extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'dimension_id',
        'code',
        'name',
        'blocked',
    ];

    protected function casts(): array
    {
        return [
            'blocked' => 'boolean',
        ];
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(Dimension::class)->withoutGlobalScopes();
    }
}
