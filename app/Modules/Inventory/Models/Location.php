<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'address',
        'is_default',
        'is_pos_location',
        'ext_attributes',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_pos_location' => 'boolean',
            'ext_attributes' => 'array',
        ];
    }
}
