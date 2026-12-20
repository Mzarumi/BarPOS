<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\GlItemLedgerRelation;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Accounting\Services\PostingGroupResolver;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Events\AfterItemPost;
use App\Modules\Inventory\Events\BeforeItemPost;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemApplicationEntry;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\ValueEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ItemPostingService
{
    public function __construct(
        private readonly PostingGroupResolver $postingGroupResolver,
        private readonly GlPostingService $glPostingService,
    ) {
    }

    /**
     * Post an inventory movement (BC Item Jnl.-Post Line equivalent) with:
     *  - Unit of Measure conversion
     *  - Item Ledger Entry creation
     *  - FIFO cost application on outbound movements
     *  - Value Entry valuation
     *  - Automatic balanced G/L posting + G/L-Item Ledger Relation bridge
     *
     * @param  array{
     *   item_id: int,
     *   location_id: int,
     *   entry_type: string,
     *   quantity: string|int|float,
     *   posting_date?: string|\Carbon\CarbonInterface,
     *   document_type?: string,
     *   document_no: string,
     *   description?: string,
     *   unit_of_measure_code?: string|null,
     *   qty_per_unit_of_measure?: string|int|float|null,
     *   unit_cost?: string|int|float|null,
     *   sales_amount?: string|int|float|null,
     *   discount_amount?: string|int|float|null,
     *   vat_amount?: string|int|float|null,
     *   gen_bus_posting_group_id?: int|null,
     *   vat_bus_posting_group_id?: int|null,
     *   bank_account_id?: int|null,
     *   customer_id?: int|null,
     *   vendor_id?: int|null,
     *   dimension_set_id?: int|null,
     *   post_revenue?: bool,
     *   post_to_gl?: bool,
     *   allow_negative_stock?: bool
     * }  $payload
     * @return array{item_ledger_entry: ItemLedgerEntry, value_entry: ValueEntry, gl_register: GlRegister|null, fifo_cost: string}
     */
    public function postItemMovement(Company $company, array $payload, ?User $user = null): array
    {
        return DB::transaction(function () use ($company, $payload, $user): array {
            $event = new BeforeItemPost($company, $payload, $user);
            event($event);
            $payload = $event->payload;

            /** @var Item $item */
            $item = Item::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->findOrFail($payload['item_id']);

            if ($item->blocked) {
                throw new AccountingException("Item [{$item->no} - {$item->name}] is blocked.");
            }

            /** @var Location $location */
            $location = Location::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->findOrFail($payload['location_id']);

            $entryType = (string) $payload['entry_type'];
            $postingDate = isset($payload['posting_date'])
                ? Carbon::parse($payload['posting_date'])->startOfDay()
                : Carbon::today();
            $documentType = (string) ($payload['document_type'] ?? strtoupper($entryType));
            $documentNo = (string) $payload['document_no'];
            $description = (string) ($payload['description'] ?? $item->name);
            $dimensionSetId = $payload['dimension_set_id'] ?? null;

            $uomCode = (string) ($payload['unit_of_measure_code'] ?? $item->base_unit_of_measure);
            $qtyPerUom = Money::normalize($payload['qty_per_unit_of_measure'] ?? 1);
            $rawQty = Money::normalize($payload['quantity']);

            if (Money::isZero($rawQty)) {
                throw new AccountingException('Item movement quantity cannot be zero.');
            }

            // Ensure sign matches BC entry type convention
            $isInbound = in_array($entryType, ['purchase', 'positive_adjmt', 'output'], true);
            $isOutbound = in_array($entryType, ['sale', 'negative_adjmt', 'consumption'], true);

            if ($isInbound && Money::lt($rawQty, '0')) {
                $rawQty = Money::abs($rawQty);
            } elseif ($isOutbound && Money::gt($rawQty, '0')) {
                $rawQty = Money::neg($rawQty);
            }

            $baseQty = Money::mul($rawQty, $qtyPerUom);
            $positive = Money::gt($baseQty, '0');

            $nextIleNo = ((int) ItemLedgerEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->max('entry_no')) + 1;

            $ile = ItemLedgerEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'entry_no' => $nextIleNo,
                'posting_date' => $postingDate->toDateString(),
                'entry_type' => $entryType,
                'document_type' => $documentType,
                'document_no' => $documentNo,
                'item_id' => $item->id,
                'location_id' => $location->id,
                'description' => $description,
                'unit_of_measure_code' => $uomCode,
                'qty_per_unit_of_measure' => $qtyPerUom,
                'quantity' => $baseQty,
                'invoiced_quantity' => $baseQty,
                'remaining_quantity' => $positive ? $baseQty : '0.0000',
                'open' => $positive,
                'positive' => $positive,
                'dimension_set_id' => $dimensionSetId,
                'source_type' => $payload['source_type'] ?? null,
                'source_no' => $payload['source_no'] ?? null,
                'created_by_user_id' => $user?->id,
            ]);

            // Calculate Value Entry cost (direct cost on inbound, FIFO application on outbound)
            $costAmountActual = '0.0000';
            $unitCostUsed = Money::normalize($payload['unit_cost'] ?? $item->unit_cost);
            $fifoTotalCost = '0.0000';

            if ($positive) {
                $costAmountActual = Money::mul($baseQty, $unitCostUsed);
                $fifoTotalCost = $costAmountActual;

                // Update item reference unit cost on purchase
                if ($entryType === 'purchase' && Money::gt($unitCostUsed, '0')) {
                    $item->update(['unit_cost' => $unitCostUsed]);
                }
            } else {
                $qtyToApply = Money::abs($baseQty);
                $appliedQty = '0.0000';

                $openInboundLayers = ItemLedgerEntry::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('item_id', $item->id)
                    ->where('location_id', $location->id)
                    ->where('positive', true)
                    ->where('open', true)
                    ->where('remaining_quantity', '>', 0)
                    ->orderBy('entry_no')
                    ->lockForUpdate()
                    ->get();

                $remainingToApply = $qtyToApply;

                ItemLedgerEntry::withControlledUpdate(function () use (
                    $company,
                    $ile,
                    $openInboundLayers,
                    $postingDate,
                    &$remainingToApply,
                    &$appliedQty,
                    &$fifoTotalCost
                ): void {
                    foreach ($openInboundLayers as $layer) {
                        if (Money::isZero($remainingToApply) || Money::lt($remainingToApply, '0')) {
                            break;
                        }

                        $available = Money::normalize($layer->remaining_quantity);
                        $take = Money::lt($available, $remainingToApply) ? $available : $remainingToApply;

                        $inboundVe = ValueEntry::withoutGlobalScopes()
                            ->where('company_id', $company->id)
                            ->where('item_ledger_entry_id', $layer->id)
                            ->orderBy('entry_no')
                            ->first();

                        $layerUnitCost = $inboundVe ? Money::normalize($inboundVe->cost_per_unit) : '0.0000';
                        $layerCost = Money::mul($take, $layerUnitCost);

                        $newRemaining = Money::sub($available, $take);
                        $layer->forceFill([
                            'remaining_quantity' => $newRemaining,
                            'open' => Money::gt($newRemaining, '0'),
                        ])->save();

                        ItemApplicationEntry::withoutGlobalScopes()->create([
                            'company_id' => $company->id,
                            'inbound_item_ledger_entry_id' => $layer->id,
                            'outbound_item_ledger_entry_id' => $ile->id,
                            'quantity' => $take,
                            'posting_date' => $postingDate->toDateString(),
                        ]);

                        $fifoTotalCost = Money::add($fifoTotalCost, $layerCost);
                        $appliedQty = Money::add($appliedQty, $take);
                        $remainingToApply = Money::sub($remainingToApply, $take);
                    }
                });

                if (Money::gt($remainingToApply, '0')) {
                    $allowNegative = (bool) ($payload['allow_negative_stock'] ?? false);
                    if (! $allowNegative) {
                        throw new AccountingException(
                            "Insufficient stock for [{$item->no} - {$item->name}] at location [{$location->code}]. Short by {$remainingToApply} {$item->base_unit_of_measure}."
                        );
                    }

                    // Fallback cost for negative stock layers
                    $fallbackCost = Money::mul($remainingToApply, Money::normalize($item->unit_cost));
                    $fifoTotalCost = Money::add($fifoTotalCost, $fallbackCost);
                }

                $costAmountActual = Money::neg($fifoTotalCost);
                $unitCostUsed = Money::div($fifoTotalCost, $qtyToApply);
            }

            $salesAmount = Money::normalize($payload['sales_amount'] ?? 0);
            $discountAmount = Money::normalize($payload['discount_amount'] ?? 0);
            $vatAmount = Money::normalize($payload['vat_amount'] ?? 0);

            $genBusGroupId = $payload['gen_bus_posting_group_id'] ?? null;
            $postToGl = (bool) ($payload['post_to_gl'] ?? true);

            $nextVeNo = ((int) ValueEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->max('entry_no')) + 1;

            $ve = ValueEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'entry_no' => $nextVeNo,
                'item_ledger_entry_id' => $ile->id,
                'posting_date' => $postingDate->toDateString(),
                'item_ledger_entry_type' => $entryType,
                'entry_type' => 'direct_cost',
                'document_type' => $documentType,
                'document_no' => $documentNo,
                'item_id' => $item->id,
                'location_id' => $location->id,
                'valued_quantity' => $baseQty,
                'invoiced_quantity' => $baseQty,
                'cost_per_unit' => $unitCostUsed,
                'cost_amount_actual' => $costAmountActual,
                'cost_amount_expected' => '0.0000',
                'sales_amount_actual' => $salesAmount,
                'discount_amount' => $discountAmount,
                'cost_posted_to_gl' => $postToGl,
                'gen_bus_posting_group_id' => $genBusGroupId,
                'gen_prod_posting_group_id' => $item->gen_prod_posting_group_id,
                'dimension_set_id' => $dimensionSetId,
                'created_by_user_id' => $user?->id,
            ]);

            $glRegister = null;

            if ($postToGl && $item->item_type === 'inventory') {
                $glRegister = $this->postValueEntryToGl(
                    $company,
                    $item,
                    $location,
                    $ve,
                    $entryType,
                    $fifoTotalCost,
                    $salesAmount,
                    $discountAmount,
                    $vatAmount,
                    $payload,
                    $user,
                );
            }

            event(new AfterItemPost($company, $ile, $ve, $user));

            return [
                'item_ledger_entry' => $ile,
                'value_entry' => $ve,
                'gl_register' => $glRegister,
                'fifo_cost' => $fifoTotalCost,
            ];
        });
    }

    public function stockOnHand(Company $company, int $itemId, ?int $locationId = null): string
    {
        $sum = ItemLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('item_id', $itemId)
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->sum('quantity');

        return Money::normalize($sum);
    }

    public function stockValuation(Company $company, int $itemId, ?int $locationId = null): string
    {
        $sum = ValueEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('item_id', $itemId)
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->sum('cost_amount_actual');

        return Money::normalize($sum);
    }

    private function postValueEntryToGl(
        Company $company,
        Item $item,
        Location $location,
        ValueEntry $ve,
        string $entryType,
        string $absCost,
        string $salesAmount,
        string $discountAmount,
        string $vatAmount,
        array $payload,
        ?User $user,
    ): ?GlRegister {
        if (! $item->inventory_posting_group_id) {
            throw new AccountingException("Item [{$item->no}] is missing an Inventory Posting Group.");
        }

        $invSetup = $this->postingGroupResolver->resolveInventoryPostingSetup(
            $company,
            $location->id,
            $item->inventory_posting_group_id,
        );

        $genSetup = $this->postingGroupResolver->resolveGeneralPostingSetup(
            $company,
            $payload['gen_bus_posting_group_id'] ?? null,
            $item->gen_prod_posting_group_id,
        );

        $glLines = [];
        $desc = "{$entryType}: {$item->name} ({$ve->document_no})";
        $dimSetId = $ve->dimension_set_id;

        if (Money::gt($absCost, '0')) {
            if ($entryType === 'purchase') {
                $offsetAccountId = ! empty($payload['vendor_id'])
                    ? $this->postingGroupResolver->resolveVendorPayablesAccountId(
                        $company,
                        Vendor::withoutGlobalScopes()->findOrFail($payload['vendor_id'])
                    )
                    : ($genSetup->direct_cost_applied_account_id ?? $genSetup->purch_account_id);

                if (! $offsetAccountId) {
                    throw new AccountingException('General Posting Setup is missing Direct Cost Applied / Purchase Account.');
                }

                $glLines[] = [
                    'gl_account_id' => $invSetup->inventory_account_id,
                    'description' => $desc,
                    'debit_amount' => $absCost,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
                $glLines[] = [
                    'gl_account_id' => $offsetAccountId,
                    'description' => $desc,
                    'debit_amount' => '0',
                    'credit_amount' => $absCost,
                    'source_type' => ! empty($payload['vendor_id']) ? 'vendor' : 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'subledger_type' => ! empty($payload['vendor_id']) ? 'vendor' : null,
                    'subledger_id' => $payload['vendor_id'] ?? null,
                    'allow_indirect' => true,
                ];
            } elseif ($entryType === 'positive_adjmt') {
                $adjAccountId = $genSetup->inventory_adjmt_account_id;
                if (! $adjAccountId) {
                    throw new AccountingException('General Posting Setup is missing Inventory Adjustment Account.');
                }

                $glLines[] = [
                    'gl_account_id' => $invSetup->inventory_account_id,
                    'description' => $desc,
                    'debit_amount' => $absCost,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
                $glLines[] = [
                    'gl_account_id' => $adjAccountId,
                    'description' => $desc,
                    'debit_amount' => '0',
                    'credit_amount' => $absCost,
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
            } elseif ($entryType === 'sale') {
                $cogsAccountId = $genSetup->cogs_account_id;
                if (! $cogsAccountId) {
                    throw new AccountingException('General Posting Setup is missing COGS Account.');
                }

                $glLines[] = [
                    'gl_account_id' => $cogsAccountId,
                    'description' => "COGS: {$item->name}",
                    'debit_amount' => $absCost,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
                $glLines[] = [
                    'gl_account_id' => $invSetup->inventory_account_id,
                    'description' => "Inventory out: {$item->name}",
                    'debit_amount' => '0',
                    'credit_amount' => $absCost,
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
            } elseif ($entryType === 'consumption') {
                $cogsAccountId = $genSetup->cogs_account_id ?? $genSetup->inventory_adjmt_account_id;
                if (! $cogsAccountId) {
                    throw new AccountingException('General Posting Setup is missing COGS / Inventory Adjustment Account.');
                }

                $consumeDesc = "Kitchen consumption: {$item->name} ({$ve->document_no})";

                $glLines[] = [
                    'gl_account_id' => $cogsAccountId,
                    'description' => $consumeDesc,
                    'debit_amount' => $absCost,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
                $glLines[] = [
                    'gl_account_id' => $invSetup->inventory_account_id,
                    'description' => $consumeDesc,
                    'debit_amount' => '0',
                    'credit_amount' => $absCost,
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
            } elseif ($entryType === 'negative_adjmt') {
                $adjAccountId = $genSetup->inventory_adjmt_account_id;
                if (! $adjAccountId) {
                    throw new AccountingException('General Posting Setup is missing Inventory Adjustment Account.');
                }

                $glLines[] = [
                    'gl_account_id' => $adjAccountId,
                    'description' => $desc,
                    'debit_amount' => $absCost,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
                $glLines[] = [
                    'gl_account_id' => $invSetup->inventory_account_id,
                    'description' => $desc,
                    'debit_amount' => '0',
                    'credit_amount' => $absCost,
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
            }
        }

        // Optional revenue recognition lines (used by POS sales & Sales Invoices)
        if ($entryType === 'sale' && ! empty($payload['post_revenue']) && Money::gt($salesAmount, '0')) {
            if (! $genSetup->sales_account_id) {
                throw new AccountingException('General Posting Setup is missing Sales Account.');
            }

            $netReceived = Money::add(Money::sub($salesAmount, $discountAmount), $vatAmount);

            if (! empty($payload['bank_account_id'])) {
                $bank = BankAccount::withoutGlobalScopes()->findOrFail($payload['bank_account_id']);
                $tenderGlId = $this->postingGroupResolver->resolveBankGlAccountId($company, $bank);
                $subType = 'bank_account';
                $subId = $bank->id;
            } elseif (! empty($payload['customer_id'])) {
                $customer = Customer::withoutGlobalScopes()->findOrFail($payload['customer_id']);
                $tenderGlId = $this->postingGroupResolver->resolveCustomerReceivablesAccountId($company, $customer);
                $subType = 'customer';
                $subId = $customer->id;
            } else {
                throw new AccountingException('Sale revenue posting requires either bank_account_id or customer_id.');
            }

            $glLines[] = [
                'gl_account_id' => $tenderGlId,
                'description' => "Receipt: {$item->name}",
                'debit_amount' => $netReceived,
                'credit_amount' => '0',
                'source_type' => $subType,
                'source_no' => $item->no,
                'dimension_set_id' => $dimSetId,
                'subledger_type' => $subType,
                'subledger_id' => $subId,
                'allow_indirect' => true,
            ];

            if (Money::gt($discountAmount, '0') && $genSetup->sales_line_disc_account_id) {
                $glLines[] = [
                    'gl_account_id' => $genSetup->sales_line_disc_account_id,
                    'description' => "Discount: {$item->name}",
                    'debit_amount' => $discountAmount,
                    'credit_amount' => '0',
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                ];
            }

            $glLines[] = [
                'gl_account_id' => $genSetup->sales_account_id,
                'description' => "Sales: {$item->name}",
                'debit_amount' => '0',
                'credit_amount' => $salesAmount,
                'source_type' => 'item',
                'source_no' => $item->no,
                'dimension_set_id' => $dimSetId,
                'allow_indirect' => true,
            ];

            if (Money::gt($vatAmount, '0')) {
                $vatSetup = $this->postingGroupResolver->resolveVatPostingSetup(
                    $company,
                    $payload['vat_bus_posting_group_id'] ?? null,
                    $item->vat_prod_posting_group_id,
                );

                if (! $vatSetup || ! $vatSetup->sales_vat_account_id) {
                    throw new AccountingException('VAT Posting Setup is missing Sales VAT Account.');
                }

                $glLines[] = [
                    'gl_account_id' => $vatSetup->sales_vat_account_id,
                    'description' => "VAT Output: {$item->name}",
                    'debit_amount' => '0',
                    'credit_amount' => $vatAmount,
                    'source_type' => 'item',
                    'source_no' => $item->no,
                    'dimension_set_id' => $dimSetId,
                    'allow_indirect' => true,
                    'vat_meta' => [
                        'type' => 'sale',
                        'vat_bus_posting_group_id' => $vatSetup->vat_bus_posting_group_id,
                        'vat_prod_posting_group_id' => $vatSetup->vat_prod_posting_group_id,
                        'base_amount' => Money::sub($salesAmount, $discountAmount),
                        'vat_amount' => $vatAmount,
                        'vat_percent' => $vatSetup->vat_percent,
                    ],
                ];
            }
        }

        if (empty($glLines)) {
            return null;
        }

        $posted = $this->glPostingService->postBatch($company, $glLines, [
            'posting_date' => $ve->posting_date,
            'document_type' => $ve->document_type,
            'document_no' => $ve->document_no,
            'source_code' => $entryType === 'sale' ? 'SALES' : ($entryType === 'purchase' ? 'PURCH' : 'ITEMJNL'),
        ], $user);

        foreach ($posted['entries'] as $glEntry) {
            GlItemLedgerRelation::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'gl_entry_id' => $glEntry->id,
                'value_entry_id' => $ve->id,
                'gl_register_id' => $posted['register']->id,
            ]);
        }

        return $posted['register'];
    }
}
