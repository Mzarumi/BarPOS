<?php

declare(strict_types=1);

namespace App\Modules\Core\Services;

use App\Modules\Company\Models\Company;
use App\Modules\Core\Models\NoSeries;
use App\Modules\Core\Models\NoSeriesLine;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NoSeriesService
{
    public function nextNumber(Company $company, string $code, ?CarbonInterface $date = null): string
    {
        return DB::transaction(function () use ($company, $code, $date): string {
            $series = NoSeries::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('code', $code)
                ->first();

            if (! $series) {
                throw new RuntimeException("Number Series [{$code}] does not exist in company [{$company->code}].");
            }

            /** @var NoSeriesLine|null $line */
            $line = NoSeriesLine::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('no_series_id', $series->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $line) {
                throw new RuntimeException("Number Series [{$code}] has no configured lines in company [{$company->code}].");
            }

            $prefix = (string) ($line->prefix ?? '');
            $padLength = max(1, (int) ($line->pad_length ?: 5));
            $increment = max(1, (int) ($line->increment_by ?: 1));

            if ($line->last_no_used === null || $line->last_no_used === '') {
                $nextNumeric = $this->extractNumeric($line->starting_no, $prefix) ?: 1;
            } else {
                $nextNumeric = $this->extractNumeric($line->last_no_used, $prefix) + $increment;
            }

            $formatted = $prefix.str_pad((string) $nextNumeric, $padLength, '0', STR_PAD_LEFT);

            if ($line->ending_no) {
                $endingNumeric = $this->extractNumeric($line->ending_no, $prefix);
                if ($endingNumeric > 0 && $nextNumeric > $endingNumeric) {
                    throw new RuntimeException("Number Series [{$code}] has reached its ending number [{$line->ending_no}].");
                }
            }

            $line->forceFill([
                'last_no_used' => $formatted,
                'last_date_used' => $date ? $date->toDateString() : now()->toDateString(),
            ])->save();

            return $formatted;
        });
    }

    private function extractNumeric(?string $value, string $prefix): int
    {
        if (! $value) {
            return 0;
        }

        $stripped = $prefix !== '' && str_starts_with($value, $prefix)
            ? substr($value, strlen($prefix))
            : $value;

        return (int) preg_replace('/\D+/', '', $stripped);
    }
}
