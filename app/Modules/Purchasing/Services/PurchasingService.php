<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Accounting\Services\PostingGroupResolver;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class PurchasingService
{
    public function __construct(
        private readonly NoSeriesService $noSeriesService,
        private readonly ItemPostingService $itemPostingService,
        private readonly GlPostingService $glPostingService,
        private readonly PostingGroupResolver $postingGroupResolver,
        private readonly PermissionResolver $permissionResolver,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array{vendor_id: int, location_id: int, order_date?: string, expected_date?: string|null, vendor_invoice_no?: string|null, notes?: string|null}  $header
     * @param  array<int, array{item_id: int, unit_of_measure_code?: string, qty_per_unit_of_measure?: string|int|float, quantity_ordered: string|int|float, unit_cost: string|int|float, vat_percent?: string|int|float}>  $lines
     */
    public function createPurchaseOrder(Company $company, array $header, array $lines, User $actor): PurchaseOrder
    {
        if (! $this->permissionResolver->can($actor, $company, 'purchasing.orders.create')) {
            throw new DomainException('You do not have permission to create Purchase Orders.');
        }

        if (empty($lines)) {
            throw new DomainException('Purchase Order must contain at least one line.');
        }

        return DB::transaction(function () use ($company, $header, $lines, $actor): PurchaseOrder {
            Vendor::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($header['vendor_id']);
            Location::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($header['location_id']);

            $orderDate = isset($header['order_date']) ? Carbon::parse($header['order_date']) : Carbon::today();
            $poNo = $this->noSeriesService->nextNumber($company, 'PI', $orderDate);

            $subtotal = '0.0000';
            $vatTotal = '0.0000';
            $prepared = [];

            foreach ($lines as $l) {
                $item = Item::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($l['item_id']);
                $qty = Money::normalize($l['quantity_ordered']);
                $unitCost = Money::round2($l['unit_cost']);
                $vatPct = Money::normalize($l['vat_percent'] ?? 0);

                $lineSub = Money::round2(Money::mul($qty, $unitCost));
                $lineVat = Money::round2(Money::div(Money::mul($lineSub, $vatPct), '100'));
                $lineTot = Money::round2(Money::add($lineSub, $lineVat));

                $subtotal = Money::add($subtotal, $lineSub);
                $vatTotal = Money::add($vatTotal, $lineVat);

                $prepared[] = [
                    'item' => $item,
                    'uom_code' => (string) ($l['unit_of_measure_code'] ?? $item->base_unit_of_measure),
                    'qty_per_uom' => Money::normalize($l['qty_per_unit_of_measure'] ?? 1),
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'vat_percent' => $vatPct,
                    'line_total' => $lineTot,
                ];
            }

            $po = PurchaseOrder::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'po_no' => $poNo,
                'vendor_id' => $header['vendor_id'],
                'location_id' => $header['location_id'],
                'order_date' => $orderDate->toDateString(),
                'expected_date' => ! empty($header['expected_date']) ? Carbon::parse($header['expected_date'])->toDateString() : null,
                'vendor_invoice_no' => $header['vendor_invoice_no'] ?? null,
                'status' => 'draft',
                'subtotal_amount' => Money::round2($subtotal),
                'vat_amount' => Money::round2($vatTotal),
                'total_amount' => Money::round2(Money::add($subtotal, $vatTotal)),
                'created_by_user_id' => $actor->id,
                'notes' => $header['notes'] ?? null,
            ]);

            $lineNo = 10000;
            foreach ($prepared as $row) {
                PurchaseOrderLine::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'purchase_order_id' => $po->id,
                    'line_no' => $lineNo,
                    'item_id' => $row['item']->id,
                    'unit_of_measure_code' => $row['uom_code'],
                    'qty_per_unit_of_measure' => $row['qty_per_uom'],
                    'quantity_ordered' => $row['qty'],
                    'quantity_received' => '0.0000',
                    'unit_cost' => $row['unit_cost'],
                    'vat_percent' => $row['vat_percent'],
                    'line_total' => $row['line_total'],
                ]);
                $lineNo += 10000;
            }

            return $po->fresh(['lines.item', 'vendor', 'location']);
        });
    }

    /**
     * Receive goods (converting crates/packs into base bottles) and post Purchase Invoice to A/P + Inventory Asset + Input VAT.
     */
    public function receiveAndPostInvoice(
        Company $company,
        PurchaseOrder $po,
        User $actor,
        ?string $vendorInvoiceNo = null,
    ): PurchaseOrder {
        if (
            ! $this->permissionResolver->can($actor, $company, 'purchasing.orders.receive')
            && ! $this->permissionResolver->can($actor, $company, 'purchasing.invoices.post')
        ) {
            throw new DomainException('You do not have permission to receive or post purchase invoices.');
        }

        if ($po->status !== 'draft') {
            throw new DomainException("Purchase Order [{$po->po_no}] is already {$po->status}.");
        }

        return DB::transaction(function () use ($company, $po, $actor, $vendorInvoiceNo): PurchaseOrder {
            $vendor = Vendor::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($po->vendor_id);
            $lastRegId = null;

            foreach ($po->lines()->with('item')->get() as $line) {
                $qtyPerUom = Money::normalize($line->qty_per_unit_of_measure);
                $baseUnitCost = Money::div($line->unit_cost, $qtyPerUom);

                $res = $this->itemPostingService->postItemMovement($company, [
                    'item_id' => $line->item_id,
                    'location_id' => $po->location_id,
                    'entry_type' => 'purchase',
                    'unit_of_measure_code' => $line->unit_of_measure_code,
                    'qty_per_unit_of_measure' => $qtyPerUom,
                    'quantity' => $line->quantity_ordered,
                    'unit_cost' => $baseUnitCost,
                    'posting_date' => Carbon::today(),
                    'document_type' => 'Purchase Invoice',
                    'document_no' => $po->po_no,
                    'description' => "PO {$po->po_no}: {$line->item->name} ({$line->quantity_ordered} {$line->unit_of_measure_code})",
                    'vendor_id' => $vendor->id,
                    'gen_bus_posting_group_id' => $vendor->gen_bus_posting_group_id,
                ], $actor);

                $line->update(['quantity_received' => $line->quantity_ordered]);
                $lastRegId = $res['gl_register']?->id ?? $lastRegId;
            }

            // Post Input VAT (if any) to VAT Input Receivable + Vendor A/P
            if (Money::gt($po->vat_amount, '0')) {
                $firstItem = $po->lines()->with('item')->first()?->item;
                $vatSetup = $this->postingGroupResolver->resolveVatPostingSetup(
                    $company,
                    $vendor->vat_bus_posting_group_id,
                    $firstItem?->vat_prod_posting_group_id
                );
                if (! $vatSetup || ! $vatSetup->purchase_vat_account_id) {
                    throw new AccountingException('VAT Posting Setup is missing Purchase VAT Input Account.');
                }

                $payablesGlId = $this->postingGroupResolver->resolveVendorPayablesAccountId($company, $vendor);
                $vatPost = $this->glPostingService->postBatch($company, [
                    [
                        'gl_account_id' => $vatSetup->purchase_vat_account_id,
                        'description' => "Purchase VAT Input: {$po->po_no}",
                        'debit_amount' => $po->vat_amount,
                        'credit_amount' => '0',
                        'source_type' => 'vendor',
                        'source_no' => $vendor->no,
                        'allow_indirect' => true,
                        'vat_meta' => [
                            'type' => 'purchase',
                            'vat_bus_posting_group_id' => $vatSetup->vat_bus_posting_group_id,
                            'vat_prod_posting_group_id' => $vatSetup->vat_prod_posting_group_id,
                            'base_amount' => $po->subtotal_amount,
                            'vat_amount' => $po->vat_amount,
                            'vat_percent' => $vatSetup->vat_percent,
                        ],
                    ],
                    [
                        'gl_account_id' => $payablesGlId,
                        'description' => "A/P VAT: {$po->po_no}",
                        'debit_amount' => '0',
                        'credit_amount' => $po->vat_amount,
                        'source_type' => 'vendor',
                        'source_no' => $vendor->no,
                        'subledger_type' => 'vendor',
                        'subledger_id' => $vendor->id,
                        'allow_indirect' => true,
                    ],
                ], [
                    'posting_date' => Carbon::today(),
                    'document_type' => 'Purchase Invoice',
                    'document_no' => $po->po_no,
                    'source_code' => 'PURCH',
                ], $actor);

                $lastRegId = $vatPost['register']->id;
            }

            $po->update([
                'status' => 'invoiced',
                'vendor_invoice_no' => $vendorInvoiceNo ?: $po->vendor_invoice_no,
                'received_at' => now(),
                'gl_register_id' => $lastRegId,
            ]);

            $this->auditService->log($company, $actor, 'purchasing', 'po_receive_invoice', $po);

            return $po->fresh(['lines.item', 'vendor', 'location']);
        });
    }
}
