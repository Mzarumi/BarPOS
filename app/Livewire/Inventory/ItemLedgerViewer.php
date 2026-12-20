<?php

declare(strict_types=1);

namespace App\Livewire\Inventory;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\VatProdPostingGroup;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ItemUnitOfMeasure;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\ValueEntry;
use App\Modules\Inventory\Services\ItemPostingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Items, ILE & Value Entries')]
class ItemLedgerViewer extends Component
{
    public string $tab = 'items';

    // Post Stock Movement / Kitchen Issue modal
    public bool $showMoveModal = false;

    public ?int $moveItemId = null;

    public ?int $moveLocationId = null;

    public string $moveType = 'positive_adjmt';

    public string $moveQty = '1';

    public string $moveUnitCost = '';

    public string $moveDocNo = '';

    public string $moveDescription = '';

    // Create Item / Raw Ingredient modal
    public bool $showCreateItemModal = false;

    public string $newItemKind = 'raw_ingredient';

    public string $newItemNo = '';

    public string $newItemName = '';

    public ?int $newCategoryId = null;

    public string $newBaseUom = 'KG';

    public string $newUnitCost = '0';

    public string $newUnitPrice = '0';

    public ?int $newInvGroupId = null;

    public ?int $newProdGroupId = null;

    public bool $newIsPosVisible = false;

    public string $newOpeningQty = '0';

    public ?int $newOpeningLocationId = null;

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function openCreateItemModal(CompanyContext $companyContext, string $kind = 'raw_ingredient'): void
    {
        abort_unless(auth()->user()->hasPermission('inventory.items.create'), 403);
        $company = $companyContext->current();

        $this->newItemKind = $kind;
        $this->newItemNo = $this->suggestItemNo($company->id, $kind);
        $this->newItemName = '';
        $this->newUnitCost = '0';
        $this->newOpeningQty = '0';
        $this->newOpeningLocationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_default')->value('id');
        $this->errorMessage = null;

        $this->applyKindDefaults($company->id, $kind);
        $this->showCreateItemModal = true;
    }

    public function updatedNewItemKind(string $kind, CompanyContext $companyContext): void
    {
        $companyId = $companyContext->id();
        $this->applyKindDefaults($companyId, $kind);
        $this->newItemNo = $this->suggestItemNo($companyId, $kind);
    }

