<?php

declare(strict_types=1);

namespace App\Livewire\Reporting;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Reporting\Services\AnalyticsService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Power BI Executive Studio')]
class PowerBiStudio extends Component
{
    public string $range = '30d';

    public ?int $categoryId = null;

    public ?string $paymentMethod = null;

    public string $quickQuestion = '';

    public function setRange(string $range): void
    {
        $this->range = in_array($range, ['7d', '30d', '90d', 'ytd'], true) ? $range : '30d';
    }

    public function toggleCategory(?int $categoryId): void
    {
        if (! $categoryId) {
            $this->categoryId = null;

            return;
        }
        $this->categoryId = ($this->categoryId === $categoryId) ? null : $categoryId;
    }

    public function togglePayment(?string $method): void
    {
        if (! $method) {
            $this->paymentMethod = null;

            return;
        }
        $this->paymentMethod = ($this->paymentMethod === $method) ? null : $method;
    }

    public function clearFilters(): void
    {
        $this->categoryId = null;
        $this->paymentMethod = null;
        $this->range = '30d';
    }

    public function askQuick(): mixed
    {
        $q = trim($this->quickQuestion);
        if ($q === '') {
            return null;
        }

        return $this->redirectRoute('reporting.qa', ['q' => $q]);
    }

    public function render(CompanyContext $companyContext, AnalyticsService $analytics): View
    {
        $company = $companyContext->current();
        $canViewMargins = auth()->user()->hasPermission('reporting.dashboard.profit_margins');

        $filters = [
            'range' => $this->range,
            'category_id' => $this->categoryId,
            'payment_method' => $this->paymentMethod,
        ];

        $data = $analytics->dashboard($company, $filters, $canViewMargins);

        $this->dispatch('analytics-updated', payload: [
            'currency' => $company->currency_code,
            'canViewMargins' => $canViewMargins,
            'trend' => $data['trend'],
            'byCategory' => $data['by_category'],
            'byPayment' => $data['by_payment'],
            'heatmap' => $data['hourly_heatmap'],
            'waterfall' => $data['pnl_waterfall'],
            'topProducts' => $data['top_products'],
        ]);

        return view('livewire.reporting.power-bi-studio', [
            'company' => $company,
            'canViewMargins' => $canViewMargins,
            'data' => $data,
            'categories' => ItemCategory::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('sort_order')->get(),
            'activeCategoryName' => $this->categoryId
                ? ItemCategory::withoutGlobalScopes()->find($this->categoryId)?->name
                : null,
            'exportUrl' => route('reporting.export.sales', array_filter($filters)),
        ]);
    }
}
