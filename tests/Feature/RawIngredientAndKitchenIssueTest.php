<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Inventory\ItemLedgerViewer;
use App\Models\User;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RawIngredientAndKitchenIssueTest extends TestCase
{
    use RefreshDatabase;

    private function seedCronus(): array
    {
        $this->seed(DatabaseSeeder::class);
        $company = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();

        return [$company, $admin];
    }

    public function test_raw_ingredients_are_visible_in_inventory_but_hidden_on_pos(): void
    {
        [$company, $admin] = $this->seedCronus();

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $company->id])
            ->get('/inventory/ledger')
            ->assertOk()
            ->assertSee('Maize Flour (Unga)')
            ->assertSee('Store / Raw Only')
            ->assertSee('Kitchen Issue');

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $company->id])
            ->get('/pos')
            ->assertOk()
            ->assertDontSee('Maize Flour (Unga)')
            ->assertDontSee('Raw Kitchen Ingredients');
    }

    public function test_creating_raw_ingredient_with_opening_stock_via_livewire(): void
    {
        [$company, $admin] = $this->seedCronus();
        $loc = Location::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MAIN-BAR')->firstOrFail();

        $this->actingAs($admin)->withSession(['active_company_id' => $company->id]);
        app(CompanyContext::class)->set($company);

        Livewire::test(ItemLedgerViewer::class)
            ->call('openCreateItemModal', 'raw_ingredient')
            ->set('newItemNo', 'RAW-2099')
            ->set('newItemName', 'Tomato Paste Bulk')
            ->set('newBaseUom', 'KG')
            ->set('newUnitCost', '320')
            ->set('newOpeningQty', '10')
            ->set('newOpeningLocationId', $loc->id)
            ->call('createItem')
            ->assertHasNoErrors()
            ->assertSee('RAW-2099');

        $created = Item::withoutGlobalScopes()->where('company_id', $company->id)->where('no', 'RAW-2099')->first();
        $this->assertNotNull($created);
        $this->assertFalse($created->is_pos_visible);

        $onHand = app(ItemPostingService::class)->stockOnHand($company, $created->id);
        $this->assertEqualsWithDelta(10.0, (float) $onHand, 0.01);

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $company->id])
            ->get('/pos')
            ->assertOk()
            ->assertDontSee('Tomato Paste Bulk');
    }

    public function test_kitchen_issue_consumption_debits_cogs_5150_not_breakage_5210(): void
    {
        [$company, $admin] = $this->seedCronus();
        $flour = Item::withoutGlobalScopes()->where('company_id', $company->id)->where('no', 'RAW-1001')->firstOrFail();
        $loc = Location::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MAIN-BAR')->firstOrFail();

        $beforeQty = (float) app(ItemPostingService::class)->stockOnHand($company, $flour->id);

        app(CompanyContext::class)->forCompany($company, function () use ($company, $admin, $flour, $loc): void {
            app(ItemPostingService::class)->postItemMovement($company, [
                'item_id' => $flour->id,
                'location_id' => $loc->id,
                'entry_type' => 'consumption',
                'quantity' => 5,
                'posting_date' => Carbon::today(),
                'document_no' => 'KIT-TEST-001',
                'description' => 'Issued to chef for ugali',
            ], $admin);
        });

        $afterQty = (float) app(ItemPostingService::class)->stockOnHand($company, $flour->id);
        $this->assertEqualsWithDelta($beforeQty - 5.0, $afterQty, 0.01);

        $entries = GlEntry::withoutGlobalScopes()
            ->with('account')
            ->where('company_id', $company->id)
            ->where('document_no', 'KIT-TEST-001')
            ->get();

        $this->assertCount(2, $entries);
        $debitEntry = $entries->firstWhere('debit_amount', '>', 0);
        $creditEntry = $entries->firstWhere('credit_amount', '>', 0);

        $this->assertSame('5150', $debitEntry->account->no);
        $this->assertSame('1330', $creditEntry->account->no);
        $this->assertEqualsWithDelta(475.0, (float) $debitEntry->debit_amount, 0.01);

        $tb = app(FinancialReportService::class)->trialBalance($company, Carbon::today());
        $this->assertTrue($tb['is_balanced']);
    }
}
