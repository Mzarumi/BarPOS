<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Events\Dispatchable;

class BeforeItemPost
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public array $payload,
        public readonly ?User $user,
    ) {
    }
}
