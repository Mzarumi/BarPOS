<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankAccountLedgerEntry extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'entry_no',
        'bank_account_id',
        'gl_register_id',
        'posting_date',
        'document_type',
        'document_no',
        'external_document_no',
        'description',
        'amount',
        'debit_amount',
        'credit_amount',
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
            'debit_amount' => 'decimal:4',
            'credit_amount' => 'decimal:4',
            'open' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScopes();
    }
}
