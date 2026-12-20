<?php

declare(strict_types=1);

namespace App\Livewire\Inventory;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\ValueEntry;
use App\Modules\Inventory\Services\ItemPostingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Items, ILE & Value Entries')]
class ItemLedgerViewer extends Component
{
    public string $tab = 'items';

    public bool $showMoveModal = false;

    public ?int $moveItemId = null;

    public ?int $moveLocationId = null;

    public string $moveType = 'positive_adjmt';

    public string $moveQty = '1';

    public string $moveUnitCost = '';

    public string $moveDocNo = '';

    public string $moveDescription = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function openMoveModal(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $this->moveItemId = Item::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
        $this->moveLocationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_default')->value('id');
        $this->moveType = 'positive_adjmt';
        $this->moveQty = '1';
        $this->moveUnitCost = '';
        $this->moveDocNo = 'ADJ-'.now()->format('Ymd-His');
        $this->moveDescription = '';
        $this->errorMessage = null;
        $this->showMoveModal = true;
    }

    public function postMovement(CompanyContext $companyContext, ItemPostingService $itemPostingService): void
    {
        $perm = match ($this->moveType) {
            'purchase', 'positive_adjmt' => 'inventory.adjustments.positive',
            'negative_adjmt' => 'inventory.adjustments.negative',
            default => 'inventory.adjustments.wastage',
        };
        abort_unless(auth()->user()->hasPermission($perm), 403);

        $company = $companyContext->current();
        $this->validate([
            'moveItemId' => ['required', 'integer'],
            'moveLocationId' => ['required', 'integer'],
            'moveQty' => ['required', 'numeric', 'gt:0'],
            'moveDocNo' => ['required', 'string', 'max:40'],
        ]);

        try {
            $item = Item::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->moveItemId);
            $result = $itemPostingService->postItemMovement($company, [
                'item_id' => $item->id,
                'location_id' => $this->moveLocationId,
                'entry_type' => $this->moveType,
                'quantity' => $this->moveQty,
                'unit_cost' => $this->moveUnitCost !== '' ? $this->moveUnitCost : $item->unit_cost,
                'posting_date' => Carbon::today(),
                'document_no' => $this->moveDocNo,
                'description' => $this->moveDescription ?: "{$this->moveType}: {$item->name}",
            ], auth()->user());

            $this->showMoveModal = false;
            $this->feedback = "Posted ILE #{$result['item_ledger_entry']->entry_no} & Value Entry #{$result['value_entry']->entry_no} (FIFO Cost: {$company->currency_code} ".number_format((float) $result['fifo_cost'], 2).").";
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();

        $stockQty = ItemLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->groupBy('item_id')
            ->select(['item_id', DB::raw('COALESCE(SUM(quantity), 0) as qty')])
            ->pluck('qty', 'item_id');

        $stockVal = ValueEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->groupBy('item_id')
            ->select(['item_id', DB::raw('COALESCE(SUM(cost_amount_actual), 0) as val')])
            ->pluck('val', 'item_id');

        return view('livewire.inventory.item-ledger-viewer', [
            'company' => $company,
            'items' => Item::withoutGlobalScopes()->with(['category', 'inventoryPostingGroup', 'genProdPostingGroup'])->where('company_id', $company->id)->orderBy('no')->get(),
            'locations' => Location::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'stockQty' => $stockQty,
            'stockVal' => $stockVal,
            'ileEntries' => ItemLedgerEntry::withoutGlobalScopes()->with(['item', 'location'])->where('company_id', $company->id)->orderByDesc('entry_no')->limit(120)->get(),
            'valueEntries' => ValueEntry::withoutGlobalScopes()->with(['item', 'location', 'glRelations'])->where('company_id', $company->id)->orderByDesc('entry_no')->limit(120)->get(),
        ]);
    }
}
