<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\DimensionSet;
use App\Modules\Accounting\Models\DimensionSetEntry;
use App\Modules\Accounting\Models\DimensionValue;
use App\Modules\Company\Models\Company;

class DimensionSetService
{
    /**
     * Resolve or create a deterministic DimensionSet matching the given dimension_value IDs.
     *
     * @param  array<int, int|null>  $dimensionValueIds
     */
    public function resolveOrCreate(Company $company, array $dimensionValueIds): ?DimensionSet
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $dimensionValueIds))));
        if (empty($ids)) {
            return null;
        }

        $values = DimensionValue::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('id', $ids)
            ->where('blocked', false)
            ->orderBy('dimension_id')
            ->get();

        if ($values->isEmpty()) {
            return null;
        }

        $pairs = [];
        foreach ($values as $value) {
            $pairs[$value->dimension_id] = $value->id;
        }
        ksort($pairs);

        $signature = hash('sha256', collect($pairs)->map(fn ($v, $k) => "{$k}:{$v}")->implode('|'));

        $set = DimensionSet::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('signature_hash', $signature)
            ->first();

        if ($set) {
            return $set;
        }

        $set = DimensionSet::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'signature_hash' => $signature,
        ]);

        foreach ($pairs as $dimensionId => $valueId) {
            DimensionSetEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'dimension_set_id' => $set->id,
                'dimension_id' => $dimensionId,
                'dimension_value_id' => $valueId,
            ]);
        }

        return $set;
    }
}
