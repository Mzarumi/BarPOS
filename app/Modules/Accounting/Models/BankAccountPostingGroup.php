<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankAccountPostingGroup extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'code',
        'description',
        'gl_bank_account_id',
    ];

    public function glBankAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_bank_account_id')->withoutGlobalScopes();
    }
}
