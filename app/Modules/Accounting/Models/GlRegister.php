<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Company\Traits\BelongsToCompany;
use App\Modules\Core\Traits\ImmutableLedgerTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlRegister extends Model
{
    use BelongsToCompany;
    use ImmutableLedgerTrait;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'no',
        'from_entry_no',
        'to_entry_no',
        'source_code',
        'journal_batch_name',
        'posted_by_user_id',
        'posting_date',
    ];

    protected function casts(): array
    {
        return [
            'no' => 'integer',
            'from_entry_no' => 'integer',
            'to_entry_no' => 'integer',
            'posting_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function glEntries(): HasMany
    {
        return $this->hasMany(GlEntry::class)->withoutGlobalScopes()->orderBy('entry_no');
    }
}
