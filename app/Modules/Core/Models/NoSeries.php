<?php

declare(strict_types=1);

namespace App\Modules\Core\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NoSeries extends Model
{
    use BelongsToCompany;

    protected $table = 'no_series';

    protected $fillable = [
        'company_id',
        'code',
        'description',
        'default_nos',
        'manual_nos',
    ];

    protected function casts(): array
    {
        return [
            'default_nos' => 'boolean',
            'manual_nos' => 'boolean',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(NoSeriesLine::class)->withoutGlobalScopes();
    }
}
