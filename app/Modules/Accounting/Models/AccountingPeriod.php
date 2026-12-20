<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AccountingPeriod extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'name',
        'starting_date',
        'ending_date',
        'new_fiscal_year',
        'closed',
        'date_locked',
    ];

    protected function casts(): array
    {
        return [
            'starting_date' => 'date',
            'ending_date' => 'date',
            'new_fiscal_year' => 'boolean',
            'closed' => 'boolean',
            'date_locked' => 'boolean',
        ];
    }
}
