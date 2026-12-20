<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Pos\Services\PosCheckoutService;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tables & Open Tabs')]
class TableManager extends Component
{
    public string $newCode = '';

    public string $newName = '';

    public string $newArea = 'Main Floor';

    public int $newCapacity = 4;

    public ?int $transferSaleId = null;

    public ?int $transferTargetTableId = null;

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function createTable(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('pos.tables.manage'), 403);
        $company = $companyContext->current();
        $this->validate([
            'newCode' => ['required', 'string', 'max:24'],
            'newName' => ['required', 'string', 'max:80'],
        ]);

        PosTable::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => strtoupper($this->newCode),
            'name' => $this->newName,
            'area' => $this->newArea ?: 'Main Floor',
            'capacity' => max(1, $this->newCapacity),
            'status' => 'available',
            'is_active' => true,
        ]);

        $this->reset(['newCode', 'newName']);
        $this->feedback = 'Table added.';
    }

    public function transferOrder(CompanyContext $companyContext, PosCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        try {
            $company = $companyContext->current();
            $sale = PosSale::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->transferSaleId);
            $target = PosTable::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->transferTargetTableId);
            $checkout->transferTableOrder($company, $sale, $target, auth()->user());
            $this->transferSaleId = null;
            $this->transferTargetTableId = null;
            $this->feedback = "Transferred order [{$sale->receipt_no}] to table [{$target->code}].";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        $tables = PosTable::withoutGlobalScopes()
            ->with(['openSale.waiter'])
            ->where('company_id', $company->id)
            ->orderBy('area')
            ->orderBy('code')
            ->get();

        return view('livewire.pos.table-manager', [
            'company' => $company,
            'tables' => $tables,
            'availableTables' => $tables->where('status', 'available'),
        ]);
    }
}
