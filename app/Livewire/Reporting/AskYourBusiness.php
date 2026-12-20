<?php

declare(strict_types=1);

namespace App\Livewire\Reporting;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Reporting\Services\BusinessQaService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Ask Your Business (Q&A)')]
class AskYourBusiness extends Component
{
    #[Url]
    public string $q = '';

    /** @var array<string, mixed>|null */
    public ?array $answer = null;

    /** @var array<int, string> */
    public array $history = [];

    public function mount(CompanyContext $companyContext, BusinessQaService $qa): void
    {
        if (trim($this->q) !== '') {
            $this->runQuery($companyContext, $qa);
        }
    }

    public function ask(CompanyContext $companyContext, BusinessQaService $qa): void
    {
        $this->runQuery($companyContext, $qa);
    }

    public function askSuggested(string $prompt, CompanyContext $companyContext, BusinessQaService $qa): void
    {
        $this->q = $prompt;
        $this->runQuery($companyContext, $qa);
    }

    private function runQuery(CompanyContext $companyContext, BusinessQaService $qa): void
    {
        $trimmed = trim($this->q);
        if ($trimmed === '') {
            return;
        }

        $company = $companyContext->current();
        $canViewMargins = auth()->user()->hasPermission('reporting.dashboard.profit_margins');
        $this->answer = $qa->ask($company, $trimmed, $canViewMargins);

        $this->history = array_values(array_unique(array_merge([$trimmed], $this->history)));
        $this->history = array_slice($this->history, 0, 6);

        $this->dispatch('qa-answered', payload: [
            'currency' => $company->currency_code,
            'chartType' => $this->answer['chart_type'],
            'chartData' => $this->answer['chart_data'],
        ]);
    }

    public function render(CompanyContext $companyContext, BusinessQaService $qa): View
    {
        return view('livewire.reporting.ask-your-business', [
            'company' => $companyContext->current(),
            'suggestions' => $qa->suggestedQuestions(),
        ]);
    }
}
