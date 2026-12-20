<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\CustomerLedgerEntry;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\VatEntry;
use App\Modules\Accounting\Models\VendorLedgerEntry;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ValueEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinancialReportService
{
    /**
     * Chart of Accounts with live Net Change & Balance including BC-style Totaling range evaluation.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function chartOfAccountsWithBalances(
        Company $company,
        ?CarbonInterface $fromDate = null,
        ?CarbonInterface $toDate = null,
    ): Collection {
        $accounts = GlAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->orderBy('no')
            ->get();

        // Balance as of toDate (or all time)
        $balanceRows = GlEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->when($toDate !== null, fn ($q) => $q->whereDate('posting_date', '<=', $toDate->toDateString()))
            ->groupBy('gl_account_id')
            ->select([
                'gl_account_id',
                DB::raw('COALESCE(SUM(debit_amount), 0) as total_debit'),
                DB::raw('COALESCE(SUM(credit_amount), 0) as total_credit'),
                DB::raw('COALESCE(SUM(amount), 0) as balance'),
            ])
            ->get()
            ->keyBy('gl_account_id');

        // Net change within [fromDate..toDate]
        $netRows = GlEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->when($fromDate !== null, fn ($q) => $q->whereDate('posting_date', '>=', $fromDate->toDateString()))
            ->when($toDate !== null, fn ($q) => $q->whereDate('posting_date', '<=', $toDate->toDateString()))
            ->groupBy('gl_account_id')
            ->select([
                'gl_account_id',
                DB::raw('COALESCE(SUM(amount), 0) as net_change'),
            ])
            ->get()
            ->keyBy('gl_account_id');

        // Map posting account balances by account No. for totaling evaluation
        $postingBalances = [];
        $postingNetChanges = [];
        foreach ($accounts as $acc) {
            if ($acc->account_type === 'posting') {
                $postingBalances[$acc->no] = Money::normalize($balanceRows->get($acc->id)?->balance ?? 0);
                $postingNetChanges[$acc->no] = Money::normalize($netRows->get($acc->id)?->net_change ?? 0);
            }
        }

        return $accounts->map(function (GlAccount $acc) use ($balanceRows, $netRows, $postingBalances, $postingNetChanges): array {
            $bRow = $balanceRows->get($acc->id);
            if ($acc->account_type === 'posting') {
                $debit = Money::normalize($bRow?->total_debit ?? 0);
                $credit = Money::normalize($bRow?->total_credit ?? 0);
                $balance = Money::normalize($bRow?->balance ?? 0);
                $netChange = Money::normalize($netRows->get($acc->id)?->net_change ?? 0);
            } elseif (in_array($acc->account_type, ['end_total', 'total'], true) && $acc->totaling) {
                $balance = $this->evaluateTotaling($acc->totaling, $postingBalances);
                $netChange = $this->evaluateTotaling($acc->totaling, $postingNetChanges);
                $debit = Money::gt($balance, '0') ? $balance : '0.0000';
                $credit = Money::lt($balance, '0') ? Money::abs($balance) : '0.0000';
            } else {
                $balance = '0.0000';
                $netChange = '0.0000';
                $debit = '0.0000';
                $credit = '0.0000';
            }

            return [
                'account' => $acc,
                'debit' => $debit,
                'credit' => $credit,
                'net_change' => $netChange,
                'balance' => $balance,
            ];
        });
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total_debit: string, total_credit: string, is_balanced: bool}
     */
    public function trialBalance(Company $company, ?CarbonInterface $asOfDate = null): array
    {
        $rows = [];
        $totalDebit = '0.0000';
        $totalCredit = '0.0000';

        foreach ($this->chartOfAccountsWithBalances($company, null, $asOfDate) as $item) {
            /** @var GlAccount $acc */
            $acc = $item['account'];
            if ($acc->account_type !== 'posting') {
                continue;
            }

            $balance = $item['balance'];
            if (Money::isZero($balance) && Money::isZero($item['debit']) && Money::isZero($item['credit'])) {
                continue;
            }

            $drCol = Money::gt($balance, '0') ? $balance : '0.0000';
            $crCol = Money::lt($balance, '0') ? Money::abs($balance) : '0.0000';

            $totalDebit = Money::add($totalDebit, $drCol);
            $totalCredit = Money::add($totalCredit, $crCol);

            $rows[] = [
                'no' => $acc->no,
                'name' => $acc->name,
                'category' => $acc->account_category,
                'debit' => $drCol,
                'credit' => $crCol,
                'balance' => $balance,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'is_balanced' => Money::eq($totalDebit, $totalCredit),
        ];
    }

    /**
     * @return array{
     *   income: array<int, array<string, mixed>>,
     *   cogs: array<int, array<string, mixed>>,
     *   expenses: array<int, array<string, mixed>>,
     *   total_income: string,
     *   total_cogs: string,
     *   gross_profit: string,
     *   total_expenses: string,
     *   net_income: string
     * }
     */
    public function incomeStatement(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        $coa = $this->chartOfAccountsWithBalances($company, $from, $to);

        $income = [];
        $cogs = [];
        $expenses = [];
        $totalIncome = '0.0000';
        $totalCogs = '0.0000';
        $totalExpenses = '0.0000';

        foreach ($coa as $item) {
            /** @var GlAccount $acc */
            $acc = $item['account'];
            if ($acc->account_type !== 'posting' || $acc->income_balance !== 'income_statement') {
                continue;
            }

            $net = $item['net_change'];
            if (Money::isZero($net)) {
                continue;
            }

            if ($acc->account_category === 'income') {
                // Revenue accounts carry credit balances (negative debit-credit)
                $displayAmt = Money::neg($net);
                $totalIncome = Money::add($totalIncome, $displayAmt);
                $income[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $displayAmt];
            } elseif ($acc->account_category === 'cogs') {
                $totalCogs = Money::add($totalCogs, $net);
                $cogs[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $net];
            } else {
                $totalExpenses = Money::add($totalExpenses, $net);
                $expenses[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $net];
            }
        }

        $grossProfit = Money::sub($totalIncome, $totalCogs);
        $netIncome = Money::sub($grossProfit, $totalExpenses);

        return [
            'income' => $income,
            'cogs' => $cogs,
            'expenses' => $expenses,
            'total_income' => $totalIncome,
            'total_cogs' => $totalCogs,
            'gross_profit' => $grossProfit,
            'total_expenses' => $totalExpenses,
            'net_income' => $netIncome,
        ];
    }

    /**
     * @return array{
     *   assets: array<int, array<string, mixed>>,
     *   liabilities: array<int, array<string, mixed>>,
     *   equity: array<int, array<string, mixed>>,
     *   total_assets: string,
     *   total_liabilities: string,
     *   total_equity: string,
     *   retained_earnings_ytd: string,
     *   total_liabilities_and_equity: string,
     *   is_balanced: bool
     * }
     */
    public function balanceSheet(Company $company, CarbonInterface $asOf): array
    {
        $coa = $this->chartOfAccountsWithBalances($company, null, $asOf);

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = '0.0000';
        $totalLiabilities = '0.0000';
        $totalEquity = '0.0000';
        $ytdPl = '0.0000'; // income is negative, expense positive; negate to get profit

        foreach ($coa as $item) {
            /** @var GlAccount $acc */
            $acc = $item['account'];
            if ($acc->account_type !== 'posting') {
                continue;
            }

            $bal = $item['balance'];
            if ($acc->income_balance === 'income_statement') {
                $ytdPl = Money::add($ytdPl, Money::neg($bal));
                continue;
            }

            if (Money::isZero($bal)) {
                continue;
            }

            if ($acc->account_category === 'assets') {
                $totalAssets = Money::add($totalAssets, $bal);
                $assets[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $bal];
            } elseif ($acc->account_category === 'liabilities') {
                $displayAmt = Money::neg($bal);
                $totalLiabilities = Money::add($totalLiabilities, $displayAmt);
                $liabilities[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $displayAmt];
            } else {
                $displayAmt = Money::neg($bal);
                $totalEquity = Money::add($totalEquity, $displayAmt);
                $equity[] = ['no' => $acc->no, 'name' => $acc->name, 'amount' => $displayAmt];
            }
        }

        $totalEquityWithPl = Money::add($totalEquity, $ytdPl);
        $totalLiabEq = Money::add($totalLiabilities, $totalEquityWithPl);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'retained_earnings_ytd' => $ytdPl,
            'total_liabilities_and_equity' => $totalLiabEq,
            'is_balanced' => Money::eq($totalAssets, $totalLiabEq),
        ];
    }

    /**
     * Business Central "Find Entries" (Navigate) across every ledger for a Document No.
     *
     * @return array<string, mixed>
     */
    public function findEntries(Company $company, string $documentNo): array
    {
        $docNo = trim($documentNo);
        if ($docNo === '') {
            return [];
        }

        $glEntries = GlEntry::withoutGlobalScopes()
            ->with('account')
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $ileEntries = ItemLedgerEntry::withoutGlobalScopes()
            ->with(['item', 'location'])
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $valueEntries = ValueEntry::withoutGlobalScopes()
            ->with(['item', 'location'])
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $bankEntries = BankAccountLedgerEntry::withoutGlobalScopes()
            ->with('bankAccount')
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $customerEntries = CustomerLedgerEntry::withoutGlobalScopes()
            ->with('customer')
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $vendorEntries = VendorLedgerEntry::withoutGlobalScopes()
            ->with('vendor')
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        $vatEntries = VatEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('document_no', $docNo)
            ->orderBy('entry_no')
            ->get();

        return [
            'document_no' => $docNo,
            'gl_entries' => $glEntries,
            'item_ledger_entries' => $ileEntries,
            'value_entries' => $valueEntries,
            'bank_entries' => $bankEntries,
            'customer_entries' => $customerEntries,
            'vendor_entries' => $vendorEntries,
            'vat_entries' => $vatEntries,
        ];
    }

    /**
     * Evaluate BC totaling expressions like "1000..1999" or "4000..4999|5000..5999".
     *
     * @param  array<string, string>  $postingBalances
     */
    private function evaluateTotaling(string $expression, array $postingBalances): string
    {
        $total = '0.0000';
        $parts = array_filter(array_map('trim', explode('|', $expression)));

        foreach ($parts as $part) {
            if (str_contains($part, '..')) {
                [$start, $end] = array_map('trim', explode('..', $part, 2));
                foreach ($postingBalances as $no => $val) {
                    $noStr = (string) $no;
                    if (strcmp($noStr, $start) >= 0 && strcmp($noStr, $end) <= 0) {
                        $total = Money::add($total, $val);
                    }
                }
            } elseif (isset($postingBalances[$part])) {
                $total = Money::add($total, $postingBalances[$part]);
            }
        }

        return $total;
    }
}
