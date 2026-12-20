<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\Location;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use App\Modules\Security\Services\PermissionResolver;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('POS Terminal')]
class PosTerminal extends Component
{
    public string $search = '';

    public ?int $categoryId = null;

    #[Url]
    public ?int $saleId = null;

    #[Url]
    public ?int $tableId = null;

    /** @var array<int, array{item_id: int, name: string, uom_code: string, qty_per_uom: float, quantity: float, unit_price: float, discount_percent: float}> */
    public array $cart = [];

    public float $discountPercent = 0;

    // Checkout modal
    public bool $showCheckoutModal = false;

    /** @var array<int, array{method: string, amount: string, tendered: string, reference_no: string, customer_id: string}> */
    public array $tenders = [];

    // Open Shift modal
    public bool $showOpenShiftModal = false;

    public ?int $shiftLocationId = null;

    public ?int $shiftBankAccountId = null;

    public string $shiftOpeningFloat = '5000';

    public ?PosSale $lastCompletedSale = null;

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $this->shiftLocationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_pos_location')->value('id');
        $this->shiftBankAccountId = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'cash_till')->value('id');

        if ($this->saleId) {
            $openSale = PosSale::withoutGlobalScopes()
                ->with('lines')
                ->where('company_id', $company->id)
                ->where('status', 'open')
                ->find($this->saleId);

            if ($openSale) {
                $this->tableId = $openSale->pos_table_id;
                $this->cart = [];
                foreach ($openSale->lines as $line) {
                    $this->cart[] = [
                        'item_id' => $line->item_id,
                        'name' => $line->item_name,
                        'uom_code' => $line->unit_of_measure_code,
                        'qty_per_uom' => (float) $line->qty_per_unit_of_measure,
                        'quantity' => (float) $line->quantity,
                        'unit_price' => (float) $line->unit_price,
                        'discount_percent' => (float) $line->discount_percent,
                    ];
                }
            }
        }
    }

    public function addToCart(int $itemId, ?string $uomCode = null, CompanyContext $companyContext = null): void
    {
        $companyContext ??= app(CompanyContext::class);
        $company = $companyContext->current();
        $item = Item::withoutGlobalScopes()
            ->with('unitsOfMeasure')
            ->where('company_id', $company->id)
            ->findOrFail($itemId);

        $chosenUom = $uomCode ?: $item->base_unit_of_measure;
        $uomRow = $item->unitsOfMeasure->firstWhere('code', $chosenUom);
        $qtyPerUom = $uomRow ? (float) $uomRow->qty_per_unit_of_measure : 1.0;
        $price = ($uomRow && $uomRow->selling_price !== null) ? (float) $uomRow->selling_price : (float) $item->unit_price;

        foreach ($this->cart as $idx => $line) {
            if ($line['item_id'] === $item->id && $line['uom_code'] === $chosenUom) {
                $this->cart[$idx]['quantity'] += 1;

                return;
            }
        }

        $this->cart[] = [
            'item_id' => $item->id,
            'name' => $item->name,
            'uom_code' => $chosenUom,
            'qty_per_uom' => $qtyPerUom,
            'quantity' => 1,
            'unit_price' => $price,
            'discount_percent' => 0,
        ];
    }

    public function updateQty(int $index, float $delta): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }
        $next = $this->cart[$index]['quantity'] + $delta;
        if ($next <= 0) {
            unset($this->cart[$index]);
            $this->cart = array_values($this->cart);
        } else {
            $this->cart[$index]['quantity'] = $next;
        }
    }

    public function removeLine(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->discountPercent = 0;
        $this->saleId = null;
        $this->errorMessage = null;
    }

    public function openShift(CompanyContext $companyContext, ShiftService $shiftService): void
    {
        $this->errorMessage = null;
        try {
            $company = $companyContext->current();
            $loc = Location::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->shiftLocationId);
            $bank = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->shiftBankAccountId);
            $shift = $shiftService->openShift($company, auth()->user(), $loc, $bank, $this->shiftOpeningFloat);
            $this->showOpenShiftModal = false;
            $this->feedback = "Shift [{$shift->shift_no}] opened with float {$company->currency_code} ".number_format((float) $shift->opening_float, 2).'.';
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function holdOnTable(CompanyContext $companyContext, PosCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $this->feedback = null;

        if (! $this->tableId) {
            $this->errorMessage = 'Please select a table to hold this order.';

            return;
        }

        try {
            $company = $companyContext->current();
            $table = PosTable::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->tableId);
            $loc = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_pos_location')->firstOrFail();
            $existing = $this->saleId ? PosSale::withoutGlobalScopes()->where('company_id', $company->id)->find($this->saleId) : null;

            $sale = $checkout->saveOpenTableOrder($company, $existing, $table, $loc, $this->cart, auth()->user());
            $this->feedback = "Order [{$sale->receipt_no}] held on table [{$table->code}].";
            $this->cart = [];
            $this->saleId = null;
            $this->tableId = null;
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openCheckoutModal(CompanyContext $companyContext, ShiftService $shiftService, PosCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        $company = $companyContext->current();

        if (empty($this->cart)) {
            $this->errorMessage = 'Add at least one item before checking out.';

            return;
        }

        if (! $shiftService->activeShiftForUser($company, auth()->user())) {
            $this->showOpenShiftModal = true;

            return;
        }

        $calc = $checkout->calculateCart($company, $this->cart, $this->discountPercent);
        $this->tenders = [
            [
                'method' => 'cash',
                'amount' => $calc['total'],
                'tendered' => $calc['total'],
                'reference_no' => '',
                'customer_id' => '',
            ],
        ];
        $this->showCheckoutModal = true;
    }

    public function addSplitTender(): void
    {
        $this->tenders[] = [
            'method' => 'mpesa_manual',
            'amount' => '0',
            'tendered' => '0',
            'reference_no' => '',
            'customer_id' => '',
        ];
    }

    public function removeSplitTender(int $idx): void
    {
        if (count($this->tenders) <= 1) {
            return;
        }
        unset($this->tenders[$idx]);
        $this->tenders = array_values($this->tenders);
    }

    public function completeCheckout(CompanyContext $companyContext, ShiftService $shiftService, PosCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $company = $companyContext->current();
        $shift = $shiftService->activeShiftForUser($company, auth()->user());

        if (! $shift) {
            $this->showCheckoutModal = false;
            $this->showOpenShiftModal = true;

            return;
        }

        $payments = [];
        foreach ($this->tenders as $t) {
            $payments[] = [
                'driver_code' => $t['method'],
                'amount' => $t['amount'],
                'tendered_amount' => $t['method'] === 'cash' ? ($t['tendered'] !== '' ? $t['tendered'] : $t['amount']) : $t['amount'],
                'reference_no' => $t['reference_no'] ?: null,
                'customer_id' => $t['customer_id'] !== '' ? (int) $t['customer_id'] : null,
            ];
        }

        try {
            $sale = $checkout->completeSale($company, $shift, $this->cart, $payments, auth()->user(), [
                'discount_percent' => $this->discountPercent,
                'pos_table_id' => $this->tableId,
                'existing_sale_id' => $this->saleId,
            ]);

            $this->lastCompletedSale = $sale;
            $this->showCheckoutModal = false;
            $this->cart = [];
            $this->discountPercent = 0;
            $this->saleId = null;
            $this->tableId = null;
            $this->feedback = "Sale [{$sale->receipt_no}] completed & posted! Total: {$company->currency_code} ".number_format((float) $sale->total_amount, 2).' (G/L Reg #'.$sale->gl_register_id.').';
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(
        CompanyContext $companyContext,
        ShiftService $shiftService,
        PosCheckoutService $checkout,
        FeatureService $features,
        PermissionResolver $permissions,
    ): View {
        $company = $companyContext->current();
        $activeShift = $shiftService->activeShiftForUser($company, auth()->user());
        $cartTotals = empty($this->cart)
            ? ['subtotal' => '0.00', 'discount_total' => '0.00', 'vat_total' => '0.00', 'total' => '0.00']
            : $checkout->calculateCart($company, $this->cart, $this->discountPercent);

        $tenderSum = '0.0000';
        foreach ($this->tenders as $t) {
            $tenderSum = Money::add($tenderSum, $t['amount'] ?: 0);
        }

        $items = Item::withoutGlobalScopes()
            ->with(['category', 'unitsOfMeasure', 'recipe'])
            ->where('company_id', $company->id)
            ->where('is_pos_visible', true)
            ->where('blocked', false)
            ->when($this->categoryId, fn ($q) => $q->where('item_category_id', $this->categoryId))
            ->when($this->search !== '', function ($q): void {
                $s = $this->search;
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('no', 'like', "%{$s}%")->orWhere('barcode', $s));
            })
            ->orderBy('no')
            ->get();

        return view('livewire.pos.pos-terminal', [
            'company' => $company,
            'activeShift' => $activeShift,
            'categories' => ItemCategory::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereIn('id', Item::withoutGlobalScopes()->where('company_id', $company->id)->where('is_pos_visible', true)->where('blocked', false)->select('item_category_id'))
                ->orderBy('sort_order')
                ->get(),
            'items' => $items,
            'tables' => PosTable::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->orderBy('code')->get(),
            'locations' => Location::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'cashTills' => BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'cash_till')->where('is_active', true)->get(),
            'creditCustomers' => Customer::withoutGlobalScopes()->where('company_id', $company->id)->where('is_walkin', false)->where('blocked', false)->get(),
            'cartTotals' => $cartTotals,
            'tenderSum' => $tenderSum,
            'maxDiscountPct' => (float) $permissions->constraint(auth()->user(), $company, 'pos.sales.discount.apply', 'max_percent', 0),
            'tablesEnabled' => $features->isEnabled($company, 'table_waiter_service'),
            'packUomEnabled' => $features->isEnabled($company, 'pack_unit_conversion'),
            'creditTabsEnabled' => $features->isEnabled($company, 'credit_tabs_ar'),
            'darajaEnabled' => $features->isEnabled($company, 'mpesa_daraja'),
        ]);
    }
}
