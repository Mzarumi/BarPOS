<?php

declare(strict_types=1);

namespace App\Modules\Payments\Drivers;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Support\Money;
use App\Modules\Payments\Contracts\PaymentDriverInterface;
use DomainException;

class CardPaymentDriver implements PaymentDriverInterface
{
    public function code(): string
    {
        return 'card';
    }

    public function method(): string
    {
        return 'card';
    }

    public function label(): string
    {
        return 'Card / PDQ';
    }

    public function isEnabled(Company $company): bool
    {
        return true;
    }

    public function validate(Company $company, array $payment): array
    {
        $amount = Money::normalize($payment['amount'] ?? 0);
        if (Money::lt($amount, '0') || Money::isZero($amount)) {
            throw new DomainException('Card payment amount must be greater than zero.');
        }

        $bankId = $payment['bank_account_id'] ?? null;
        if (! $bankId) {
            $bankId = BankAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('account_type', ['card_clearing', 'bank'])
                ->where('is_active', true)
                ->value('id');
        }

        if (! $bankId) {
            throw new DomainException('No active Card/PDQ or Bank account is configured.');
        }

        return [
            'payment_method' => 'card',
            'driver_code' => $this->code(),
            'bank_account_id' => (int) $bankId,
            'customer_id' => null,
            'amount' => $amount,
            'tendered_amount' => $amount,
            'change_amount' => '0.0000',
            'reference_no' => trim((string) ($payment['reference_no'] ?? '')) ?: null,
        ];
    }
}
