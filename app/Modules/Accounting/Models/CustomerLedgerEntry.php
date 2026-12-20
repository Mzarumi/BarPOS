<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLedgerEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'entry_no',
        'customer_id',
        'gl_register_id',
        'posting_date',
        'document_type',
        'document_no',
        'description',
        'amount',
        'remaining_amount',
        'open',
        'dimension_set_id',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_no' => 'integer',
            'posting_date' => 'date',
            'amount' => 'decimal:4',
            'remaining_amount' => 'decimal:4',
            'open' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
