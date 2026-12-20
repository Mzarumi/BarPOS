<?php

declare(strict_types=1);

namespace App\Modules\Payments\Drivers;

use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\CustomerLedgerEntry;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Core\Support\Money;
use App\Modules\Payments\Contracts\PaymentDriverInterface;
use DomainException;

class CreditTabPaymentDriver implements PaymentDriverInterface
{
    public function __construct(private readonly FeatureService $featureService)
    {
    }

    public function code(): string
    {
        return 'credit_tab';
    }

    public function method(): string
    {
        return 'credit_tab';
    }

    public function label(): string
    {
        return 'Customer Credit Tab (A/R)';
    }

    public function isEnabled(Company $company): bool
    {
        return $this->featureService->isEnabled($company, 'credit_tabs_ar');
    }

    public function validate(Company $company, array $payment): array
    {
        if (! $this->isEnabled($company)) {
            throw new DomainException('Customer Credit Tabs (A/R) feature is disabled for this company.');
        }

        $amount = Money::normalize($payment['amount'] ?? 0);
        if (Money::lt($amount, '0') || Money::isZero($amount)) {
            throw new DomainException('Credit tab amount must be greater than zero.');
        }

        $customerId = (int) ($payment['customer_id'] ?? 0);
        $customer = Customer::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->find($customerId);

        if (! $customer || $customer->is_walkin) {
            throw new DomainException('Please select a registered customer account for a Credit Tab.');
        }

        if ($customer->blocked) {
            throw new DomainException("Customer [{$customer->name}] is blocked.");
        }

        $creditLimit = Money::normalize($customer->credit_limit);
        if (Money::gt($creditLimit, '0')) {
            $currentBalance = Money::normalize(
                CustomerLedgerEntry::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('customer_id', $customer->id)
                    ->sum('amount')
            );
            $projected = Money::add($currentBalance, $amount);
            if (Money::gt($projected, $creditLimit)) {
                throw new DomainException(
                    "Credit limit exceeded for [{$customer->name}]. Limit: {$company->currency_code} ".Money::round2($creditLimit).', Projected: '.Money::round2($projected).'.'
                );
            }
        }

        return [
            'payment_method' => 'credit_tab',
            'driver_code' => $this->code(),
            'bank_account_id' => null,
            'customer_id' => $customer->id,
            'amount' => $amount,
            'tendered_amount' => $amount,
            'change_amount' => '0.0000',
            'reference_no' => trim((string) ($payment['reference_no'] ?? '')) ?: null,
        ];
    }
}
