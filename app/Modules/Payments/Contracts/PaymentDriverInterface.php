<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Modules\Company\Models\Company;

interface PaymentDriverInterface
{
    public function code(): string;

    public function method(): string;

    public function label(): string;

    public function isEnabled(Company $company): bool;

    /**
     * Validate and normalize a payment entry before ledger posting.
     *
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    public function validate(Company $company, array $payment): array;
}
