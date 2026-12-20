<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneralPostingSetup extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'gen_bus_posting_group_id',
        'gen_prod_posting_group_id',
        'sales_account_id',
        'sales_credit_memo_account_id',
        'sales_line_disc_account_id',
        'purch_account_id',
        'purch_credit_memo_account_id',
        'cogs_account_id',
        'inventory_adjmt_account_id',
        'direct_cost_applied_account_id',
    ];

    public function genBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenBusPostingGroup::class)->withoutGlobalScopes();
    }

    public function genProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenProdPostingGroup::class)->withoutGlobalScopes();
    }

    public function salesAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'sales_account_id')->withoutGlobalScopes();
    }

    public function salesCreditMemoAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'sales_credit_memo_account_id')->withoutGlobalScopes();
    }

    public function salesLineDiscAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'sales_line_disc_account_id')->withoutGlobalScopes();
    }

    public function purchAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'purch_account_id')->withoutGlobalScopes();
    }

    public function cogsAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'cogs_account_id')->withoutGlobalScopes();
    }

    public function inventoryAdjmtAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'inventory_adjmt_account_id')->withoutGlobalScopes();
    }

    public function directCostAppliedAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'direct_cost_applied_account_id')->withoutGlobalScopes();
    }
}
