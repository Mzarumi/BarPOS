<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankAccount extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'no',
        'name',
        'account_type',
        'bank_account_posting_group_id',
        'currency_code',
        'is_active',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }

    public function postingGroup(): BelongsTo
    {
        return $this->belongsTo(BankAccountPostingGroup::class, 'bank_account_posting_group_id')->withoutGlobalScopes();
    }
}
