<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Services\CompanyContext;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Financial Statements')]
class FinancialStatements extends Component
{
    public string $tab = 'trial_balance';

    public string $fromDate = '';

    public string $toDate = '';

    public function mount(): void
    {
        $this->fromDate = Carbon::today()->startOfYear()->toDateString();
        $this->toDate = Carbon::today()->toDateString();
    }

    public function render(CompanyContext $companyContext, FinancialReportService $reports): View
    {
        $company = $companyContext->current();
        $from = Carbon::parse($this->fromDate ?: Carbon::today()->startOfYear());
        $to = Carbon::parse($this->toDate ?: Carbon::today());

        return view('livewire.accounting.financial-statements', [
            'company' => $company,
            'trialBalance' => $reports->trialBalance($company, $to),
            'pnl' => $reports->incomeStatement($company, $from, $to),
            'balanceSheet' => $reports->balanceSheet($company, $to),
        ]);
    }
}
