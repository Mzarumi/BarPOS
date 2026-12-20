<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPostingGroup extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'code',
        'description',
        'receivables_account_id',
        'service_charge_account_id',
    ];

    public function receivablesAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'receivables_account_id')->withoutGlobalScopes();
    }

    public function serviceChargeAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'service_charge_account_id')->withoutGlobalScopes();
    }
}
