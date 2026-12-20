<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlEntry extends Model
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
        'gl_account_id',
        'description',
        'debit_amount',
        'credit_amount',
        'amount',
        'source_type',
        'source_no',
        'source_code',
        'dimension_set_id',
        'reversed',
        'reversed_by_entry_no',
        'reversed_entry_no',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_no' => 'integer',
            'posting_date' => 'date',
            'debit_amount' => 'decimal:4',
            'credit_amount' => 'decimal:4',
            'amount' => 'decimal:4',
            'reversed' => 'boolean',
            'reversed_by_entry_no' => 'integer',
            'reversed_entry_no' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id')->withoutGlobalScopes();
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(GlRegister::class, 'gl_register_id')->withoutGlobalScopes();
    }

    public function dimensionSet(): BelongsTo
    {
        return $this->belongsTo(DimensionSet::class)->withoutGlobalScopes();
    }

    public function itemLedgerRelations(): HasMany
    {
        return $this->hasMany(GlItemLedgerRelation::class, 'gl_entry_id')->withoutGlobalScopes();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
