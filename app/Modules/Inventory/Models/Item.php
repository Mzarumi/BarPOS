<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\VatProdPostingGroup;
use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Item extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'no',
        'barcode',
        'name',
        'item_category_id',
        'item_type',
        'base_unit_of_measure',
        'costing_method',
        'unit_cost',
        'unit_price',
        'inventory_posting_group_id',
        'gen_prod_posting_group_id',
        'vat_prod_posting_group_id',
        'reorder_point',
        'is_pos_visible',
        'blocked',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'reorder_point' => 'decimal:4',
            'is_pos_visible' => 'boolean',
            'blocked' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id')->withoutGlobalScopes();
    }

    public function inventoryPostingGroup(): BelongsTo
    {
        return $this->belongsTo(InventoryPostingGroup::class)->withoutGlobalScopes();
    }

    public function genProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenProdPostingGroup::class)->withoutGlobalScopes();
    }

    public function vatProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VatProdPostingGroup::class)->withoutGlobalScopes();
    }

    public function unitsOfMeasure(): HasMany
    {
        return $this->hasMany(ItemUnitOfMeasure::class)->withoutGlobalScopes();
    }

    public function itemLedgerEntries(): HasMany
    {
        return $this->hasMany(ItemLedgerEntry::class)->withoutGlobalScopes();
    }

    public function valueEntries(): HasMany
    {
        return $this->hasMany(ValueEntry::class)->withoutGlobalScopes();
    }

    public function recipe(): HasOne
    {
        return $this->hasOne(ItemRecipe::class)->withoutGlobalScopes();
    }
}
