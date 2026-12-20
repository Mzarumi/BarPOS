<?php

declare(strict_types=1);

namespace App\Modules\Payments\Drivers;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Support\Money;
use App\Modules\Payments\Contracts\PaymentDriverInterface;
use DomainException;

class CashPaymentDriver implements PaymentDriverInterface
{
    public function code(): string
    {
        return 'cash';
    }

    public function method(): string
    {
        return 'cash';
    }

    public function label(): string
    {
        return 'Cash';
    }

    public function isEnabled(Company $company): bool
    {
        return true;
    }

    public function validate(Company $company, array $payment): array
    {
        $amount = Money::normalize($payment['amount'] ?? 0);
        if (Money::lt($amount, '0') || Money::isZero($amount)) {
            throw new DomainException('Cash payment amount must be greater than zero.');
        }

        $tendered = Money::normalize($payment['tendered_amount'] ?? $amount);
        if (Money::lt($tendered, $amount)) {
            throw new DomainException('Cash tendered cannot be less than the applied amount.');
        }

        $bankId = $payment['bank_account_id'] ?? null;
        if (! $bankId) {
            $bankId = BankAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('account_type', 'cash_till')
                ->where('is_active', true)
                ->value('id');
        }

        if (! $bankId) {
            throw new DomainException('No active Cash Till bank account is configured.');
        }

        return [
            'payment_method' => 'cash',
            'driver_code' => $this->code(),
            'bank_account_id' => (int) $bankId,
            'customer_id' => null,
            'amount' => $amount,
            'tendered_amount' => $tendered,
            'change_amount' => Money::sub($tendered, $amount),
            'reference_no' => $payment['reference_no'] ?? null,
        ];
    }
}
