<?php

declare(strict_types=1);

namespace App\Livewire\Core;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Services\FeatureService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Features & Experience Tier')]
class FeatureManager extends Component
{
    public ?string $feedback = null;

    public function applyTier(string $tier, CompanyContext $companyContext, FeatureService $featureService): void
    {
        abort_unless(auth()->user()->hasPermission('core.features.manage'), 403);

        $company = $companyContext->current();
        $featureService->applyExperienceTier($company, $tier);

        $label = $tier === FeatureService::TIER_SIMPLE_POS ? 'Simple Bar POS' : 'Full ERP';
        $this->feedback = "Applied [{$label}] experience tier to {$company->name}.";
    }

    public function toggleFeature(string $featureKey, CompanyContext $companyContext, FeatureService $featureService): void
    {
        abort_unless(auth()->user()->hasPermission('core.features.manage'), 403);

        $company = $companyContext->current();
        $current = $featureService->isEnabled($company, $featureKey);
        $featureService->setEnabled($company, $featureKey, ! $current);

        $this->feedback = "Feature [{$featureKey}] is now ".(! $current ? 'ENABLED' : 'HIDDEN')." for {$company->name}.";
    }

    public function render(CompanyContext $companyContext, FeatureService $featureService): View
    {
        $company = $companyContext->current();

        return view('livewire.core.feature-manager', [
            'company' => $company,
            'definitions' => $featureService->definitions(),
            'enabledMap' => $featureService->enabledMap($company),
        ]);
    }
}
