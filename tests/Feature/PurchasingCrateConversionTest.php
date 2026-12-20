<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\VatEntry;
use App\Modules\Accounting\Models\VendorLedgerEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchasingService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingCrateConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_receiving_crate_po_converts_to_base_bottles_and_posts_vat_and_ap(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($cronus);

        $po = PurchaseOrder::where('company_id', $cronus->id)->where('status', 'draft')->firstOrFail();
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();
        $itemPosting = app(ItemPostingService::class);

        $tuskerBefore = $itemPosting->stockOnHand($cronus, $tusker->id, $po->location_id);

        // Seeded PO has 4 x CRATE-25 of Tusker = +100 base bottles!
        $invoiced = app(PurchasingService::class)->receiveAndPostInvoice($cronus, $po, $admin, 'EABL-INV-99');

        $this->assertSame('invoiced', $invoiced->status);
        $this->assertSame('EABL-INV-99', $invoiced->vendor_invoice_no);

        $tuskerAfter = $itemPosting->stockOnHand($cronus, $tusker->id, $po->location_id);
        $this->assertTrue(Money::eq(Money::sub($tuskerAfter, $tuskerBefore), '100.0000'));

        // Vendor A/P Ledger & Purchase VAT Input entries created
        $this->assertGreaterThan(0, VendorLedgerEntry::withoutGlobalScopes()->where('document_no', $po->po_no)->count());
        $this->assertSame(1, VatEntry::withoutGlobalScopes()->where('document_no', $po->po_no)->where('type', 'purchase')->count());

        $this->assertTrue(app(FinancialReportService::class)->trialBalance($cronus, Carbon::today())['is_balanced']);
        $this->assertTrue(app(FinancialReportService::class)->balanceSheet($cronus, Carbon::today())['is_balanced']);
    }
}
