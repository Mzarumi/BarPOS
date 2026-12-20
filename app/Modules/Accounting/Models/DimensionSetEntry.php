<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DimensionSetEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'dimension_set_id',
        'dimension_id',
        'dimension_value_id',
    ];

    public function dimensionSet(): BelongsTo
    {
        return $this->belongsTo(DimensionSet::class)->withoutGlobalScopes();
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(Dimension::class)->withoutGlobalScopes();
    }

    public function dimensionValue(): BelongsTo
    {
        return $this->belongsTo(DimensionValue::class)->withoutGlobalScopes();
    }
}
