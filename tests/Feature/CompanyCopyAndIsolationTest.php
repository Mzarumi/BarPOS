<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlItemLedgerRelation;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Company\Services\CompanyCopyService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ValueEntry;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyCopyAndIsolationTest extends TestCase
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
    }

    public function test_cronus_demo_seeds_balanced_financials(): void
    {
        $reports = app(FinancialReportService::class);
        $tb = $reports->trialBalance($this->cronus, Carbon::today());
        $bs = $reports->balanceSheet($this->cronus, Carbon::today());

        $this->assertTrue($tb['is_balanced']);
        $this->assertTrue($bs['is_balanced']);
        $this->assertGreaterThan(0, GlEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count());
        $this->assertGreaterThan(0, ItemLedgerEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count());
    }

    public function test_copy_blank_setup_only_and_full_data_modes(): void
    {
        $copyService = app(CompanyCopyService::class);
        $reports = app(FinancialReportService::class);

        // 1. Copy Blank
        $blank = $copyService->copy($this->cronus, ['code' => 'BLANK1', 'name' => 'Blank Bar'], CompanyCopyService::MODE_BLANK, $this->admin);
        $this->assertSame(0, GlAccount::withoutGlobalScopes()->where('company_id', $blank->id)->count());
        $this->assertSame(0, GlEntry::withoutGlobalScopes()->where('company_id', $blank->id)->count());
        $this->assertSame($this->cronus->id, $blank->copied_from_company_id);

        // 2. Copy Setup Only (with master items)
        $setupOnly = $copyService->copy($this->cronus, ['code' => 'LIVE1', 'name' => 'Live Bar 1'], CompanyCopyService::MODE_SETUP_ONLY, $this->admin, true);
        $this->assertSame(
            GlAccount::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count(),
            GlAccount::withoutGlobalScopes()->where('company_id', $setupOnly->id)->count(),
        );
        $this->assertSame(
            Item::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count(),
            Item::withoutGlobalScopes()->where('company_id', $setupOnly->id)->count(),
        );
        $this->assertSame(0, GlEntry::withoutGlobalScopes()->where('company_id', $setupOnly->id)->count());
        $this->assertSame(0, ItemLedgerEntry::withoutGlobalScopes()->where('company_id', $setupOnly->id)->count());

        // 3. Copy Full Data from CRONUS
        $full = $copyService->copy($this->cronus, ['code' => 'FULL1', 'name' => 'Full Copy 1'], CompanyCopyService::MODE_FULL_DATA, $this->admin);
        $this->assertSame(
            GlEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count(),
            GlEntry::withoutGlobalScopes()->where('company_id', $full->id)->count(),
        );
        $this->assertSame(
            ValueEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count(),
            ValueEntry::withoutGlobalScopes()->where('company_id', $full->id)->count(),
        );

        // Zero cross-company foreign key leakage in copied G/L entries
        $crossCompanyGlLinks = GlEntry::withoutGlobalScopes()
            ->where('gl_entries.company_id', $full->id)
            ->join('gl_accounts', 'gl_accounts.id', '=', 'gl_entries.gl_account_id')
            ->where('gl_accounts.company_id', '!=', $full->id)
            ->count();
        $this->assertSame(0, $crossCompanyGlLinks);

        $crossCompanyRelations = GlItemLedgerRelation::withoutGlobalScopes()
            ->where('gl_item_ledger_relations.company_id', $full->id)
            ->join('value_entries', 'value_entries.id', '=', 'gl_item_ledger_relations.value_entry_id')
            ->where('value_entries.company_id', '!=', $full->id)
            ->count();
        $this->assertSame(0, $crossCompanyRelations);

        $fullTb = $reports->trialBalance($full, Carbon::today());
        $cronusTb = $reports->trialBalance($this->cronus, Carbon::today());
        $this->assertTrue($fullTb['is_balanced']);
        $this->assertTrue(Money::eq($fullTb['total_debit'], $cronusTb['total_debit']));

        // 4. Copy ANY user-created company (non-CRONUS -> new copy)
        $copyOfCopy = $copyService->copy($full, ['code' => 'FULL2', 'name' => 'Copy of Copy'], CompanyCopyService::MODE_FULL_DATA, $this->admin);
        $this->assertSame($full->id, $copyOfCopy->copied_from_company_id);
        $this->assertTrue($reports->trialBalance($copyOfCopy, Carbon::today())['is_balanced']);

        // 5. Verify BelongsToCompany scope isolation
        app(CompanyContext::class)->set($setupOnly);
        $this->assertSame(0, GlEntry::query()->count());
        app(CompanyContext::class)->set($full);
        $this->assertGreaterThan(0, GlEntry::query()->count());
    }
}
