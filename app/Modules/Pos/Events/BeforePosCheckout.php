<?php

declare(strict_types=1);

namespace App\Modules\Pos\Events;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Events\Dispatchable;

class BeforePosCheckout
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public array $cartLines,
        public array $payments,
        public readonly ?User $cashier,
    ) {
    }
}
