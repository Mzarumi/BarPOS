<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VatPostingSetup extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'vat_bus_posting_group_id',
        'vat_prod_posting_group_id',
        'vat_calculation_type',
        'vat_percent',
        'sales_vat_account_id',
        'purchase_vat_account_id',
    ];

    protected function casts(): array
    {
        return [
            'vat_percent' => 'decimal:4',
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

    public function salesVatAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'sales_vat_account_id')->withoutGlobalScopes();
    }

    public function purchaseVatAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'purchase_vat_account_id')->withoutGlobalScopes();
    }
}
