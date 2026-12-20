<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Models\NoSeries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GenJournalBatch extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'description', 'no_series_id'];

    public function noSeries(): BelongsTo
    {
        return $this->belongsTo(NoSeries::class)->withoutGlobalScopes();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GenJournalLine::class)->withoutGlobalScopes()->orderBy('line_no');
    }
}
