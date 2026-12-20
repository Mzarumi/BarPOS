<?php

declare(strict_types=1);

namespace App\Modules\Core\Services;

use App\Modules\Company\Models\Company;
use App\Modules\Core\Models\CompanyFeature;
use Illuminate\Support\Facades\Cache;

class FeatureService
{
    public const TIER_SIMPLE_POS = 'simple_pos';

    public const TIER_FULL_ERP = 'full_erp';

    public function __construct(private readonly ModuleRegistry $registry)
    {
    }

    /**
     * @return array<string, array{key: string, name: string, module: string, description: string, default_simple: bool, default_full: bool}>
     */
    public function definitions(): array
    {
        return $this->registry->features();
    }

    public function isEnabled(Company $company, string $featureKey): bool
    {
        $map = $this->enabledMap($company);

        if (array_key_exists($featureKey, $map)) {
            return $map[$featureKey];
        }

        $def = $this->definitions()[$featureKey] ?? null;
        if (! $def) {
            return false;
        }

        return $company->experience_tier === self::TIER_SIMPLE_POS
            ? (bool) $def['default_simple']
            : (bool) $def['default_full'];
    }

    /**
     * @return array<string, bool>
     */
    public function enabledMap(Company $company): array
    {
        $cacheKey = "company_features:{$company->id}";

        return Cache::remember($cacheKey, 300, function () use ($company): array {
            $rows = CompanyFeature::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->pluck('is_enabled', 'feature_key')
                ->all();

            $result = [];
            foreach ($this->definitions() as $key => $def) {
                if (array_key_exists($key, $rows)) {
                    $result[$key] = (bool) $rows[$key];
                } else {
                    $result[$key] = $company->experience_tier === self::TIER_SIMPLE_POS
                        ? (bool) $def['default_simple']
                        : (bool) $def['default_full'];
                }
            }

            return $result;
        });
    }

    public function setEnabled(Company $company, string $featureKey, bool $enabled, ?array $config = null): CompanyFeature
    {
        $record = CompanyFeature::withoutGlobalScopes()->updateOrCreate(
            [
                'company_id' => $company->id,
                'feature_key' => $featureKey,
            ],
            [
                'is_enabled' => $enabled,
                'config' => $config,
            ]
        );

        $this->forgetCache($company);

        return $record;
    }

    public function applyExperienceTier(Company $company, string $tier): void
    {
        $tier = in_array($tier, [self::TIER_SIMPLE_POS, self::TIER_FULL_ERP], true)
            ? $tier
            : self::TIER_FULL_ERP;

        $company->update(['experience_tier' => $tier]);

        foreach ($this->definitions() as $key => $def) {
            $enabled = $tier === self::TIER_SIMPLE_POS
                ? (bool) $def['default_simple']
                : (bool) $def['default_full'];

            CompanyFeature::withoutGlobalScopes()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'feature_key' => $key,
                ],
                ['is_enabled' => $enabled]
            );
        }

        $this->forgetCache($company);
    }

    public function forgetCache(Company $company): void
    {
        Cache::forget("company_features:{$company->id}");
    }
}
