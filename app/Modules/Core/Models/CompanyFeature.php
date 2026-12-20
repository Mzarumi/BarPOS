<?php

declare(strict_types=1);

namespace App\Modules\Core\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CompanyFeature extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'feature_key',
        'is_enabled',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'config' => 'array',
        ];
    }
}
