<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\GenJournalBatch;
use App\Modules\Accounting\Models\GenJournalLine;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingPostingEngineTest extends TestCase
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

    public function test_unbalanced_gl_batch_is_rejected_and_rolled_back(): void
    {
        $initialCount = GlEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count();
        $rent = GlAccount::where('no', '6110')->firstOrFail();
        $bank = GlAccount::where('no', '1130')->firstOrFail();

        $this->expectException(AccountingException::class);
        $this->expectExceptionMessage('out of balance');

        try {
            app(GlPostingService::class)->postBatch($this->cronus, [
                ['gl_account_id' => $rent->id, 'debit_amount' => 5000, 'credit_amount' => 0, 'description' => 'Rent'],
                ['gl_account_id' => $bank->id, 'debit_amount' => 0, 'credit_amount' => 4500, 'description' => 'Bank'],
            ], ['posting_date' => Carbon::today(), 'document_no' => 'GJ-BAD-1'], $this->admin);
        } finally {
            $this->assertSame($initialCount, GlEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->count());
        }
    }

    public function test_heading_blocked_and_non_direct_posting_accounts_are_rejected(): void
    {
        $posting = app(GlPostingService::class);
        $bank = GlAccount::where('no', '1130')->firstOrFail();
        $heading = GlAccount::where('no', '1000')->firstOrFail();
        $controlAccount = GlAccount::where('no', '1310')->firstOrFail(); // direct_posting = false
        $blocked = GlAccount::where('no', '6160')->firstOrFail();
        $blocked->update(['blocked' => true]);

        foreach ([$heading, $controlAccount, $blocked] as $badAccount) {
            try {
                $posting->postBatch($this->cronus, [
                    ['gl_account_id' => $badAccount->id, 'debit_amount' => 100, 'credit_amount' => 0],
                    ['gl_account_id' => $bank->id, 'debit_amount' => 0, 'credit_amount' => 100],
                ], ['posting_date' => Carbon::today(), 'document_no' => 'GJ-BAD-ACC', 'source_code' => 'GENJNL'], $this->admin);
                $this->fail("Expected AccountingException for account {$badAccount->no}");
            } catch (AccountingException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_closed_accounting_period_blocks_posting(): void
    {
        $today = Carbon::today();
        AccountingPeriod::where('company_id', $this->cronus->id)
            ->whereDate('starting_date', '<=', $today->toDateString())
            ->whereDate('ending_date', '>=', $today->toDateString())
            ->update(['closed' => true]);

        $rent = GlAccount::where('no', '6110')->firstOrFail();
        $bank = GlAccount::where('no', '1130')->firstOrFail();

        $this->expectException(AccountingException::class);
        $this->expectExceptionMessage('closed/locked');

        app(GlPostingService::class)->postBatch($this->cronus, [
            ['gl_account_id' => $rent->id, 'debit_amount' => 1000, 'credit_amount' => 0],
            ['gl_account_id' => $bank->id, 'debit_amount' => 0, 'credit_amount' => 1000],
        ], ['posting_date' => $today, 'document_no' => 'GJ-CLOSED'], $this->admin);
    }

    public function test_general_journal_posts_subledger_bank_account_even_when_gl_control_disallows_direct_posting(): void
    {
        $batch = GenJournalBatch::where('company_id', $this->cronus->id)->firstOrFail();
        $beforeBankEntries = BankAccountLedgerEntry::where('company_id', $this->cronus->id)->count();

        // 1110 (Cash Till) has direct_posting = false, TILL-01 is a Bank Account subledger!
        GenJournalLine::create([
            'company_id' => $this->cronus->id,
            'gen_journal_batch_id' => $batch->id,
            'line_no' => 10000,
            'posting_date' => Carbon::today(),
            'document_type' => 'Journal',
            'document_no' => 'GJ-SUB-001',
            'account_type' => 'gl_account',
            'account_no' => '6160',
            'description' => 'Cleaning Supplies Paid from Till',
            'debit_amount' => 1200,
            'credit_amount' => 0,
            'bal_account_type' => 'bank_account',
            'bal_account_no' => 'TILL-01',
        ]);

        $result = app(GlPostingService::class)->postGeneralJournalBatch($this->cronus, $batch, $this->admin);

        $this->assertCount(2, $result['entries']);
        $this->assertSame(0, $batch->lines()->count());
        $this->assertSame($beforeBankEntries + 1, BankAccountLedgerEntry::where('company_id', $this->cronus->id)->count());
    }

    public function test_gl_register_reversal_and_double_reversal_prevention(): void
    {
        $posting = app(GlPostingService::class);
        $rent = GlAccount::where('no', '6110')->firstOrFail();
        $bank = GlAccount::where('no', '1130')->firstOrFail();

        $posted = $posting->postBatch($this->cronus, [
            ['gl_account_id' => $rent->id, 'debit_amount' => 7500, 'credit_amount' => 0, 'description' => 'Test Rent'],
            ['gl_account_id' => $bank->id, 'debit_amount' => 0, 'credit_amount' => 7500, 'description' => 'Test Bank'],
        ], ['posting_date' => Carbon::today(), 'document_no' => 'GJ-REV-TEST'], $this->admin);

        $revReg = $posting->reverseRegister($this->cronus, $posted['register'], Carbon::today(), $this->admin);
        $this->assertSame('REVERSAL', $revReg->source_code);

        $tb = app(FinancialReportService::class)->trialBalance($this->cronus, Carbon::today());
        $this->assertTrue($tb['is_balanced']);
        $this->assertTrue(Money::eq($tb['total_debit'], $tb['total_credit']));

        // Attempting to reverse again must fail
        $this->expectException(AccountingException::class);
        $this->expectExceptionMessage('already been reversed');
        $posting->reverseRegister($this->cronus, $posted['register'], Carbon::today(), $this->admin);
    }

    public function test_gl_entries_are_immutable_against_direct_update_and_delete(): void
    {
        $entry = GlEntry::withoutGlobalScopes()->where('company_id', $this->cronus->id)->firstOrFail();

        try {
            $entry->update(['description' => 'Tampered']);
            $this->fail('Expected DomainException on GlEntry update.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        try {
            $entry->delete();
            $this->fail('Expected DomainException on GlEntry delete.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }
    }
}
