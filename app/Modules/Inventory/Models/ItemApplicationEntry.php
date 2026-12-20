<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;

class ItemApplicationEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'inbound_item_ledger_entry_id',
        'outbound_item_ledger_entry_id',
        'quantity',
        'posting_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'posting_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
