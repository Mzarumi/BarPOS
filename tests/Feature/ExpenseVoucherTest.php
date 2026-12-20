<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\ExpenseVoucherService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Security\Models\Role;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExpenseVoucherTest extends TestCase
{
    use RefreshDatabase;

    private function seedCronus(): array
    {
        $this->seed(DatabaseSeeder::class);
        $company = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();

        return [$company, $admin, $cashier];
    }

    public function test_account_6170_exists_and_rolls_up_into_6999_and_pnl(): void
    {
        [$company] = $this->seedCronus();

        $acc6170 = GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', '6170')->first();
        $acc6999 = GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', '6999')->first();

        $this->assertNotNull($acc6170);
        $this->assertSame('Kitchen Gas, Charcoal & Consumables', $acc6170->name);
        $this->assertTrue($acc6170->direct_posting);
        $this->assertSame('6110..6170', $acc6999->totaling);

        $pnl = app(FinancialReportService::class)->incomeStatement(
            $company,
            Carbon::today()->startOfYear(),
            Carbon::today()->endOfYear(),
        );

        $expense6170 = collect($pnl['expenses'])->firstWhere('no', '6170');
        $this->assertNotNull($expense6170);
        $this->assertEqualsWithDelta(6050.0, (float) $expense6170['amount'], 0.01);
    }

    public function test_posting_kitchen_voucher_creates_balanced_gl_and_bank_entries(): void
    {
        [$company, $admin] = $this->seedCronus();

        $gl6170 = GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', '6170')->firstOrFail();
        $till = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', 'TILL-01')->firstOrFail();

        $voucher = app(CompanyContext::class)->forCompany($company, function () use ($company, $admin, $gl6170, $till) {
            return app(ExpenseVoucherService::class)->recordAndPost($company, [
                'posting_date' => Carbon::today()->toDateString(),
                'category' => 'kitchen_gas',
                'payee' => 'Rubis Gas Station',
                'description' => '13kg LPG Gas Refill',
                'expense_gl_account_id' => $gl6170->id,
                'bank_account_id' => $till->id,
                'amount' => 3200,
                'reference_no' => 'GAS-991',
            ], $admin);
        });

        $this->assertSame('posted', $voucher->status);
        $this->assertStringStartsWith('EXP-', $voucher->voucher_no);

        $glEntries = GlEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('document_no', $voucher->voucher_no)
            ->get();
        $this->assertCount(2, $glEntries);
        $this->assertEqualsWithDelta(3200.0, (float) $glEntries->sum('debit_amount'), 0.01);
        $this->assertEqualsWithDelta(3200.0, (float) $glEntries->sum('credit_amount'), 0.01);

        $bankEntry = BankAccountLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('document_no', $voucher->voucher_no)
            ->first();
        $this->assertNotNull($bankEntry);
        $this->assertEqualsWithDelta(-3200.0, (float) $bankEntry->amount, 0.01);

        $tb = app(FinancialReportService::class)->trialBalance($company, Carbon::today());
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_supervisor_max_amount_pyramid_constraint_is_enforced(): void
    {
        [$company] = $this->seedCronus();
        $supRole = Role::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'SUPERVISOR')->firstOrFail();

        $supervisor = User::create([
            'name' => 'Test Supervisor',
            'email' => 'sup@cronus.co.ke',
            'password' => Hash::make('password'),
        ]);
        DB::table('company_user')->insert(['company_id' => $company->id, 'user_id' => $supervisor->id, 'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('company_user_roles')->insert(['company_id' => $company->id, 'user_id' => $supervisor->id, 'role_id' => $supRole->id, 'created_at' => now(), 'updated_at' => now()]);

        $gl6170 = GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', '6170')->firstOrFail();
        $till = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', 'TILL-01')->firstOrFail();
        $service = app(ExpenseVoucherService::class);

        $okVoucher = app(CompanyContext::class)->forCompany($company, fn () => $service->recordAndPost($company, [
            'category' => 'kitchen_market',
            'payee' => 'Market Vendor',
            'description' => 'Onions & Tomatoes',
            'expense_gl_account_id' => $gl6170->id,
            'bank_account_id' => $till->id,
            'amount' => 3500,
        ], $supervisor));
        $this->assertSame('posted', $okVoucher->status);

        $this->expectException(AccountingException::class);
        $this->expectExceptionMessage('role limit');

        app(CompanyContext::class)->forCompany($company, fn () => $service->recordAndPost($company, [
            'category' => 'kitchen_market',
            'payee' => 'Market Vendor',
            'description' => 'Oversized Market Run',
            'expense_gl_account_id' => $gl6170->id,
            'bank_account_id' => $till->id,
            'amount' => 15000,
        ], $supervisor));
    }

    public function test_reversing_voucher_posts_mirror_gl_entries_and_updates_status(): void
    {
        [$company, $admin] = $this->seedCronus();
        $gl6170 = GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', '6170')->firstOrFail();
        $till = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('no', 'TILL-01')->firstOrFail();
        $service = app(ExpenseVoucherService::class);

        $voucher = app(CompanyContext::class)->forCompany($company, fn () => $service->recordAndPost($company, [
            'category' => 'kitchen_gas',
            'payee' => 'Test Gas',
            'description' => 'Duplicate entry test',
            'expense_gl_account_id' => $gl6170->id,
            'bank_account_id' => $till->id,
            'amount' => 2500,
        ], $admin));

        $reversed = app(CompanyContext::class)->forCompany($company, fn () => $service->reverse($company, $voucher, $admin));
        $this->assertSame('reversed', $reversed->status);

        $tb = app(FinancialReportService::class)->trialBalance($company, Carbon::today());
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_expense_route_permissions_for_roles(): void
    {
        [$company, $admin, $cashier] = $this->seedCronus();

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $company->id])
            ->get('/accounting/expenses')
            ->assertOk()
            ->assertSee('Petty Cash & Market Expenses')
            ->assertSee('Kitchen Gas, Charcoal & Consumables');

        $this->actingAs($cashier)
            ->withSession(['active_company_id' => $company->id])
            ->get('/accounting/expenses')
            ->assertForbidden();
    }
}
