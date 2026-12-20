<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Modules\Company\Models\Company;
use App\Modules\Payments\Contracts\PaymentDriverInterface;
use DomainException;

class PaymentDriverRegistry
{
    /** @var array<string, PaymentDriverInterface> */
    private array $drivers = [];

    public function register(PaymentDriverInterface $driver): self
    {
        $this->drivers[$driver->code()] = $driver;

        return $this;
    }

    /** @return array<string, PaymentDriverInterface> */
    public function all(): array
    {
        return $this->drivers;
    }

    /** @return array<string, PaymentDriverInterface> */
    public function enabledFor(Company $company): array
    {
        return array_filter(
            $this->drivers,
            fn (PaymentDriverInterface $d): bool => $d->isEnabled($company)
        );
    }

    public function resolve(string $codeOrMethod): PaymentDriverInterface
    {
        if (isset($this->drivers[$codeOrMethod])) {
            return $this->drivers[$codeOrMethod];
        }

        foreach ($this->drivers as $driver) {
            if ($driver->method() === $codeOrMethod) {
                return $driver;
            }
        }

        throw new DomainException("Payment driver [{$codeOrMethod}] is not registered.");
    }
}
