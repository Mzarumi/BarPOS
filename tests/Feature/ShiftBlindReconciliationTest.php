<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftBlindReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shift_shortage_variance_posts_to_gl_6140_and_requires_supervisor_approval(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $owner = User::where('email', 'owner@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($cronus);

        $shiftService = app(ShiftService::class);
        $loc = Location::where('code', 'MAIN-BAR')->firstOrFail();
        $till = BankAccount::where('no', 'TILL-01')->firstOrFail();
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();

        $shift = $shiftService->openShift($cronus, $cashier, $loc, $till, 5000);

        // Cash sale of 1,000 -> expected cash = 6,000
        app(PosCheckoutService::class)->completeSale($cronus, $shift, [
            ['item_id' => $tusker->id, 'quantity' => 4, 'unit_price' => 250],
        ], [
            ['driver_code' => 'cash', 'amount' => 1000, 'tendered_amount' => 1000],
        ], $cashier);

        // Blind close with 5,800 counted -> shortage of -200
        $closed = $shiftService->closeShift($cronus, $shift, 5800, $cashier, 'Short by 200');
        $this->assertSame('closed', $closed->status);
        $this->assertTrue(Money::eq($closed->expected_cash, '6000.0000'));
        $this->assertTrue(Money::eq($closed->cash_variance, '-200.0000'));
        $this->assertNotNull($closed->variance_gl_register_id);

        // Variance G/L entries hit account 6140 (Cash Over/Short)
        $varEntries = GlEntry::withoutGlobalScopes()
            ->with('account')
            ->where('gl_register_id', $closed->variance_gl_register_id)
            ->get();
        $this->assertTrue($varEntries->contains(fn ($e) => $e->account->no === '6140' && Money::eq($e->debit_amount, '200.0000')));

        // Cashier cannot self-approve variance
        try {
            $shiftService->approveShiftVariance($cronus, $closed, $cashier);
            $this->fail('Cashier must not approve shift variance.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Owner approves variance
        $approved = $shiftService->approveShiftVariance($cronus, $closed, $owner);
        $this->assertSame('approved', $approved->status);
        $this->assertSame($owner->id, $approved->approved_by_user_id);

        $this->assertTrue(app(FinancialReportService::class)->trialBalance($cronus, Carbon::today())['is_balanced']);
    }
}
