<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Models\VatBusPostingGroup;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Accounting\Services\PostingGroupResolver;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemRecipe;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Payments\Services\PaymentDriverRegistry;
use App\Modules\Pos\Events\AfterPosCheckout;
use App\Modules\Pos\Events\BeforePosCheckout;
use App\Modules\Pos\Models\PosPayment;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosSaleLine;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class PosCheckoutService
{
    public function __construct(
        private readonly NoSeriesService $noSeriesService,
        private readonly ItemPostingService $itemPostingService,
        private readonly GlPostingService $glPostingService,
        private readonly PostingGroupResolver $postingGroupResolver,
        private readonly PaymentDriverRegistry $paymentDrivers,
        private readonly PermissionResolver $permissionResolver,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Hold or update an open table bill without posting to ledgers until payment.
     *
     * @param  array<int, array<string, mixed>>  $cartLines
     */
    public function saveOpenTableOrder(
        Company $company,
        ?PosSale $existing,
        PosTable $table,
        Location $location,
        array $cartLines,
        User $actor,
        ?int $waiterUserId = null,
    ): PosSale {
        if (empty($cartLines)) {
            throw new DomainException('Cannot hold an empty order on a table.');
        }

        return DB::transaction(function () use ($company, $existing, $table, $location, $cartLines, $actor, $waiterUserId): PosSale {
            $calculated = $this->calculateCart($company, $cartLines, 0);

            if ($existing) {
                $sale = $existing;
                $sale->lines()->delete();
                $sale->update([
                    'pos_table_id' => $table->id,
                    'waiter_user_id' => $waiterUserId ?? $sale->waiter_user_id ?? $actor->id,
                    'subtotal_amount' => $calculated['subtotal'],
                    'discount_amount' => $calculated['discount_total'],
                    'vat_amount' => $calculated['vat_total'],
                    'total_amount' => $calculated['total'],
                ]);
            } else {
                $receiptNo = $this->noSeriesService->nextNumber($company, 'POS', Carbon::today());
                $sale = PosSale::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'receipt_no' => $receiptNo,
                    'location_id' => $location->id,
                    'pos_table_id' => $table->id,
                    'cashier_user_id' => $actor->id,
                    'waiter_user_id' => $waiterUserId ?? $actor->id,
                    'status' => 'open',
                    'subtotal_amount' => $calculated['subtotal'],
                    'discount_percent' => '0.0000',
                    'discount_amount' => $calculated['discount_total'],
                    'vat_amount' => $calculated['vat_total'],
                    'total_amount' => $calculated['total'],
                ]);
            }

            $lineNo = 10000;
            foreach ($calculated['lines'] as $cl) {
                PosSaleLine::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'pos_sale_id' => $sale->id,
                    'line_no' => $lineNo,
                    'item_id' => $cl['item']->id,
                    'item_name' => $cl['item']->name,
                    'unit_of_measure_code' => $cl['uom_code'],
                    'qty_per_unit_of_measure' => $cl['qty_per_uom'],
                    'quantity' => $cl['quantity'],
                    'unit_price' => $cl['unit_price'],
                    'discount_percent' => $cl['discount_percent'],
                    'discount_amount' => $cl['discount_amount'],
                    'vat_percent' => $cl['vat_percent'],
                    'vat_amount' => $cl['vat_amount'],
                    'line_total' => $cl['line_total'],
                    'total_cost' => '0.0000',
                    'status' => 'active',
                ]);
                $lineNo += 10000;
            }

            $table->update(['status' => 'occupied']);

            return $sale->fresh(['lines', 'table']);
        });
    }

    public function transferTableOrder(Company $company, PosSale $sale, PosTable $targetTable, User $actor): PosSale
    {
        if (! $this->permissionResolver->can($actor, $company, 'pos.tables.transfer_order')) {
            throw new DomainException('You do not have permission to transfer table orders.');
        }

        if ($sale->status !== 'open') {
            throw new DomainException('Only open table orders can be transferred.');
        }

        if ($targetTable->status !== 'available') {
            throw new DomainException("Target table [{$targetTable->code}] is currently {$targetTable->status}.");
        }

        return DB::transaction(function () use ($company, $sale, $targetTable, $actor): PosSale {
            $oldTableId = $sale->pos_table_id;
            $sale->update(['pos_table_id' => $targetTable->id]);
            $targetTable->update(['status' => 'occupied']);

            if ($oldTableId && $oldTableId !== $targetTable->id) {
                $stillOccupied = PosSale::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('pos_table_id', $oldTableId)
                    ->where('status', 'open')
                    ->exists();
                if (! $stillOccupied) {
                    PosTable::withoutGlobalScopes()->where('id', $oldTableId)->update(['status' => 'available']);
                }
            }

            $this->auditService->log($company, $actor, 'pos', 'table_transfer', $sale, ['old_table_id' => $oldTableId], ['new_table_id' => $targetTable->id]);

            return $sale->fresh(['table']);
        });
    }

    /**
     * Complete a POS sale atomically:
     *  - Enforces Pyramid Permissions (sell, discount max_percent, tender permissions, split payment)
     *  - Posts FIFO Item Ledger & Value Entries (handling Crate->Bottle UoM & Cocktail/Spirit Recipes)
     *  - Posts single balanced Revenue + Discount + VAT + Split-Tender G/L Register
     *
     * @param  array<int, array<string, mixed>>  $cartLines
     * @param  array<int, array<string, mixed>>  $payments
     * @param  array<string, mixed>  $options
     */
    public function completeSale(
        Company $company,
        PosShift $shift,
        array $cartLines,
        array $payments,
        User $cashier,
        array $options = [],
    ): PosSale {
        if (! $this->permissionResolver->can($cashier, $company, 'pos.terminal.sell')) {
            throw new DomainException('You do not have permission to complete POS sales.');
        }

        if ($shift->status !== 'open') {
            throw new DomainException("Shift [{$shift->shift_no}] is not open.");
        }

        if (empty($cartLines)) {
            throw new DomainException('Cart is empty.');
        }

        if (empty($payments)) {
            throw new DomainException('At least one payment tender is required.');
        }

        return DB::transaction(function () use ($company, $shift, $cartLines, $payments, $cashier, $options): PosSale {
            $event = new BeforePosCheckout($company, $cartLines, $payments, $cashier);
            event($event);
            $cartLines = $event->cartLines;
            $payments = $event->payments;

            $headerDiscPct = Money::normalize($options['discount_percent'] ?? 0);
            $maxAllowedDisc = (float) $this->permissionResolver->constraint($cashier, $company, 'pos.sales.discount.apply', 'max_percent', 0);

            if (Money::gt($headerDiscPct, (string) $maxAllowedDisc)) {
                throw new DomainException("Discount {$headerDiscPct}% exceeds your role's allowed maximum of {$maxAllowedDisc}%.");
            }

            $calculated = $this->calculateCart($company, $cartLines, (float) $headerDiscPct);

            foreach ($calculated['lines'] as $cl) {
                if (Money::gt($cl['discount_percent'], (string) $maxAllowedDisc)) {
                    throw new DomainException("Line discount {$cl['discount_percent']}% on [{$cl['item']->name}] exceeds your max allowed ({$maxAllowedDisc}%).");
                }
            }

            if (count($payments) > 1 && ! $this->permissionResolver->can($cashier, $company, 'payments.split')) {
                throw new DomainException('You do not have permission to process split payments.');
            }

            // Validate each tender via pluggable driver registry
            $validatedPayments = [];
            $totalApplied = '0.0000';
            $totalChange = '0.0000';
            $customerIdForSale = $options['customer_id'] ?? null;

            foreach ($payments as $rawPay) {
                $driverKey = (string) ($rawPay['driver_code'] ?? $rawPay['payment_method'] ?? 'cash');
                $driver = $this->paymentDrivers->resolve($driverKey);

                $requiredPerm = match ($driver->method()) {
                    'cash' => 'payments.cash',
                    'mpesa' => $driver->code() === 'mpesa_daraja' ? 'payments.mpesa.stk' : 'payments.mpesa.manual',
                    'card' => 'payments.card',
                    default => 'payments.cash',
                };

                if ($driver->method() !== 'credit_tab' && ! $this->permissionResolver->can($cashier, $company, $requiredPerm)) {
                    throw new DomainException("You do not have permission [{$requiredPerm}] for {$driver->label()}.");
                }

                $vp = $driver->validate($company, $rawPay);
                $validatedPayments[] = $vp;
                $totalApplied = Money::add($totalApplied, $vp['amount']);
                $totalChange = Money::add($totalChange, $vp['change_amount']);
                if ($vp['customer_id']) {
                    $customerIdForSale = $vp['customer_id'];
                }
            }

            if (! Money::eq(Money::round2($totalApplied), Money::round2($calculated['total']), 2)) {
                throw new AccountingException(
                    "Payment total ({$totalApplied}) does not match sale total ({$calculated['total']})."
                );
            }

            /** @var PosSale|null $existingSale */
            $existingSale = ! empty($options['existing_sale_id'])
                ? PosSale::withoutGlobalScopes()->where('company_id', $company->id)->find($options['existing_sale_id'])
                : null;

            $postingDate = isset($options['posting_date'])
                ? Carbon::parse($options['posting_date'])->startOfDay()
                : Carbon::today();
            $completedAt = isset($options['completed_at'])
                ? Carbon::parse($options['completed_at'])
                : now();

            $receiptNo = $existingSale?->receipt_no ?: $this->noSeriesService->nextNumber($company, 'POS', $postingDate);
            $locationId = (int) ($options['location_id'] ?? $shift->location_id);

            $customer = $customerIdForSale
                ? Customer::withoutGlobalScopes()->where('company_id', $company->id)->find($customerIdForSale)
                : Customer::withoutGlobalScopes()->where('company_id', $company->id)->where('is_walkin', true)->first();

            $genBusId = $customer?->gen_bus_posting_group_id
                ?? GenBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->value('id');
            $vatBusId = $customer?->vat_bus_posting_group_id
                ?? VatBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->value('id');

            if ($existingSale) {
                $existingSale->lines()->delete();
                $sale = $existingSale;
                $sale->update([
                    'pos_shift_id' => $shift->id,
                    'location_id' => $locationId,
                    'customer_id' => $customer?->id,
                    'cashier_user_id' => $cashier->id,
                    'status' => 'completed',
                    'subtotal_amount' => $calculated['subtotal'],
                    'discount_percent' => $headerDiscPct,
                    'discount_amount' => $calculated['discount_total'],
                    'vat_amount' => $calculated['vat_total'],
                    'total_amount' => $calculated['total'],
                    'paid_amount' => $totalApplied,
                    'change_amount' => $totalChange,
                    'completed_at' => $completedAt,
                ]);
            } else {
                $sale = PosSale::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'receipt_no' => $receiptNo,
                    'pos_shift_id' => $shift->id,
                    'location_id' => $locationId,
                    'pos_table_id' => $options['pos_table_id'] ?? null,
                    'customer_id' => $customer?->id,
                    'cashier_user_id' => $cashier->id,
                    'waiter_user_id' => $options['waiter_user_id'] ?? null,
                    'status' => 'completed',
                    'subtotal_amount' => $calculated['subtotal'],
                    'discount_percent' => $headerDiscPct,
                    'discount_amount' => $calculated['discount_total'],
                    'vat_amount' => $calculated['vat_total'],
                    'total_amount' => $calculated['total'],
                    'paid_amount' => $totalApplied,
                    'change_amount' => $totalChange,
                    'completed_at' => $completedAt,
                ]);
            }

            // 1. Save Lines & Deduct FIFO Stock (direct item OR cocktail/tot recipe ingredients)
            $lineNo = 10000;
            $revenueCredits = []; // [glAccountId => amount]
            $discountDebits = []; // [glAccountId => amount]
            $vatCredits = [];     // [glAccountId => ['amount' => ..., 'base' => ..., 'vat_setup' => ...]]

            foreach ($calculated['lines'] as $cl) {
                /** @var Item $item */
                $item = $cl['item'];
                $lineCost = '0.0000';

                $recipe = ItemRecipe::withoutGlobalScopes()
                    ->with('lines')
                    ->where('company_id', $company->id)
                    ->where('item_id', $item->id)
                    ->where('is_active', true)
                    ->first();

                if ($recipe && $recipe->lines->isNotEmpty()) {
                    foreach ($recipe->lines as $rLine) {
                        $ingQty = Money::mul($cl['quantity'], $rLine->quantity);
                        $res = $this->itemPostingService->postItemMovement($company, [
                            'item_id' => $rLine->ingredient_item_id,
                            'location_id' => $locationId,
                            'entry_type' => 'sale',
                            'quantity' => Money::neg($ingQty),
                            'posting_date' => $postingDate,
                            'document_type' => 'POS Receipt',
                            'document_no' => $receiptNo,
                            'description' => "Recipe {$item->name} ({$receiptNo})",
                            'gen_bus_posting_group_id' => $genBusId,
                            'post_to_gl' => true,
                            'post_revenue' => false,
                            'allow_negative_stock' => true,
                        ], $cashier);
                        $lineCost = Money::add($lineCost, $res['fifo_cost']);
                    }
                } elseif ($item->item_type === 'inventory') {
                    $res = $this->itemPostingService->postItemMovement($company, [
                        'item_id' => $item->id,
                        'location_id' => $locationId,
                        'entry_type' => 'sale',
                        'unit_of_measure_code' => $cl['uom_code'],
                        'qty_per_unit_of_measure' => $cl['qty_per_uom'],
                        'quantity' => Money::neg($cl['quantity']),
                        'sales_amount' => $cl['net_amount'],
                        'discount_amount' => $cl['discount_net'],
                        'posting_date' => $postingDate,
                        'document_type' => 'POS Receipt',
                        'document_no' => $receiptNo,
                        'description' => "POS Sale: {$item->name}",
                        'gen_bus_posting_group_id' => $genBusId,
                        'post_to_gl' => true,
                        'post_revenue' => false,
                        'allow_negative_stock' => true,
                    ], $cashier);
                    $lineCost = $res['fifo_cost'];
                }

                PosSaleLine::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'pos_sale_id' => $sale->id,
                    'line_no' => $lineNo,
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'unit_of_measure_code' => $cl['uom_code'],
                    'qty_per_unit_of_measure' => $cl['qty_per_uom'],
                    'quantity' => $cl['quantity'],
                    'unit_price' => $cl['unit_price'],
                    'discount_percent' => $cl['discount_percent'],
                    'discount_amount' => $cl['discount_amount'],
                    'vat_percent' => $cl['vat_percent'],
                    'vat_amount' => $cl['vat_amount'],
                    'line_total' => $cl['line_total'],
                    'total_cost' => $lineCost,
                    'status' => 'active',
                ]);

                // Bucket Revenue, Discount & VAT for single atomic balanced G/L posting
                $genSetup = $this->postingGroupResolver->resolveGeneralPostingSetup(
                    $company,
                    $genBusId,
                    $item->gen_prod_posting_group_id
                );

                if (! $genSetup->sales_account_id) {
                    throw new AccountingException("Sales Account missing in General Posting Setup for item [{$item->no}].");
                }

                $salesAccId = $genSetup->sales_account_id;
                $discAccId = $genSetup->sales_line_disc_account_id;

                if (Money::gt($cl['discount_net'], '0') && $discAccId) {
                    $grossNet = Money::add($cl['net_amount'], $cl['discount_net']);
                    $revenueCredits[$salesAccId] = Money::add($revenueCredits[$salesAccId] ?? '0', $grossNet);
                    $discountDebits[$discAccId] = Money::add($discountDebits[$discAccId] ?? '0', $cl['discount_net']);
                } else {
                    $revenueCredits[$salesAccId] = Money::add($revenueCredits[$salesAccId] ?? '0', $cl['net_amount']);
                }

                if (Money::gt($cl['vat_amount'], '0')) {
                    $vatSetup = $this->postingGroupResolver->resolveVatPostingSetup(
                        $company,
                        $vatBusId,
                        $item->vat_prod_posting_group_id
                    );
                    if (! $vatSetup || ! $vatSetup->sales_vat_account_id) {
                        throw new AccountingException("VAT Posting Setup missing Sales VAT account for item [{$item->no}].");
                    }

                    $vatAccId = $vatSetup->sales_vat_account_id;
                    if (! isset($vatCredits[$vatAccId])) {
                        $vatCredits[$vatAccId] = [
                            'amount' => '0.0000',
                            'base' => '0.0000',
                            'vat_setup' => $vatSetup,
                        ];
                    }
                    $vatCredits[$vatAccId]['amount'] = Money::add($vatCredits[$vatAccId]['amount'], $cl['vat_amount']);
                    $vatCredits[$vatAccId]['base'] = Money::add($vatCredits[$vatAccId]['base'], $cl['net_amount']);
                }

                $lineNo += 10000;
            }

            // 2. Build Balanced G/L Lines (Split Tenders + Discounts + Revenue + VAT)
            $glLines = [];

            foreach ($validatedPayments as $vp) {
                PosPayment::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'pos_sale_id' => $sale->id,
                    'payment_method' => $vp['payment_method'],
                    'bank_account_id' => $vp['bank_account_id'],
                    'customer_id' => $vp['customer_id'],
                    'amount' => $vp['amount'],
                    'tendered_amount' => $vp['tendered_amount'],
                    'change_amount' => $vp['change_amount'],
                    'reference_no' => $vp['reference_no'],
                    'driver_code' => $vp['driver_code'],
                    'status' => 'posted',
                ]);

                if ($vp['payment_method'] === 'credit_tab') {
                    $cust = Customer::withoutGlobalScopes()->findOrFail($vp['customer_id']);
                    $glId = $this->postingGroupResolver->resolveCustomerReceivablesAccountId($company, $cust);
                    $glLines[] = [
                        'gl_account_id' => $glId,
                        'description' => "Credit Tab: {$cust->name} ({$receiptNo})",
                        'debit_amount' => $vp['amount'],
                        'credit_amount' => '0',
                        'source_type' => 'customer',
                        'source_no' => $cust->no,
                        'subledger_type' => 'customer',
                        'subledger_id' => $cust->id,
                        'allow_indirect' => true,
                    ];
                } else {
                    $bank = BankAccount::withoutGlobalScopes()->findOrFail($vp['bank_account_id']);
                    $glId = $this->postingGroupResolver->resolveBankGlAccountId($company, $bank);
                    $glLines[] = [
                        'gl_account_id' => $glId,
                        'description' => strtoupper($vp['payment_method'])." Receipt ({$receiptNo})".($vp['reference_no'] ? " [{$vp['reference_no']}]" : ''),
                        'debit_amount' => $vp['amount'],
                        'credit_amount' => '0',
                        'source_type' => 'bank_account',
                        'source_no' => $bank->no,
                        'subledger_type' => 'bank_account',
                        'subledger_id' => $bank->id,
                        'external_document_no' => $vp['reference_no'],
                        'allow_indirect' => true,
                    ];
                }
            }

            foreach ($discountDebits as $accId => $amt) {
                $glLines[] = [
                    'gl_account_id' => $accId,
                    'description' => "POS Discount ({$receiptNo})",
                    'debit_amount' => $amt,
                    'credit_amount' => '0',
                    'source_type' => 'pos',
                    'source_no' => $receiptNo,
                    'allow_indirect' => true,
                ];
            }

            foreach ($revenueCredits as $accId => $amt) {
                $glLines[] = [
                    'gl_account_id' => $accId,
                    'description' => "POS Sales ({$receiptNo})",
                    'debit_amount' => '0',
                    'credit_amount' => $amt,
                    'source_type' => 'pos',
                    'source_no' => $receiptNo,
                    'allow_indirect' => true,
                ];
            }

            foreach ($vatCredits as $accId => $bucket) {
                $vs = $bucket['vat_setup'];
                $glLines[] = [
                    'gl_account_id' => $accId,
                    'description' => "POS VAT Output ({$receiptNo})",
                    'debit_amount' => '0',
                    'credit_amount' => $bucket['amount'],
                    'source_type' => 'pos',
                    'source_no' => $receiptNo,
                    'allow_indirect' => true,
                    'vat_meta' => [
                        'type' => 'sale',
                        'vat_bus_posting_group_id' => $vs->vat_bus_posting_group_id,
                        'vat_prod_posting_group_id' => $vs->vat_prod_posting_group_id,
                        'base_amount' => $bucket['base'],
                        'vat_amount' => $bucket['amount'],
                        'vat_percent' => $vs->vat_percent,
                    ],
                ];
            }

            $posted = $this->glPostingService->postBatch($company, $glLines, [
                'posting_date' => $postingDate,
                'document_type' => 'POS Receipt',
                'document_no' => $receiptNo,
                'source_code' => 'POS',
            ], $cashier);

            $sale->update(['gl_register_id' => $posted['register']->id]);

            // Release table if bound
            if ($sale->pos_table_id) {
                PosTable::withoutGlobalScopes()->where('id', $sale->pos_table_id)->update(['status' => 'available']);
            }

            $sale = $sale->fresh(['lines', 'payments', 'table', 'cashier', 'customer']);
            event(new AfterPosCheckout($company, $sale, $cashier));

            return $sale;
        });
    }

    /**
     * Refund a completed sale cleanly:
     *  - Reverses ALL G/L Registers (revenue + COGS) tied to the receipt_no
     *  - Restores physical stock + FIFO open layers with post_to_gl => false (avoiding double G/L debit)
     */
    public function refundSale(Company $company, PosSale $sale, User $actor, string $reason): PosSale
    {
        if (! $this->permissionResolver->can($actor, $company, 'pos.sales.refund.process')) {
            throw new DomainException('You do not have permission to refund completed sales.');
        }

        if ($sale->status !== 'completed') {
            throw new DomainException("Sale [{$sale->receipt_no}] cannot be refunded (status: {$sale->status}).");
        }

        return DB::transaction(function () use ($company, $sale, $actor, $reason): PosSale {
            $registerIds = GlEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('document_no', $sale->receipt_no)
                ->where('reversed', false)
                ->pluck('gl_register_id')
                ->unique()
                ->all();

            foreach ($registerIds as $regId) {
                $reg = GlRegister::withoutGlobalScopes()->where('company_id', $company->id)->find($regId);
                if ($reg) {
                    $this->glPostingService->reverseRegister($company, $reg, Carbon::today(), $actor);
                }
            }

            // Restore physical stock & open FIFO layers without double-posting G/L
            foreach ($sale->lines()->where('status', 'active')->get() as $line) {
                $item = Item::withoutGlobalScopes()->find($line->item_id);
                if (! $item) {
                    continue;
                }

                $recipe = ItemRecipe::withoutGlobalScopes()
                    ->with('lines')
                    ->where('company_id', $company->id)
                    ->where('item_id', $item->id)
                    ->where('is_active', true)
                    ->first();

                if ($recipe && $recipe->lines->isNotEmpty()) {
                    foreach ($recipe->lines as $rLine) {
                        $ingQty = Money::mul($line->quantity, $rLine->quantity);
                        $this->itemPostingService->postItemMovement($company, [
                            'item_id' => $rLine->ingredient_item_id,
                            'location_id' => $sale->location_id,
                            'entry_type' => 'positive_adjmt',
                            'quantity' => $ingQty,
                            'posting_date' => Carbon::today(),
                            'document_type' => 'Refund',
                            'document_no' => 'REF-'.$sale->receipt_no,
                            'description' => "Refund restore: {$item->name}",
                            'post_to_gl' => false,
                        ], $actor);
                    }
                } elseif ($item->item_type === 'inventory') {
                    $baseQty = Money::mul($line->quantity, $line->qty_per_unit_of_measure);
                    $unitCost = Money::gt($baseQty, '0')
                        ? Money::div($line->total_cost, $baseQty)
                        : $item->unit_cost;

                    $this->itemPostingService->postItemMovement($company, [
                        'item_id' => $item->id,
                        'location_id' => $sale->location_id,
                        'entry_type' => 'positive_adjmt',
                        'unit_of_measure_code' => $line->unit_of_measure_code,
                        'qty_per_unit_of_measure' => $line->qty_per_unit_of_measure,
                        'quantity' => $line->quantity,
                        'unit_cost' => $unitCost,
                        'posting_date' => Carbon::today(),
                        'document_type' => 'Refund',
                        'document_no' => 'REF-'.$sale->receipt_no,
                        'description' => "Refund restore: {$item->name}",
                        'post_to_gl' => false,
                    ], $actor);
                }
            }

            $sale->payments()->update(['status' => 'reversed']);
            $sale->update([
                'status' => 'refunded',
                'voided_by_user_id' => $actor->id,
                'void_reason' => trim($reason) ?: 'Customer refund',
            ]);

            $this->auditService->log($company, $actor, 'pos', 'sale_refund', $sale, null, ['reason' => $reason]);

            return $sale->fresh(['lines', 'payments']);
        });
    }

    /**
     * Calculate exact VAT-inclusive Kenyan bar totals per line.
     *
     * @param  array<int, array<string, mixed>>  $cartLines
     * @return array{lines: array<int, array<string, mixed>>, subtotal: string, discount_total: string, vat_total: string, total: string}
     */
    public function calculateCart(Company $company, array $cartLines, float $headerDiscPct = 0): array
    {
        $vatBusId = VatBusPostingGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->value('id');

        $out = [];
        $subtotal = '0.0000';
        $discountTotal = '0.0000';
        $vatTotal = '0.0000';
        $total = '0.0000';

        foreach ($cartLines as $row) {
            /** @var Item $item */
            $item = Item::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->findOrFail($row['item_id']);

            $qty = Money::normalize($row['quantity'] ?? 1);
            if (Money::lt($qty, '0') || Money::isZero($qty)) {
                throw new DomainException("Invalid quantity for [{$item->name}].");
            }

            $uomCode = (string) ($row['unit_of_measure_code'] ?? $item->base_unit_of_measure);
            $qtyPerUom = Money::normalize($row['qty_per_unit_of_measure'] ?? 1);
            $unitPrice = Money::round2($row['unit_price'] ?? $item->unit_price);
            $discPct = Money::normalize(max($headerDiscPct, (float) ($row['discount_percent'] ?? 0)));

            $lineGross = Money::round2(Money::mul($qty, $unitPrice));
            $lineDisc = Money::round2(Money::div(Money::mul($lineGross, $discPct), '100'));
            $lineTotal = Money::round2(Money::sub($lineGross, $lineDisc));

            $vatSetup = $this->postingGroupResolver->resolveVatPostingSetup($company, $vatBusId, $item->vat_prod_posting_group_id);
            $vatPct = $vatSetup ? Money::normalize($vatSetup->vat_percent) : '0.0000';
            $vatFactor = Money::add('1', Money::div($vatPct, '100'));

            // Guarantee lineNet + lineVat === lineTotal exactly at 2dp
            $lineNet = Money::round2(Money::div($lineTotal, $vatFactor));
            $lineVat = Money::round2(Money::sub($lineTotal, $lineNet));
            $discNet = Money::round2(Money::div($lineDisc, $vatFactor));

            $out[] = [
                'item' => $item,
                'uom_code' => $uomCode,
                'qty_per_uom' => $qtyPerUom,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'discount_percent' => $discPct,
                'discount_amount' => $lineDisc,
                'discount_net' => $discNet,
                'vat_percent' => $vatPct,
                'vat_amount' => $lineVat,
                'net_amount' => $lineNet,
                'line_total' => $lineTotal,
            ];

            $subtotal = Money::add($subtotal, $lineGross);
            $discountTotal = Money::add($discountTotal, $lineDisc);
            $vatTotal = Money::add($vatTotal, $lineVat);
            $total = Money::add($total, $lineTotal);
        }

        return [
            'lines' => $out,
            'subtotal' => Money::round2($subtotal),
            'discount_total' => Money::round2($discountTotal),
            'vat_total' => Money::round2($vatTotal),
            'total' => Money::round2($total),
        ];
    }
}
