<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\DimensionSet;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\GlItemLedgerRelation;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ValueEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'entry_no',
        'item_ledger_entry_id',
        'posting_date',
        'item_ledger_entry_type',
        'entry_type',
        'document_type',
        'document_no',
        'item_id',
        'location_id',
        'valued_quantity',
        'invoiced_quantity',
        'cost_per_unit',
        'cost_amount_actual',
        'cost_amount_expected',
        'sales_amount_actual',
        'discount_amount',
        'cost_posted_to_gl',
        'gen_bus_posting_group_id',
        'gen_prod_posting_group_id',
        'dimension_set_id',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_no' => 'integer',
            'posting_date' => 'date',
            'valued_quantity' => 'decimal:4',
            'invoiced_quantity' => 'decimal:4',
            'cost_per_unit' => 'decimal:4',
            'cost_amount_actual' => 'decimal:4',
            'cost_amount_expected' => 'decimal:4',
            'sales_amount_actual' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'cost_posted_to_gl' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function itemLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(ItemLedgerEntry::class, 'item_ledger_entry_id')->withoutGlobalScopes();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function genBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenBusPostingGroup::class)->withoutGlobalScopes();
    }

    public function genProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenProdPostingGroup::class)->withoutGlobalScopes();
    }

    public function dimensionSet(): BelongsTo
    {
        return $this->belongsTo(DimensionSet::class)->withoutGlobalScopes();
    }

    public function glRelations(): HasMany
    {
        return $this->hasMany(GlItemLedgerRelation::class, 'value_entry_id')->withoutGlobalScopes();
    }
}
