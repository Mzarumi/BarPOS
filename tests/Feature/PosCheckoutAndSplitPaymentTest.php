<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\VatEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCheckoutAndSplitPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Company $cronus;

    private User $cashier;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $this->admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($this->cronus);
    }

    public function test_split_cash_and_manual_mpesa_sale_posts_balanced_gl_and_subledgers(): void
    {
        $shiftService = app(ShiftService::class);
        $checkout = app(PosCheckoutService::class);
        $itemPosting = app(ItemPostingService::class);
        $reports = app(FinancialReportService::class);

        $loc = Location::where('code', 'MAIN-BAR')->firstOrFail();
        $till = BankAccount::where('no', 'TILL-01')->firstOrFail();
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();

        $beforeStock = $itemPosting->stockOnHand($this->cronus, $tusker->id, $loc->id);
        $shift = $shiftService->openShift($this->cronus, $this->cashier, $loc, $till, 5000);

        // 4 x Tusker @ 250 = 1,000 gross; 5% discount = 50 -> 950 total due (Cashier max is 5%)
        $sale = $checkout->completeSale($this->cronus, $shift, [
            ['item_id' => $tusker->id, 'quantity' => 4, 'unit_price' => 250],
        ], [
            ['driver_code' => 'cash', 'amount' => 450, 'tendered_amount' => 500], // change = 50
            ['driver_code' => 'mpesa_manual', 'amount' => 500, 'reference_no' => 'SLK98XYZ12'],
        ], $this->cashier, [
            'discount_percent' => 5,
        ]);

        $this->assertSame('completed', $sale->status);
        $this->assertTrue(Money::eq($sale->total_amount, '950.0000'));
        $this->assertTrue(Money::eq($sale->change_amount, '50.0000'));
        $this->assertCount(2, $sale->payments);

        // Stock reduced by 4
        $afterStock = $itemPosting->stockOnHand($this->cronus, $tusker->id, $loc->id);
        $this->assertTrue(Money::eq(Money::sub($beforeStock, $afterStock), '4.0000'));

        // Bank ledger entries created for Cash & M-Pesa (with ref)
        $bankEntries = BankAccountLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $this->cronus->id)
            ->where('document_no', $sale->receipt_no)
            ->get();
        $this->assertCount(2, $bankEntries);
        $this->assertTrue($bankEntries->contains(fn ($e) => $e->external_document_no === 'SLK98XYZ12'));

        // VAT entry created
        $this->assertSame(1, VatEntry::withoutGlobalScopes()->where('document_no', $sale->receipt_no)->count());

        // Trial Balance strictly balanced!
        $tb = $reports->trialBalance($this->cronus, Carbon::today());
        $this->assertTrue($tb['is_balanced']);
        $this->assertTrue($reports->balanceSheet($this->cronus, Carbon::today())['is_balanced']);
    }

    public function test_cashier_discount_above_role_constraint_is_blocked(): void
    {
        $shift = app(ShiftService::class)->openShift(
            $this->cronus,
            $this->cashier,
            Location::where('code', 'MAIN-BAR')->firstOrFail(),
            BankAccount::where('no', 'TILL-01')->firstOrFail(),
            2000
        );
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('exceeds your role');

        app(PosCheckoutService::class)->completeSale($this->cronus, $shift, [
            ['item_id' => $tusker->id, 'quantity' => 2, 'unit_price' => 250],
        ], [
            ['driver_code' => 'cash', 'amount' => 450, 'tendered_amount' => 450],
        ], $this->cashier, ['discount_percent' => 10]); // Cashier max is 5%!
    }

    public function test_refund_reverses_gl_registers_and_restores_stock_without_double_posting(): void
    {
        $shift = app(ShiftService::class)->openShift(
            $this->cronus,
            $this->admin,
            Location::where('code', 'MAIN-BAR')->firstOrFail(),
            BankAccount::where('no', 'TILL-01')->firstOrFail(),
            1000
        );
        $loc = Location::where('code', 'MAIN-BAR')->firstOrFail();
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();
        $itemPosting = app(ItemPostingService::class);
        $reports = app(FinancialReportService::class);

        $stockBefore = $itemPosting->stockOnHand($this->cronus, $tusker->id, $loc->id);
        $valBefore = $itemPosting->stockValuation($this->cronus, $tusker->id, $loc->id);

        $sale = app(PosCheckoutService::class)->completeSale($this->cronus, $shift, [
            ['item_id' => $tusker->id, 'quantity' => 5, 'unit_price' => 250],
        ], [
            ['driver_code' => 'cash', 'amount' => 1250, 'tendered_amount' => 1250],
        ], $this->admin);

        // Cashier cannot refund
        try {
            app(PosCheckoutService::class)->refundSale($this->cronus, $sale, $this->cashier, 'Test');
            $this->fail('Cashier must not be allowed to refund.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Admin refunds
        $refunded = app(PosCheckoutService::class)->refundSale($this->cronus, $sale, $this->admin, 'Wrong order');
        $this->assertSame('refunded', $refunded->status);
        $this->assertTrue(Money::eq($itemPosting->stockOnHand($this->cronus, $tusker->id, $loc->id), $stockBefore));
        $this->assertTrue(Money::eq($itemPosting->stockValuation($this->cronus, $tusker->id, $loc->id), $valBefore));

        // Original G/L entries are marked reversed & Trial Balance remains exact
        $this->assertSame(0, GlEntry::withoutGlobalScopes()->where('document_no', $sale->receipt_no)->where('reversed', false)->count());
        $this->assertTrue($reports->trialBalance($this->cronus, Carbon::today())['is_balanced']);
        $this->assertTrue($reports->balanceSheet($this->cronus, Carbon::today())['is_balanced']);
    }
}
