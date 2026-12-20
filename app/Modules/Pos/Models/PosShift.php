<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Models\User;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosShift extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'shift_no',
        'user_id',
        'location_id',
        'cash_bank_account_id',
        'status',
        'opened_at',
        'closed_at',
        'opening_float',
        'expected_cash',
        'counted_cash',
        'cash_variance',
        'expected_mpesa',
        'expected_card',
        'expected_credit',
        'variance_gl_register_id',
        'approved_by_user_id',
        'notes',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_float' => 'decimal:4',
            'expected_cash' => 'decimal:4',
            'counted_cash' => 'decimal:4',
            'cash_variance' => 'decimal:4',
            'expected_mpesa' => 'decimal:4',
            'expected_card' => 'decimal:4',
            'expected_credit' => 'decimal:4',
            'ext_attributes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScopes();
    }

    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'cash_bank_account_id')->withoutGlobalScopes();
    }

    public function varianceRegister(): BelongsTo
    {
        return $this->belongsTo(GlRegister::class, 'variance_gl_register_id')->withoutGlobalScopes();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(PosSale::class)->withoutGlobalScopes();
    }
}
