<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryPostingSetup extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'location_id',
        'inventory_posting_group_id',
        'inventory_account_id',
        'inventory_interim_account_id',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function inventoryPostingGroup(): BelongsTo
    {
        return $this->belongsTo(InventoryPostingGroup::class)->withoutGlobalScopes();
    }

    public function inventoryAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'inventory_account_id')->withoutGlobalScopes();
    }

    public function inventoryInterimAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'inventory_interim_account_id')->withoutGlobalScopes();
    }
}
