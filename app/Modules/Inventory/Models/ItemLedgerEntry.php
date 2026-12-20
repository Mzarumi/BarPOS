<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\DimensionSet;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemLedgerEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'entry_no',
        'posting_date',
        'entry_type',
        'document_type',
        'document_no',
        'item_id',
        'location_id',
        'description',
        'unit_of_measure_code',
        'qty_per_unit_of_measure',
        'quantity',
        'invoiced_quantity',
        'remaining_quantity',
        'open',
        'positive',
        'dimension_set_id',
        'source_type',
        'source_no',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_no' => 'integer',
            'posting_date' => 'date',
            'qty_per_unit_of_measure' => 'decimal:4',
            'quantity' => 'decimal:4',
            'invoiced_quantity' => 'decimal:4',
            'remaining_quantity' => 'decimal:4',
            'open' => 'boolean',
            'positive' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function dimensionSet(): BelongsTo
    {
        return $this->belongsTo(DimensionSet::class)->withoutGlobalScopes();
    }

    public function valueEntries(): HasMany
    {
        return $this->hasMany(ValueEntry::class, 'item_ledger_entry_id')->withoutGlobalScopes();
    }
}
