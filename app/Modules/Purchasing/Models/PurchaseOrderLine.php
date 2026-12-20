<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'purchase_order_id',
        'line_no',
        'item_id',
        'unit_of_measure_code',
        'qty_per_unit_of_measure',
        'quantity_ordered',
        'quantity_received',
        'unit_cost',
        'vat_percent',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty_per_unit_of_measure' => 'decimal:4',
            'quantity_ordered' => 'decimal:4',
            'quantity_received' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'vat_percent' => 'decimal:4',
            'line_total' => 'decimal:4',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withoutGlobalScopes();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes();
    }
}
