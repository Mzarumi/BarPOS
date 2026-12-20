<?php

declare(strict_types=1);

namespace App\Modules\Payments\Drivers;

use App\Modules\Company\Models\Company;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Payments\Contracts\PaymentDriverInterface;
use DomainException;

/**
 * Pluggable Daraja STK Push driver stub.
 * Disabled until `mpesa_daraja` feature is toggled ON per company.
 */
class DarajaMpesaPaymentDriver implements PaymentDriverInterface
{
    public function __construct(private readonly FeatureService $featureService)
    {
    }

    public function code(): string
    {
        return 'mpesa_daraja';
    }

    public function method(): string
    {
        return 'mpesa';
    }

    public function label(): string
    {
        return 'M-Pesa STK Push (Daraja)';
    }

    public function isEnabled(Company $company): bool
    {
        return $this->featureService->isEnabled($company, 'mpesa_daraja');
    }

    public function validate(Company $company, array $payment): array
    {
        if (! $this->isEnabled($company)) {
            throw new DomainException('M-Pesa Daraja automation is not enabled for this company. Use Manual M-Pesa Reference instead.');
        }

        $phone = trim((string) ($payment['phone'] ?? ''));
        if ($phone === '') {
            throw new DomainException('Customer phone number (2547...) is required for STK Push.');
        }

        return (new ManualMpesaPaymentDriver)->validate($company, [
            ...$payment,
            'reference_no' => $payment['reference_no'] ?? ('STK-PENDING-'.now()->format('His')),
        ]) + ['phone' => $phone];
    }
}
