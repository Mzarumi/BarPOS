<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use App\Modules\Inventory\Models\ValueEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GlItemLedgerRelation extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'gl_entry_id',
        'value_entry_id',
        'gl_register_id',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function glEntry(): BelongsTo
    {
        return $this->belongsTo(GlEntry::class, 'gl_entry_id')->withoutGlobalScopes();
    }

    public function valueEntry(): BelongsTo
    {
        return $this->belongsTo(ValueEntry::class, 'value_entry_id')->withoutGlobalScopes();
    }
}
