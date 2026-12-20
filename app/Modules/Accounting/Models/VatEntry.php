<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VatEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'entry_no',
        'gl_register_id',
        'posting_date',
        'document_type',
        'document_no',
        'type',
        'vat_bus_posting_group_id',
        'vat_prod_posting_group_id',
        'base_amount',
        'vat_amount',
        'vat_percent',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_no' => 'integer',
            'posting_date' => 'date',
            'base_amount' => 'decimal:4',
            'vat_amount' => 'decimal:4',
            'vat_percent' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    public function vatBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VatBusPostingGroup::class)->withoutGlobalScopes();
    }

    public function vatProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VatProdPostingGroup::class)->withoutGlobalScopes();
    }
}
