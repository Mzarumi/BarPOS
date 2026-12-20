<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseVoucher extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'voucher_no',
        'posting_date',
        'category',
        'payee',
        'description',
        'expense_gl_account_id',
        'bank_account_id',
        'amount',
        'reference_no',
        'status',
        'gl_register_id',
        'created_by_user_id',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'posting_date' => 'date',
            'amount' => 'decimal:4',
            'ext_attributes' => 'array',
        ];
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'expense_gl_account_id')->withoutGlobalScopes();
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id')->withoutGlobalScopes();
    }

    public function glRegister(): BelongsTo
    {
        return $this->belongsTo(GlRegister::class, 'gl_register_id')->withoutGlobalScopes();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
