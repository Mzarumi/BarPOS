<?php

declare(strict_types=1);

namespace App\Modules\Pos\Events;

use App\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Pos\Models\PosSale;
use Illuminate\Foundation\Events\Dispatchable;

class AfterPosCheckout
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public readonly PosSale $sale,
        public readonly ?User $cashier,
    ) {
    }
}
