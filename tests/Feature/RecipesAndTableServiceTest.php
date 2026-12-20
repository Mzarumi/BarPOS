<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipesAndTableServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipe_pour_deducts_exact_spirit_fraction_and_mixer_from_stock(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($cronus);

        $loc = Location::where('code', 'MAIN-BAR')->firstOrFail();
        $till = BankAccount::where('no', 'TILL-01')->firstOrFail();
        $itemPosting = app(ItemPostingService::class);

        $jamesonCoke = Item::where('no', 'ITM-5001')->firstOrFail(); // 0.04 Jameson + 1 Coke
        $jameson = Item::where('no', 'ITM-2001')->firstOrFail();
        $coke = Item::where('no', 'ITM-4001')->firstOrFail();

        $jBefore = $itemPosting->stockOnHand($cronus, $jameson->id, $loc->id);
        $cBefore = $itemPosting->stockOnHand($cronus, $coke->id, $loc->id);

        $shift = app(ShiftService::class)->openShift($cronus, $admin, $loc, $till, 1000);

        // Sell 5 glasses -> deducts 0.20 Jameson bottles & 5 Coke bottles!
        $sale = app(PosCheckoutService::class)->completeSale($cronus, $shift, [
            ['item_id' => $jamesonCoke->id, 'quantity' => 5, 'unit_price' => 350],
        ], [
            ['driver_code' => 'cash', 'amount' => 1750, 'tendered_amount' => 1750],
        ], $admin);

        $this->assertTrue(Money::eq(Money::sub($jBefore, $itemPosting->stockOnHand($cronus, $jameson->id, $loc->id)), '0.2000'));
        $this->assertTrue(Money::eq(Money::sub($cBefore, $itemPosting->stockOnHand($cronus, $coke->id, $loc->id)), '5.0000'));
        $this->assertTrue(Money::gt($sale->lines->first()->total_cost, '0'));
        $this->assertTrue(app(FinancialReportService::class)->trialBalance($cronus, Carbon::today())['is_balanced']);
    }

    public function test_open_table_order_transfer_and_final_settlement(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        app(CompanyContext::class)->set($cronus);

        $loc = Location::where('code', 'MAIN-BAR')->firstOrFail();
        $till = BankAccount::where('no', 'TILL-01')->firstOrFail();
        $t1 = PosTable::where('code', 'T1')->firstOrFail();
        $vip1 = PosTable::where('code', 'VIP-1')->firstOrFail();
        $tusker = Item::where('no', 'ITM-1001')->firstOrFail();
        $checkout = app(PosCheckoutService::class);

        $openSale = $checkout->saveOpenTableOrder($cronus, null, $t1, $loc, [
            ['item_id' => $tusker->id, 'quantity' => 2, 'unit_price' => 250],
        ], $admin);

        $this->assertSame('occupied', $t1->fresh()->status);

        // Transfer T1 -> VIP-1
        $checkout->transferTableOrder($cronus, $openSale, $vip1, $admin);
        $this->assertSame('available', $t1->fresh()->status);
        $this->assertSame('occupied', $vip1->fresh()->status);

        // Settle bill -> frees VIP-1
        $shift = app(ShiftService::class)->openShift($cronus, $admin, $loc, $till, 1000);
        $settled = $checkout->completeSale($cronus, $shift, [
            ['item_id' => $tusker->id, 'quantity' => 2, 'unit_price' => 250],
        ], [
            ['driver_code' => 'cash', 'amount' => 500, 'tendered_amount' => 500],
        ], $admin, ['existing_sale_id' => $openSale->id, 'pos_table_id' => $vip1->id]);

        $this->assertSame('completed', $settled->status);
        $this->assertSame($openSale->receipt_no, $settled->receipt_no);
        $this->assertSame('available', $vip1->fresh()->status);
    }
}
