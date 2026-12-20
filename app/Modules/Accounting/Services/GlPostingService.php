<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Events\AfterGlPost;
use App\Modules\Accounting\Events\BeforeGlPost;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\CustomerLedgerEntry;
use App\Modules\Accounting\Models\GenJournalBatch;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Models\VatEntry;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Models\VendorLedgerEntry;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class GlPostingService
{
    public function __construct(
        private readonly PostingGroupResolver $postingGroupResolver,
    ) {
    }

    /**
     * Atomically post a balanced batch of G/L lines into immutable GlRegister & GlEntry records.
     *
     * @param  array<int, array{
     *   gl_account_id?: int|null,
     *   gl_account_no?: string|null,
     *   posting_date?: string|CarbonInterface,
     *   document_type?: string,
     *   document_no?: string,
     *   description?: string,
     *   debit_amount?: string|int|float,
     *   credit_amount?: string|int|float,
     *   source_type?: string|null,
     *   source_no?: string|null,
     *   dimension_set_id?: int|null,
     *   subledger_type?: string|null,
     *   subledger_id?: int|null,
     *   external_document_no?: string|null,
     *   vat_meta?: array|null
     * }>  $lines
     * @param  array{
     *   posting_date?: string|CarbonInterface,
     *   document_no?: string,
     *   document_type?: string,
     *   source_code?: string,
     *   journal_batch_name?: string|null
     * }  $meta
     * @return array{register: GlRegister, entries: array<int, GlEntry>}
     */
    public function postBatch(Company $company, array $lines, array $meta = [], ?User $user = null): array
    {
        return DB::transaction(function () use ($company, $lines, $meta, $user): array {
            $event = new BeforeGlPost($company, $lines, $meta, $user);
            event($event);
            $lines = $event->lines;
            $meta = $event->meta;

            if (empty($lines)) {
                throw new AccountingException('Cannot post an empty G/L batch.');
            }

            $postingDate = isset($meta['posting_date'])
                ? Carbon::parse($meta['posting_date'])->startOfDay()
                : Carbon::today();

            $sourceCode = (string) ($meta['source_code'] ?? 'GENJNL');
            $documentType = (string) ($meta['document_type'] ?? '');
            $documentNo = (string) ($meta['document_no'] ?? 'AUTO');
            $batchName = $meta['journal_batch_name'] ?? null;

            $this->assertPeriodOpen($company, $postingDate);

            // Resolve accounts and check posting rules
            $resolvedLines = [];
            $totalDebit = '0.0000';
            $totalCredit = '0.0000';

            foreach ($lines as $idx => $line) {
                $debit = Money::normalize($line['debit_amount'] ?? 0);
                $credit = Money::normalize($line['credit_amount'] ?? 0);

                if (Money::lt($debit, '0') || Money::lt($credit, '0')) {
                    throw new AccountingException("Line #".($idx + 1).': Debit and credit amounts must be non-negative.');
                }

                if (Money::isZero($debit) && Money::isZero($credit)) {
                    continue;
                }

                $lineDate = isset($line['posting_date'])
                    ? Carbon::parse($line['posting_date'])->startOfDay()
                    : $postingDate;
                $this->assertPeriodOpen($company, $lineDate);

                $account = $this->resolveGlAccount($company, $line);

                if ($account->account_type !== 'posting') {
                    throw new AccountingException(
                        "G/L Account [{$account->no} - {$account->name}] is a [{$account->account_type}] account and cannot be posted to directly."
                    );
                }

                if ($account->blocked) {
                    throw new AccountingException(
                        "G/L Account [{$account->no} - {$account->name}] is blocked for posting."
                    );
                }

                if ($sourceCode === 'GENJNL' && ! $account->direct_posting && empty($line['allow_indirect'])) {
                    throw new AccountingException(
                        "G/L Account [{$account->no} - {$account->name}] does not allow Direct Posting from General Journals."
                    );
                }

                $totalDebit = Money::add($totalDebit, $debit);
                $totalCredit = Money::add($totalCredit, $credit);

                $resolvedLines[] = [
                    'account' => $account,
                    'posting_date' => $lineDate,
                    'document_type' => (string) ($line['document_type'] ?? $documentType),
                    'document_no' => (string) ($line['document_no'] ?? $documentNo),
                    'description' => (string) ($line['description'] ?? ''),
                    'debit' => $debit,
                    'credit' => $credit,
                    'amount' => Money::sub($debit, $credit),
                    'source_type' => $line['source_type'] ?? null,
                    'source_no' => $line['source_no'] ?? null,
                    'dimension_set_id' => $line['dimension_set_id'] ?? null,
                    'subledger_type' => $line['subledger_type'] ?? null,
                    'subledger_id' => $line['subledger_id'] ?? null,
                    'external_document_no' => $line['external_document_no'] ?? null,
                    'vat_meta' => $line['vat_meta'] ?? null,
                    'reversed_entry_no' => $line['reversed_entry_no'] ?? null,
                ];
            }

            if (empty($resolvedLines)) {
                throw new AccountingException('All G/L lines had zero debit and credit amounts.');
            }

            if (Money::isZero($totalDebit) && Money::isZero($totalCredit)) {
                throw new AccountingException('Cannot post a zero-value G/L batch.');
            }

            if (! Money::eq($totalDebit, $totalCredit)) {
                $diff = Money::sub($totalDebit, $totalCredit);
                throw new AccountingException(
                    "G/L batch [{$documentNo}] is out of balance! Total Debit ({$totalDebit}) ≠ Total Credit ({$totalCredit}), difference: {$diff}."
                );
            }

            $nextEntryNo = ((int) GlEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->max('entry_no')) + 1;

            $nextRegNo = ((int) GlRegister::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->max('no')) + 1;

            $fromEntryNo = $nextEntryNo;
            $toEntryNo = $nextEntryNo + count($resolvedLines) - 1;

            $register = GlRegister::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'no' => $nextRegNo,
                'from_entry_no' => $fromEntryNo,
                'to_entry_no' => $toEntryNo,
                'source_code' => $sourceCode,
                'journal_batch_name' => $batchName,
                'posted_by_user_id' => $user?->id,
                'posting_date' => $postingDate->toDateString(),
            ]);

            $createdEntries = [];
            foreach ($resolvedLines as $row) {
                $entry = GlEntry::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'entry_no' => $nextEntryNo++,
                    'gl_register_id' => $register->id,
                    'posting_date' => $row['posting_date']->toDateString(),
                    'document_type' => $row['document_type'],
                    'document_no' => $row['document_no'],
                    'gl_account_id' => $row['account']->id,
                    'description' => $row['description'],
                    'debit_amount' => $row['debit'],
                    'credit_amount' => $row['credit'],
                    'amount' => $row['amount'],
                    'source_type' => $row['source_type'],
                    'source_no' => $row['source_no'],
                    'source_code' => $sourceCode,
                    'dimension_set_id' => $row['dimension_set_id'],
                    'reversed' => false,
                    'reversed_entry_no' => $row['reversed_entry_no'],
                    'created_by_user_id' => $user?->id,
                ]);

                $createdEntries[] = $entry;

                if ($row['subledger_type'] && $row['subledger_id']) {
                    $this->postSubledgerEntry($company, $register, $row, $user);
                }

                if (! empty($row['vat_meta']) && is_array($row['vat_meta'])) {
                    $this->postVatEntry($company, $register, $row, $user);
                }
            }

            event(new AfterGlPost($company, $register, $user));

            return [
                'register' => $register,
                'entries' => $createdEntries,
            ];
        });
    }

    /**
     * Post a saved General Journal Batch (expanding any balancing accounts on each line).
     *
     * @return array{register: GlRegister, entries: array<int, GlEntry>}
     */
    public function postGeneralJournalBatch(Company $company, GenJournalBatch $batch, ?User $user = null): array
    {
        return DB::transaction(function () use ($company, $batch, $user): array {
            $journalLines = $batch->lines()->orderBy('line_no')->get();

            if ($journalLines->isEmpty()) {
                throw new AccountingException("Journal batch [{$batch->name}] has no lines to post.");
            }

            $postingLines = [];
            $defaultDate = $journalLines->first()->posting_date;
            $defaultDocNo = $journalLines->first()->document_no ?: "GJ-{$batch->name}";

            foreach ($journalLines as $jl) {
                $docNo = $jl->document_no ?: $defaultDocNo;
                $primary = $this->resolveAccountTarget(
                    $company,
                    $jl->account_type,
                    $jl->account_no,
                );

                $postingLines[] = [
                    'gl_account_id' => $primary['gl_account_id'],
                    'posting_date' => $jl->posting_date,
                    'document_type' => $jl->document_type,
                    'document_no' => $docNo,
                    'description' => $jl->description,
                    'debit_amount' => $jl->debit_amount,
                    'credit_amount' => $jl->credit_amount,
                    'source_type' => $primary['source_type'],
                    'source_no' => $jl->account_no,
                    'dimension_set_id' => $jl->dimension_set_id,
                    'subledger_type' => $primary['subledger_type'],
                    'subledger_id' => $primary['subledger_id'],
                    'allow_indirect' => $primary['subledger_type'] !== null,
                ];

                if ($jl->bal_account_no) {
                    $balType = $jl->bal_account_type ?: 'gl_account';
                    $bal = $this->resolveAccountTarget($company, $balType, $jl->bal_account_no);

                    $postingLines[] = [
                        'gl_account_id' => $bal['gl_account_id'],
                        'posting_date' => $jl->posting_date,
                        'document_type' => $jl->document_type,
                        'document_no' => $docNo,
                        'description' => $jl->description,
                        'debit_amount' => $jl->credit_amount,
                        'credit_amount' => $jl->debit_amount,
                        'source_type' => $bal['source_type'],
                        'source_no' => $jl->bal_account_no,
                        'dimension_set_id' => $jl->dimension_set_id,
                        'subledger_type' => $bal['subledger_type'],
                        'subledger_id' => $bal['subledger_id'],
                        'allow_indirect' => $bal['subledger_type'] !== null,
                    ];
                }
            }

            $result = $this->postBatch($company, $postingLines, [
                'posting_date' => $defaultDate,
                'document_no' => $defaultDocNo,
                'source_code' => 'GENJNL',
                'journal_batch_name' => $batch->name,
            ], $user);

            $batch->lines()->delete();

            return $result;
        });
    }

    /**
     * Business Central-style G/L Register Reversal (creates mirror entries; never deletes originals).
     */
    public function reverseRegister(
        Company $company,
        GlRegister $register,
        ?CarbonInterface $reversalDate = null,
        ?User $user = null,
    ): GlRegister {
        return DB::transaction(function () use ($company, $register, $reversalDate, $user): GlRegister {
            $originals = GlEntry::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('gl_register_id', $register->id)
                ->orderBy('entry_no')
                ->get();

            if ($originals->isEmpty()) {
                throw new AccountingException("G/L Register #{$register->no} has no entries to reverse.");
            }

            if ($originals->contains(fn (GlEntry $e) => $e->reversed)) {
                throw new AccountingException("G/L Register #{$register->no} has already been reversed.");
            }

            $revDate = $reversalDate ? Carbon::instance($reversalDate) : Carbon::parse($register->posting_date);
            $revLines = [];

            foreach ($originals as $entry) {
                $revLines[] = [
                    'gl_account_id' => $entry->gl_account_id,
                    'posting_date' => $revDate,
                    'document_type' => 'Reversal',
                    'document_no' => 'REV-'.$entry->document_no,
                    'description' => 'Reversal: '.$entry->description,
                    'debit_amount' => $entry->credit_amount,
                    'credit_amount' => $entry->debit_amount,
                    'source_type' => $entry->source_type,
                    'source_no' => $entry->source_no,
                    'dimension_set_id' => $entry->dimension_set_id,
                    'reversed_entry_no' => $entry->entry_no,
                    'allow_indirect' => true,
                ];
            }

            $posted = $this->postBatch($company, $revLines, [
                'posting_date' => $revDate,
                'document_type' => 'Reversal',
                'document_no' => 'REV-REG-'.$register->no,
                'source_code' => 'REVERSAL',
                'journal_batch_name' => $register->journal_batch_name,
            ], $user);

            GlEntry::withControlledUpdate(function () use ($originals, $posted): void {
                foreach ($originals->values() as $idx => $original) {
                    $mirror = $posted['entries'][$idx];
                    $original->forceFill([
                        'reversed' => true,
                        'reversed_by_entry_no' => $mirror->entry_no,
                    ])->save();
                    $mirror->forceFill([
                        'reversed' => true,
                    ])->save();
                }
            });

            return $posted['register'];
        });
    }

    public function assertPeriodOpen(Company $company, CarbonInterface $date): void
    {
        $periodsExist = AccountingPeriod::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->exists();

        if (! $periodsExist) {
            return;
        }

        $period = AccountingPeriod::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereDate('starting_date', '<=', $date->toDateString())
            ->whereDate('ending_date', '>=', $date->toDateString())
            ->first();

        if (! $period) {
            throw new AccountingException(
                "Posting Date [{$date->toDateString()}] does not fall within any Accounting Period in company [{$company->code}]."
            );
        }

        if ($period->closed || $period->date_locked) {
            throw new AccountingException(
                "Accounting Period [{$period->name}] is closed/locked and cannot accept postings on [{$date->toDateString()}]."
            );
        }
    }

    private function resolveGlAccount(Company $company, array $line): GlAccount
    {
        if (! empty($line['gl_account_id'])) {
            $account = GlAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->find($line['gl_account_id']);
        } elseif (! empty($line['gl_account_no'])) {
            $account = GlAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('no', $line['gl_account_no'])
                ->first();
        } else {
            throw new AccountingException('Each G/L line must specify gl_account_id or gl_account_no.');
        }

        if (! $account) {
            $ref = $line['gl_account_no'] ?? $line['gl_account_id'] ?? '?';
            throw new AccountingException("G/L Account [{$ref}] not found in company [{$company->code}].");
        }

        return $account;
    }

    /**
     * @return array{gl_account_id: int, source_type: string, subledger_type: string|null, subledger_id: int|null}
     */
    private function resolveAccountTarget(Company $company, string $accountType, string $accountNo): array
    {
        return match ($accountType) {
            'bank_account' => (function () use ($company, $accountNo): array {
                $bank = BankAccount::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('no', $accountNo)
                    ->firstOrFail();

                return [
                    'gl_account_id' => $this->postingGroupResolver->resolveBankGlAccountId($company, $bank),
                    'source_type' => 'bank_account',
                    'subledger_type' => 'bank_account',
                    'subledger_id' => $bank->id,
                ];
            })(),
            'customer' => (function () use ($company, $accountNo): array {
                $customer = Customer::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('no', $accountNo)
                    ->firstOrFail();

                return [
                    'gl_account_id' => $this->postingGroupResolver->resolveCustomerReceivablesAccountId($company, $customer),
                    'source_type' => 'customer',
                    'subledger_type' => 'customer',
                    'subledger_id' => $customer->id,
                ];
            })(),
            'vendor' => (function () use ($company, $accountNo): array {
                $vendor = Vendor::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('no', $accountNo)
                    ->firstOrFail();

                return [
                    'gl_account_id' => $this->postingGroupResolver->resolveVendorPayablesAccountId($company, $vendor),
                    'source_type' => 'vendor',
                    'subledger_type' => 'vendor',
                    'subledger_id' => $vendor->id,
                ];
            })(),
            default => (function () use ($company, $accountNo): array {
                $acc = GlAccount::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('no', $accountNo)
                    ->first();

                if (! $acc) {
                    throw new AccountingException("G/L Account [{$accountNo}] not found in company [{$company->code}].");
                }

                return [
                    'gl_account_id' => $acc->id,
                    'source_type' => 'gl_account',
                    'subledger_type' => null,
                    'subledger_id' => null,
                ];
            })(),
        };
    }

    private function postSubledgerEntry(Company $company, GlRegister $register, array $row, ?User $user): void
    {
        match ($row['subledger_type']) {
            'bank_account' => BankAccountLedgerEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'entry_no' => ((int) BankAccountLedgerEntry::withoutGlobalScopes()->where('company_id', $company->id)->lockForUpdate()->max('entry_no')) + 1,
                'bank_account_id' => $row['subledger_id'],
                'gl_register_id' => $register->id,
                'posting_date' => $row['posting_date']->toDateString(),
                'document_type' => $row['document_type'],
                'document_no' => $row['document_no'],
                'external_document_no' => $row['external_document_no'],
                'description' => $row['description'],
                'amount' => $row['amount'],
                'debit_amount' => $row['debit'],
                'credit_amount' => $row['credit'],
                'open' => true,
                'dimension_set_id' => $row['dimension_set_id'],
                'created_by_user_id' => $user?->id,
            ]),
            'customer' => CustomerLedgerEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'entry_no' => ((int) CustomerLedgerEntry::withoutGlobalScopes()->where('company_id', $company->id)->lockForUpdate()->max('entry_no')) + 1,
                'customer_id' => $row['subledger_id'],
                'gl_register_id' => $register->id,
                'posting_date' => $row['posting_date']->toDateString(),
                'document_type' => $row['document_type'],
                'document_no' => $row['document_no'],
                'description' => $row['description'],
                'amount' => $row['amount'],
                'remaining_amount' => $row['amount'],
                'open' => ! Money::isZero($row['amount']),
                'dimension_set_id' => $row['dimension_set_id'],
                'created_by_user_id' => $user?->id,
            ]),
            'vendor' => VendorLedgerEntry::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'entry_no' => ((int) VendorLedgerEntry::withoutGlobalScopes()->where('company_id', $company->id)->lockForUpdate()->max('entry_no')) + 1,
                'vendor_id' => $row['subledger_id'],
                'gl_register_id' => $register->id,
                'posting_date' => $row['posting_date']->toDateString(),
                'document_type' => $row['document_type'],
                'document_no' => $row['document_no'],
                'description' => $row['description'],
                'amount' => $row['amount'],
                'remaining_amount' => $row['amount'],
                'open' => ! Money::isZero($row['amount']),
                'dimension_set_id' => $row['dimension_set_id'],
                'created_by_user_id' => $user?->id,
            ]),
            default => null,
        };
    }

    private function postVatEntry(Company $company, GlRegister $register, array $row, ?User $user): void
    {
        $vat = $row['vat_meta'];
        VatEntry::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'entry_no' => ((int) VatEntry::withoutGlobalScopes()->where('company_id', $company->id)->lockForUpdate()->max('entry_no')) + 1,
            'gl_register_id' => $register->id,
            'posting_date' => $row['posting_date']->toDateString(),
            'document_type' => $row['document_type'],
            'document_no' => $row['document_no'],
            'type' => $vat['type'] ?? 'sale',
            'vat_bus_posting_group_id' => $vat['vat_bus_posting_group_id'] ?? null,
            'vat_prod_posting_group_id' => $vat['vat_prod_posting_group_id'] ?? null,
            'base_amount' => Money::normalize($vat['base_amount'] ?? 0),
            'vat_amount' => Money::normalize($vat['vat_amount'] ?? 0),
            'vat_percent' => Money::normalize($vat['vat_percent'] ?? 0),
            'created_by_user_id' => $user?->id,
        ]);
    }
}
