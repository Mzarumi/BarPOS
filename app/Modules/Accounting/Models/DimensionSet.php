<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DimensionSet extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'signature_hash',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(DimensionSetEntry::class)->withoutGlobalScopes();
    }
}
