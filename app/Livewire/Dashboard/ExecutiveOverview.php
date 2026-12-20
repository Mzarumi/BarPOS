<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ValueEntry;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Executive Overview')]
class ExecutiveOverview extends Component
{
    public function render(
        CompanyContext $companyContext,
        FinancialReportService $reports,
        FeatureService $featureService,
    ): View {
        $company = $companyContext->current();
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfYear();

        $trialBalance = $reports->trialBalance($company, $today);
        $pnl = $reports->incomeStatement($company, $monthStart, $today);
        $balanceSheet = $reports->balanceSheet($company, $today);

        $cashAndMpesa = '0.0000';
        foreach ($balanceSheet['assets'] as $asset) {
            if (in_array($asset['no'], ['1110', '1120', '1130', '1140'], true)) {
                $cashAndMpesa = Money::add($cashAndMpesa, $asset['amount']);
            }
        }

        $inventoryVal = Money::normalize(
            ValueEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->sum('cost_amount_actual')
        );

        $itemCount = Item::withoutGlobalScopes()->where('company_id', $company->id)->count();
        $glCount = GlEntry::withoutGlobalScopes()->where('company_id', $company->id)->count();
        $features = $featureService->enabledMap($company);
        $enabledFeaturesCount = count(array_filter($features));

        $recentEntries = GlEntry::withoutGlobalScopes()
            ->with('account')
            ->where('company_id', $company->id)
            ->orderByDesc('entry_no')
            ->limit(8)
            ->get();

        return view('livewire.dashboard.executive-overview', [
            'company' => $company,
            'trialBalance' => $trialBalance,
            'pnl' => $pnl,
            'balanceSheet' => $balanceSheet,
            'cashAndMpesa' => $cashAndMpesa,
            'inventoryVal' => $inventoryVal,
            'itemCount' => $itemCount,
            'glCount' => $glCount,
            'enabledFeaturesCount' => $enabledFeaturesCount,
            'totalFeaturesCount' => count($features),
            'recentEntries' => $recentEntries,
        ]);
    }
}
