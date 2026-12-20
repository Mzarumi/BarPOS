<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class InventoryPostingGroup extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'code', 'description'];
}
