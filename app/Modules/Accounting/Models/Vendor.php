<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vendor extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'no',
        'name',
        'phone',
        'email',
        'vendor_posting_group_id',
        'gen_bus_posting_group_id',
        'vat_bus_posting_group_id',
        'blocked',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'blocked' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }

    public function vendorPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VendorPostingGroup::class)->withoutGlobalScopes();
    }

    public function genBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(GenBusPostingGroup::class)->withoutGlobalScopes();
    }

    public function vatBusPostingGroup(): BelongsTo
    {
        return $this->belongsTo(VatBusPostingGroup::class)->withoutGlobalScopes();
    }
}
