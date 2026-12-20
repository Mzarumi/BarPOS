<?php

declare(strict_types=1);

namespace App\Modules\Company\Services;

use App\Modules\Company\Models\Company;

class CompanyContext
{
    private ?Company $current = null;

    public function set(?Company $company): void
    {
        $this->current = $company;
    }

    public function current(): ?Company
    {
        return $this->current;
    }

    public function id(): ?int
    {
        return $this->current?->id;
    }

    public function clear(): void
    {
        $this->current = null;
    }

    /**
     * Temporarily execute a callback scoped to the given company.
     *
     * @template T
     * @param  callable(Company): T  $callback
     * @return T
     */
    public function forCompany(Company $company, callable $callback): mixed
    {
        $previous = $this->current;
        $this->current = $company;

        try {
            return $callback($company);
        } finally {
            $this->current = $previous;
        }
    }
}
