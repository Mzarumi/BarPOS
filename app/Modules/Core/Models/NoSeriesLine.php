<?php

declare(strict_types=1);

namespace App\Modules\Core\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NoSeriesLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'no_series_id',
        'starting_no',
        'ending_no',
        'last_no_used',
        'last_date_used',
        'increment_by',
        'prefix',
        'pad_length',
    ];

    protected function casts(): array
    {
        return [
            'last_date_used' => 'date',
            'increment_by' => 'integer',
            'pad_length' => 'integer',
        ];
    }

    public function noSeries(): BelongsTo
    {
        return $this->belongsTo(NoSeries::class)->withoutGlobalScopes();
    }
}
