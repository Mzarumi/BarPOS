<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Models\User;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosSale extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'receipt_no',
        'pos_shift_id',
        'location_id',
        'pos_table_id',
        'customer_id',
        'cashier_user_id',
        'waiter_user_id',
        'status',
        'subtotal_amount',
        'discount_percent',
        'discount_amount',
        'vat_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'gl_register_id',
        'voided_by_user_id',
        'void_reason',
        'completed_at',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_amount' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'vat_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'change_amount' => 'decimal:4',
            'completed_at' => 'datetime',
            'ext_attributes' => 'array',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'pos_shift_id')->withoutGlobalScopes();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(PosTable::class, 'pos_table_id')->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_user_id');
    }

    public function glRegister(): BelongsTo
    {
        return $this->belongsTo(GlRegister::class, 'gl_register_id')->withoutGlobalScopes();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PosSaleLine::class)->withoutGlobalScopes()->orderBy('line_no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PosPayment::class)->withoutGlobalScopes();
    }
}
