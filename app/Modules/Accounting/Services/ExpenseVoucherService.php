<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ExpenseVoucher;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Models\NoSeries;
use App\Modules\Core\Models\NoSeriesLine;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Core\Support\Money;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ExpenseVoucherService
{
    public const CATEGORIES = [
        'kitchen_gas' => 'Kitchen Gas & Charcoal',
        'kitchen_market' => 'Market Run & Consumables',
        'cleaning_supplies' => 'Cleaning & General Supplies',
        'utilities' => 'Electricity & Water',
        'other' => 'Other Petty Cash',
    ];

    public function __construct(
        private readonly GlPostingService $glPostingService,
        private readonly NoSeriesService $noSeriesService,
        private readonly PermissionResolver $permissions,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Record a petty cash / market expense voucher and atomically post double-entry G/L + Bank/Till entries.
     *
     * @param  array{
     *   posting_date?: string,
     *   category?: string,
     *   payee: string,
     *   description: string,
     *   expense_gl_account_id: int,
     *   bank_account_id: int,
     *   amount: string|int|float,
     *   reference_no?: string|null
     * }  $data
     */
    public function recordAndPost(Company $company, array $data, ?User $user = null): ExpenseVoucher
    {
        $amount = Money::normalize($data['amount'] ?? 0);
        if (Money::cmp($amount, '0') <= 0) {
            throw new AccountingException('Expense voucher amount must be greater than zero.');
        }

        $payee = trim((string) ($data['payee'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        if ($payee === '' || $description === '') {
            throw new AccountingException('Payee and description are required.');
        }

        if ($user !== null) {
            if (! $this->permissions->can($user, $company, 'accounting.expenses.create')) {
                throw new AccountingException('You do not have permission to record expense vouchers.');
            }

            if (! $this->permissions->isSuper($user, $company)) {
                $maxAmount = $this->permissions->constraint($user, $company, 'accounting.expenses.create', 'max_amount');
                if ($maxAmount !== null && (float) $maxAmount > 0 && Money::gt($amount, $maxAmount)) {
                    throw new AccountingException(
                        "Voucher amount ({$company->currency_code} ".Money::round2($amount).") exceeds your role limit of {$company->currency_code} ".Money::round2($maxAmount).'.'
                    );
                }
            }
        }

        $expenseAccount = GlAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->find($data['expense_gl_account_id'] ?? 0);

        if (! $expenseAccount) {
            throw new AccountingException('Selected expense G/L account was not found.');
        }
        if ($expenseAccount->account_type !== 'posting' || $expenseAccount->blocked || ! $expenseAccount->direct_posting) {
            throw new AccountingException("G/L account [{$expenseAccount->no} - {$expenseAccount->name}] is not open for direct expense posting.");
        }
        if ($expenseAccount->account_category !== 'expense') {
            throw new AccountingException("G/L account [{$expenseAccount->no} - {$expenseAccount->name}] must be an Operating Expense account.");
        }

        $bankAccount = BankAccount::withoutGlobalScopes()
            ->with('postingGroup')
            ->where('company_id', $company->id)
            ->find($data['bank_account_id'] ?? 0);

        if (! $bankAccount || ! $bankAccount->is_active) {
            throw new AccountingException('Selected cash till, M-Pesa, or bank account is missing or inactive.');
        }

        $bankGlAccountId = $bankAccount->postingGroup?->gl_bank_account_id;
        if (! $bankGlAccountId) {
            throw new AccountingException("Account [{$bankAccount->no}] has no linked G/L posting group account.");
        }

        $postingDate = ! empty($data['posting_date'])
            ? Carbon::parse($data['posting_date'])->startOfDay()
            : Carbon::today();
        $category = array_key_exists((string) ($data['category'] ?? ''), self::CATEGORIES)
            ? (string) $data['category']
            : 'kitchen_market';
        $referenceNo = isset($data['reference_no']) && trim((string) $data['reference_no']) !== ''
            ? trim((string) $data['reference_no'])
            : null;

        return DB::transaction(function () use (
            $company,
            $user,
            $postingDate,
            $category,
            $payee,
            $description,
            $expenseAccount,
            $bankAccount,
            $bankGlAccountId,
            $amount,
            $referenceNo,
        ): ExpenseVoucher {
            $this->ensureExpSeries($company);
            $voucherNo = $this->noSeriesService->nextNumber($company, 'EXP', $postingDate);

            $result = $this->glPostingService->postBatch($company, [
                [
                    'gl_account_id' => $expenseAccount->id,
                    'posting_date' => $postingDate,
                    'document_type' => 'Expense Voucher',
                    'document_no' => $voucherNo,
                    'description' => "{$payee}: {$description}",
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'source_type' => 'expense_voucher',
                    'source_no' => $voucherNo,
                ],
                [
                    'gl_account_id' => $bankGlAccountId,
                    'posting_date' => $postingDate,
                    'document_type' => 'Expense Voucher',
                    'document_no' => $voucherNo,
                    'description' => "Paid {$payee} ({$voucherNo})",
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'allow_indirect' => true,
                    'source_type' => 'bank_account',
                    'source_no' => $bankAccount->no,
                    'subledger_type' => 'bank_account',
                    'subledger_id' => $bankAccount->id,
                    'external_document_no' => $referenceNo,
                ],
            ], [
                'posting_date' => $postingDate,
                'document_type' => 'Expense Voucher',
                'document_no' => $voucherNo,
                'source_code' => 'EXPENSE',
            ], $user);

            $voucher = ExpenseVoucher::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'voucher_no' => $voucherNo,
                'posting_date' => $postingDate->toDateString(),
                'category' => $category,
                'payee' => $payee,
                'description' => $description,
                'expense_gl_account_id' => $expenseAccount->id,
                'bank_account_id' => $bankAccount->id,
                'amount' => $amount,
                'reference_no' => $referenceNo,
                'status' => 'posted',
                'gl_register_id' => $result['register']->id,
                'created_by_user_id' => $user?->id,
            ]);

            $this->auditService->log($company, $user, 'accounting', 'expense_voucher.posted', $voucher, null, [
                'voucher_no' => $voucherNo,
                'amount' => Money::round2($amount),
                'expense_account' => $expenseAccount->no,
                'bank_account' => $bankAccount->no,
            ]);

            return $voucher;
        });
    }

    public function reverse(Company $company, ExpenseVoucher $voucher, ?User $user = null): ExpenseVoucher
    {
        if ($voucher->company_id !== $company->id) {
            throw new AccountingException('Expense voucher does not belong to the active company.');
        }

        if ($user !== null && ! $this->permissions->can($user, $company, 'accounting.expenses.reverse')) {
            throw new AccountingException('You do not have permission to reverse expense vouchers.');
        }

        if ($voucher->status !== 'posted' || ! $voucher->gl_register_id) {
            throw new AccountingException("Expense voucher [{$voucher->voucher_no}] has already been reversed or has no G/L register.");
        }

        return DB::transaction(function () use ($company, $voucher, $user): ExpenseVoucher {
            $register = $voucher->glRegister;
            if (! $register) {
                throw new AccountingException("G/L Register for voucher [{$voucher->voucher_no}] could not be found.");
            }

            $revRegister = $this->glPostingService->reverseRegister($company, $register, null, $user);

            $voucher->update([
                'status' => 'reversed',
                'ext_attributes' => array_merge($voucher->ext_attributes ?? [], [
                    'reversal_register_no' => $revRegister->no,
                    'reversed_at' => now()->toIso8601String(),
                    'reversed_by_user_id' => $user?->id,
                ]),
            ]);

            $this->auditService->log($company, $user, 'accounting', 'expense_voucher.reversed', $voucher, ['status' => 'posted'], [
                'status' => 'reversed',
                'reversal_register_no' => $revRegister->no,
            ]);

            return $voucher->fresh();
        });
    }

    private function ensureExpSeries(Company $company): void
    {
        $exists = NoSeries::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', 'EXP')
            ->exists();

        if ($exists) {
            return;
        }

        $series = NoSeries::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => 'EXP',
            'description' => 'Expense Vouchers',
            'default_nos' => true,
            'manual_nos' => false,
        ]);

        NoSeriesLine::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no_series_id' => $series->id,
            'prefix' => 'EXP-',
            'starting_no' => 'EXP-00001',
            'ending_no' => 'EXP-99999',
            'increment_by' => 1,
            'pad_length' => 5,
        ]);
    }
}
