<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosPayment extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'pos_sale_id',
        'payment_method',
        'bank_account_id',
        'customer_id',
        'amount',
        'tendered_amount',
        'change_amount',
        'reference_no',
        'driver_code',
        'status',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'tendered_amount' => 'decimal:4',
            'change_amount' => 'decimal:4',
            'ext_attributes' => 'array',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id')->withoutGlobalScopes();
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
