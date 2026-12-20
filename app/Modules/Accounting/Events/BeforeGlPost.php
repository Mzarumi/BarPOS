<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Events;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Events\Dispatchable;

class BeforeGlPost
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public array $lines,
        public array $meta,
        public readonly ?User $user,
    ) {
    }
}
