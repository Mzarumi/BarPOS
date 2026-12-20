<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenJournalLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'gen_journal_batch_id',
        'line_no',
        'posting_date',
        'document_type',
        'document_no',
        'account_type',
        'account_no',
        'description',
        'debit_amount',
        'credit_amount',
        'bal_account_type',
        'bal_account_no',
        'dimension_set_id',
    ];

    protected function casts(): array
    {
        return [
            'posting_date' => 'date',
            'line_no' => 'integer',
            'debit_amount' => 'decimal:4',
            'credit_amount' => 'decimal:4',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(GenJournalBatch::class, 'gen_journal_batch_id')->withoutGlobalScopes();
    }
}
