<?php

declare(strict_types=1);

namespace App\Livewire\Purchasing;

use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\VatBusPostingGroup;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Models\VendorLedgerEntry;
use App\Modules\Accounting\Models\VendorPostingGroup;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchasingService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Purchasing & Suppliers')]
class PurchasingManager extends Component
{
    public string $tab = 'orders';

    public ?int $vendorId = null;

    public ?int $locationId = null;

    public ?int $itemId = null;

    public string $uomCode = 'CRATE-25';

    public string $qtyOrdered = '2';

    public string $unitCost = '4125';

    public string $vatPercent = '16';

    public string $vendorName = '';

    public string $vendorPhone = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $this->vendorId = Vendor::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
        $this->locationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_default')->value('id');
        $this->itemId = Item::withoutGlobalScopes()->where('company_id', $company->id)->where('item_type', 'inventory')->value('id');
    }

    public function createPo(CompanyContext $companyContext, PurchasingService $purchasing): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $item = Item::withoutGlobalScopes()->with('unitsOfMeasure')->where('company_id', $company->id)->findOrFail($this->itemId);
            $uom = $item->unitsOfMeasure->firstWhere('code', $this->uomCode);
            $qtyPerUom = $uom ? (float) $uom->qty_per_unit_of_measure : 1.0;

            $po = $purchasing->createPurchaseOrder($company, [
                'vendor_id' => $this->vendorId,
                'location_id' => $this->locationId,
                'order_date' => Carbon::today()->toDateString(),
            ], [
                [
                    'item_id' => $item->id,
                    'unit_of_measure_code' => $uom ? $uom->code : $item->base_unit_of_measure,
                    'qty_per_unit_of_measure' => $qtyPerUom,
                    'quantity_ordered' => $this->qtyOrdered,
                    'unit_cost' => $this->unitCost,
                    'vat_percent' => $this->vatPercent,
                ],
            ], auth()->user());

            $this->feedback = "Created Draft PO [{$po->po_no}]. Click Receive & Post to book stock and A/P.";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function receivePo(int $poId, CompanyContext $companyContext, PurchasingService $purchasing): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $po = PurchaseOrder::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($poId);
            $posted = $purchasing->receiveAndPostInvoice($company, $po, auth()->user());
            $this->feedback = "Received & Invoiced [{$posted->po_no}] — converted crates/packs into base units and posted to Inventory, VAT Input & A/P (G/L Reg #{$posted->gl_register_id}).";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function createVendor(CompanyContext $companyContext, NoSeriesService $noSeries): void
    {
        abort_unless(auth()->user()->hasPermission('purchasing.vendors.manage'), 403);
        $company = $companyContext->current();
        $this->validate(['vendorName' => ['required', 'string', 'max:150']]);

        $vpg = VendorPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
        $gb = GenBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'LOCAL-VEND')->value('id')
            ?? GenBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
        $vb = VatBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->value('id');

        Vendor::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no' => $noSeries->nextNumber($company, 'VEND'),
            'name' => $this->vendorName,
            'phone' => $this->vendorPhone ?: null,
            'vendor_posting_group_id' => $vpg->id,
            'gen_bus_posting_group_id' => $gb,
            'vat_bus_posting_group_id' => $vb,
        ]);

        $this->reset(['vendorName', 'vendorPhone']);
        $this->feedback = 'Supplier created.';
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        $apBalances = VendorLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->groupBy('vendor_id')
            ->select(['vendor_id', DB::raw('COALESCE(SUM(amount), 0) as bal')])
            ->pluck('bal', 'vendor_id');

        return view('livewire.purchasing.purchasing-manager', [
            'company' => $company,
            'orders' => PurchaseOrder::withoutGlobalScopes()->with(['vendor', 'location', 'lines.item'])->where('company_id', $company->id)->orderByDesc('id')->get(),
            'vendors' => Vendor::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('no')->get(),
            'locations' => Location::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'items' => Item::withoutGlobalScopes()->where('company_id', $company->id)->where('item_type', 'inventory')->orderBy('no')->get(),
            'apBalances' => $apBalances,
        ]);
    }
}
