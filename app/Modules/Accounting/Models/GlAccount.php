<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GlAccount extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'no',
        'name',
        'income_balance',
        'account_category',
        'account_subcategory',
        'account_type',
        'totaling',
        'indentation',
        'direct_posting',
        'blocked',
        'gen_posting_type',
        'gen_bus_posting_group_id',
        'gen_prod_posting_group_id',
        'vat_prod_posting_group_id',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'indentation' => 'integer',
            'direct_posting' => 'boolean',
            'blocked' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }

    public function genBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenBusPostingGroup::class)->withoutGlobalScopes();
    }

    public function genProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenProdPostingGroup::class)->withoutGlobalScopes();
    }

    public function vatProdPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VatProdPostingGroup::class)->withoutGlobalScopes();
    }
}
