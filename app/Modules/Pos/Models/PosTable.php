<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PosTable extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'area',
        'capacity',
        'status',
        'is_active',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }

    public function openSale(): HasOne
    {
        return $this->hasOne(PosSale::class, 'pos_table_id')
            ->withoutGlobalScopes()
            ->where('status', 'open')
            ->latestOfMany();
    }
}
