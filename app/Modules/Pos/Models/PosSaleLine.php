<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'pos_sale_id',
        'line_no',
        'item_id',
        'item_name',
        'unit_of_measure_code',
        'qty_per_unit_of_measure',
        'quantity',
        'unit_price',
        'discount_percent',
        'discount_amount',
        'vat_percent',
        'vat_amount',
        'line_total',
        'total_cost',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty_per_unit_of_measure' => 'decimal:4',
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'vat_percent' => 'decimal:4',
            'vat_amount' => 'decimal:4',
            'line_total' => 'decimal:4',
            'total_cost' => 'decimal:4',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id')->withoutGlobalScopes();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes();
    }
}
