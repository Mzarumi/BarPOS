<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemUnitOfMeasure extends Model
{
    use BelongsToCompany;

    protected $table = 'item_units_of_measure';

    protected $fillable = [
        'company_id',
        'item_id',
        'code',
        'qty_per_unit_of_measure',
        'selling_price',
        'barcode',
    ];

    protected function casts(): array
    {
        return [
            'qty_per_unit_of_measure' => 'decimal:4',
            'selling_price' => 'decimal:4',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes();
    }
}
