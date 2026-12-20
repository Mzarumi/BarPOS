<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Services\PosCheckoutService;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Sales & Receipts History')]
class SalesHistory extends Component
{
    public string $search = '';

    public ?int $refundSaleId = null;

    public string $refundReason = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function confirmRefund(CompanyContext $companyContext, PosCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $sale = PosSale::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->refundSaleId);
            $checkout->refundSale($company, $sale, auth()->user(), $this->refundReason);
            $this->refundSaleId = null;
            $this->refundReason = '';
            $this->feedback = "Refunded [{$sale->receipt_no}]. Reversed all G/L Registers & restored FIFO stock.";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        $sales = PosSale::withoutGlobalScopes()
            ->with(['cashier', 'table', 'payments'])
            ->where('company_id', $company->id)
            ->when($this->search !== '', fn ($q) => $q->where('receipt_no', 'like', "%{$this->search}%"))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return view('livewire.pos.sales-history', [
            'company' => $company,
            'sales' => $sales,
        ]);
    }
}
