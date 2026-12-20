<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'po_no',
        'vendor_id',
        'location_id',
        'order_date',
        'expected_date',
        'vendor_invoice_no',
        'status',
        'subtotal_amount',
        'vat_amount',
        'total_amount',
        'gl_register_id',
        'created_by_user_id',
        'received_at',
        'notes',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'received_at' => 'datetime',
            'subtotal_amount' => 'decimal:4',
            'vat_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'ext_attributes' => 'array',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withoutGlobalScopes();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function glRegister(): BelongsTo
    {
        return $this->belongsTo(GlRegister::class, 'gl_register_id')->withoutGlobalScopes();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->withoutGlobalScopes()->orderBy('line_no');
    }
}
