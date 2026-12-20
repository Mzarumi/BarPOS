<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Events;

use App\Models\User;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Events\Dispatchable;

class AfterGlPost
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public readonly GlRegister $register,
        public readonly ?User $user,
    ) {
    }
}
