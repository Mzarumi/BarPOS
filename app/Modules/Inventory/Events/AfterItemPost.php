<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

use App\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ValueEntry;
use Illuminate\Foundation\Events\Dispatchable;

class AfterItemPost
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public readonly ItemLedgerEntry $itemLedgerEntry,
        public readonly ValueEntry $valueEntry,
        public readonly ?User $user,
    ) {
    }
}
