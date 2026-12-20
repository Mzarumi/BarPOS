<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlItemLedgerRelation;
use App\Modules\Accounting\Models\VatBusPostingGroup;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemApplicationEntry;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemLedgerAndFifoCostingTest extends TestCase
{
    use RefreshDatabase;

    private Company $cronus;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $this->admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($this->cronus);
    }

    public function test_fifo_cost_application_across_multiple_purchase_layers_and_gl_links(): void
    {
        $itemPosting = app(ItemPostingService::class);
        $item = Item::where('no', 'ITM-1001')->firstOrFail();
        // Use VIP-LOUNGE? First add inventory posting setup? No, use COLD-STORE (starts at 0 stock!)
        $coldStore = Location::where('code', 'COLD-STORE')->firstOrFail();
        $mpesa = BankAccount::where('no', 'MPESA-TILL')->firstOrFail();
        $gbWalkin = GenBusPostingGroup::where('code', 'WALKIN-POS')->firstOrFail();
        $vbDom = VatBusPostingGroup::where('code', 'DOMESTIC')->firstOrFail();

        // Layer 1: Purchase 10 @ KES 150 = 1,500
        $p1 = $itemPosting->postItemMovement($this->cronus, [
            'item_id' => $item->id,
            'location_id' => $coldStore->id,
            'entry_type' => 'purchase',
            'quantity' => 10,
            'unit_cost' => 150,
            'posting_date' => Carbon::today()->subDays(5),
            'document_no' => 'PI-FIFO-1',
        ], $this->admin);

        // Layer 2: Purchase 10 @ KES 200 = 2,000
        $p2 = $itemPosting->postItemMovement($this->cronus, [
            'item_id' => $item->id,
            'location_id' => $coldStore->id,
            'entry_type' => 'purchase',
            'quantity' => 10,
            'unit_cost' => 200,
            'posting_date' => Carbon::today()->subDays(3),
            'document_no' => 'PI-FIFO-2',
        ], $this->admin);

        // Sale of 15 units -> MUST consume 10@150 (1,500) + 5@200 (1,000) = KES 2,500 exact FIFO COGS
        $sale = $itemPosting->postItemMovement($this->cronus, [
            'item_id' => $item->id,
            'location_id' => $coldStore->id,
            'entry_type' => 'sale',
            'quantity' => -15,
            'sales_amount' => 3232.76,
            'vat_amount' => 517.24,
            'posting_date' => Carbon::today(),
            'document_no' => 'POS-FIFO-1',
            'bank_account_id' => $mpesa->id,
            'gen_bus_posting_group_id' => $gbWalkin->id,
            'vat_bus_posting_group_id' => $vbDom->id,
            'post_revenue' => true,
        ], $this->admin);

        $this->assertTrue(Money::eq($sale['fifo_cost'], '2500.0000'));

        // Verify inbound layer 1 closed and layer 2 has 5 remaining
        $layer1 = ItemLedgerEntry::withoutGlobalScopes()->findOrFail($p1['item_ledger_entry']->id);
        $layer2 = ItemLedgerEntry::withoutGlobalScopes()->findOrFail($p2['item_ledger_entry']->id);
        $this->assertFalse($layer1->open);
        $this->assertTrue(Money::eq($layer1->remaining_quantity, '0.0000'));
        $this->assertTrue($layer2->open);
        $this->assertTrue(Money::eq($layer2->remaining_quantity, '5.0000'));

        // Verify stock on hand & remaining FIFO valuation = 5 * 200 = 1,000
        $this->assertTrue(Money::eq($itemPosting->stockOnHand($this->cronus, $item->id, $coldStore->id), '5.0000'));
        $this->assertTrue(Money::eq($itemPosting->stockValuation($this->cronus, $item->id, $coldStore->id), '1000.0000'));

        // Verify Item Application Entries
        $apps = ItemApplicationEntry::withoutGlobalScopes()
            ->where('outbound_item_ledger_entry_id', $sale['item_ledger_entry']->id)
            ->get();
        $this->assertCount(2, $apps);

        // Verify G/L - Item Ledger Relations bridge exists
        $relations = GlItemLedgerRelation::withoutGlobalScopes()
            ->where('value_entry_id', $sale['value_entry']->id)
            ->get();
        $this->assertNotEmpty($relations);

        // Verify Trial Balance & Find Entries
        $reports = app(FinancialReportService::class);
        $this->assertTrue($reports->trialBalance($this->cronus, Carbon::today())['is_balanced']);

        $found = $reports->findEntries($this->cronus, 'POS-FIFO-1');
        $this->assertSame(5, $found['gl_entries']->count()); // COGS, Inv, Bank, Sales, VAT
        $this->assertSame(1, $found['item_ledger_entries']->count());
        $this->assertSame(1, $found['value_entries']->count());
        $this->assertSame(1, $found['bank_entries']->count());
        $this->assertSame(1, $found['vat_entries']->count());
    }

    public function test_negative_adjustment_wastage_posts_to_inventory_adjustment_account(): void
    {
        $itemPosting = app(ItemPostingService::class);
        $item = Item::where('no', 'ITM-1002')->firstOrFail();
        $mainBar = Location::where('code', 'MAIN-BAR')->firstOrFail();

        $res = $itemPosting->postItemMovement($this->cronus, [
            'item_id' => $item->id,
            'location_id' => $mainBar->id,
            'entry_type' => 'negative_adjmt',
            'quantity' => -2,
            'posting_date' => Carbon::today(),
            'document_no' => 'WASTAGE-001',
        ], $this->admin);

        $glEntries = GlEntry::withoutGlobalScopes()
            ->with('account')
            ->where('company_id', $this->cronus->id)
            ->where('document_no', 'WASTAGE-001')
            ->get();

        $this->assertCount(2, $glEntries);
        $this->assertTrue($glEntries->contains(fn ($e) => $e->account->no === '5210' && Money::gt($e->debit_amount, '0')));
        $this->assertTrue($glEntries->contains(fn ($e) => $e->account->no === '1310' && Money::gt($e->credit_amount, '0')));
        $this->assertNotNull($res['gl_register']);
    }
}