    public function createItem(CompanyContext $companyContext, ItemPostingService $itemPostingService): void
    {
        abort_unless(auth()->user()->hasPermission('inventory.items.create'), 403);
        $company = $companyContext->current();
        $this->errorMessage = null;

        $this->newItemNo = strtoupper(trim($this->newItemNo));
        $this->newBaseUom = strtoupper(trim($this->newBaseUom));

        $this->validate([
            'newItemNo' => ['required', 'string', 'max:32', Rule::unique('items', 'no')->where('company_id', $company->id)],
            'newItemName' => ['required', 'string', 'max:140'],
            'newBaseUom' => ['required', 'string', 'max:20'],
            'newUnitCost' => ['required', 'numeric', 'min:0'],
            'newUnitPrice' => ['required', 'numeric', 'min:0'],
            'newInvGroupId' => ['required', 'integer'],
            'newProdGroupId' => ['required', 'integer'],
            'newOpeningQty' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $vatProdId = VatProdPostingGroup::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->orderBy('id')
                ->value('id');

            $item = DB::transaction(function () use ($company, $vatProdId): Item {
                $created = Item::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'no' => $this->newItemNo,
                    'name' => trim($this->newItemName),
                    'item_category_id' => $this->newCategoryId ?: null,
                    'item_type' => 'inventory',
                    'base_unit_of_measure' => $this->newBaseUom,
                    'costing_method' => 'fifo',
                    'unit_cost' => $this->newUnitCost,
                    'unit_price' => $this->newIsPosVisible ? $this->newUnitPrice : 0,
                    'inventory_posting_group_id' => $this->newInvGroupId,
                    'gen_prod_posting_group_id' => $this->newProdGroupId,
                    'vat_prod_posting_group_id' => $vatProdId,
                    'reorder_point' => 0,
                    'is_pos_visible' => $this->newIsPosVisible,
                ]);

                ItemUnitOfMeasure::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'item_id' => $created->id,
                    'code' => $this->newBaseUom,
                    'qty_per_unit_of_measure' => 1,
                    'selling_price' => $this->newIsPosVisible ? $this->newUnitPrice : 0,
                ]);

                return $created;
            });

            $openingQty = (float) ($this->newOpeningQty ?: 0);
            if ($openingQty > 0 && $this->newOpeningLocationId) {
                $itemPostingService->postItemMovement($company, [
                    'item_id' => $item->id,
                    'location_id' => $this->newOpeningLocationId,
                    'entry_type' => 'positive_adjmt',
                    'quantity' => $openingQty,
                    'unit_cost' => $this->newUnitCost,
                    'posting_date' => Carbon::today(),
                    'document_no' => 'OPEN-'.$item->no,
                    'description' => "Opening stock: {$item->name}",
                ], auth()->user());
            }

            $this->showCreateItemModal = false;
            $label = $item->is_pos_visible ? 'Sellable Menu Item' : 'Store / Raw Ingredient (hidden from POS)';
            $this->feedback = "Created {$item->no} — {$item->name} as {$label}".($openingQty > 0 ? " with opening stock {$openingQty} {$item->base_unit_of_measure}." : '.');
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openMoveModal(CompanyContext $companyContext, string $presetType = 'positive_adjmt'): void
    {
        $company = $companyContext->current();
        $this->moveType = $presetType;

        if ($presetType === 'consumption') {
            $this->moveItemId = Item::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('is_pos_visible', false)
                ->orderBy('no')
                ->value('id')
                ?? Item::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
            $this->moveDocNo = 'KIT-'.now()->format('Ymd-His');
            $this->moveDescription = 'Issued from store to kitchen';
        } else {
            $this->moveItemId = Item::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
            $this->moveDocNo = 'ADJ-'.now()->format('Ymd-His');
            $this->moveDescription = '';
        }

        $this->moveLocationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_default')->value('id');
        $this->moveQty = '1';
        $this->moveUnitCost = '';
        $this->errorMessage = null;
        $this->showMoveModal = true;
    }

    public function postMovement(CompanyContext $companyContext, ItemPostingService $itemPostingService): void
    {
        $user = auth()->user();
        $allowed = match ($this->moveType) {
            'purchase', 'positive_adjmt' => $user->hasPermission('inventory.adjustments.positive'),
            'consumption' => $user->hasPermission('inventory.adjustments.negative') || $user->hasPermission('inventory.adjustments.wastage'),
            'negative_adjmt' => $user->hasPermission('inventory.adjustments.negative') || $user->hasPermission('inventory.adjustments.wastage'),
            default => $user->hasPermission('inventory.adjustments.wastage'),
        };
        abort_unless($allowed, 403);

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
                'description' => $this->moveDescription !== '' ? $this->moveDescription : "{$this->moveType}: {$item->name}",
            ], $user);

            $this->showMoveModal = false;
            $typeLabel = $this->moveType === 'consumption' ? 'Kitchen Issue' : 'Movement';
            $this->feedback = "{$typeLabel} posted: ILE #{$result['item_ledger_entry']->entry_no} & Value Entry #{$result['value_entry']->entry_no} (FIFO Cost: {$company->currency_code} ".number_format((float) $result['fifo_cost'], 2).').';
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
            'categories' => ItemCategory::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('sort_order')->get(),
            'invGroups' => InventoryPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'prodGroups' => GenProdPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'stockQty' => $stockQty,
            'stockVal' => $stockVal,
            'ileEntries' => ItemLedgerEntry::withoutGlobalScopes()->with(['item', 'location'])->where('company_id', $company->id)->orderByDesc('entry_no')->limit(120)->get(),
            'valueEntries' => ValueEntry::withoutGlobalScopes()->with(['item', 'location', 'glRelations'])->where('company_id', $company->id)->orderByDesc('entry_no')->limit(120)->get(),
        ]);
    }

    private function applyKindDefaults(int $companyId, string $kind): void
    {
        if ($kind === 'raw_ingredient') {
            $this->newIsPosVisible = false;
            $this->newBaseUom = 'KG';
            $this->newUnitPrice = '0';
            $this->newCategoryId = ItemCategory::withoutGlobalScopes()->where('company_id', $companyId)->where('code', 'RAW_KITCHEN')->value('id')
                ?? ItemCategory::withoutGlobalScopes()->where('company_id', $companyId)->where('code', 'FOOD')->value('id')
                ?? ItemCategory::withoutGlobalScopes()->where('company_id', $companyId)->value('id');
            $this->newInvGroupId = InventoryPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->where('code', 'KITCHEN-STK')->value('id')
                ?? InventoryPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->value('id');
            $this->newProdGroupId = GenProdPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->where('code', 'FOOD')->value('id')
                ?? GenProdPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->value('id');
        } else {
            $this->newIsPosVisible = true;
            $this->newBaseUom = 'BTL';
            $this->newCategoryId = ItemCategory::withoutGlobalScopes()->where('company_id', $companyId)->where('code', '!=', 'RAW_KITCHEN')->orderBy('sort_order')->value('id');
            $this->newInvGroupId = InventoryPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->value('id');
            $this->newProdGroupId = GenProdPostingGroup::withoutGlobalScopes()->where('company_id', $companyId)->value('id');
        }
    }

    private function suggestItemNo(int $companyId, string $kind): string
    {
        $prefix = $kind === 'raw_ingredient' ? 'RAW-' : 'ITM-';
        $count = Item::withoutGlobalScopes()->where('company_id', $companyId)->where('no', 'like', $prefix.'%')->count();
        $num = ($kind === 'raw_ingredient' ? 1001 : 7001) + $count;

        while (Item::withoutGlobalScopes()->where('company_id', $companyId)->where('no', $prefix.$num)->exists()) {
            $num++;
        }

        return $prefix.$num;
    }
}
