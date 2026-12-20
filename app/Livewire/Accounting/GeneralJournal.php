<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\GenJournalBatch;
use App\Modules\Accounting\Models\GenJournalLine;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('General Journal')]
class GeneralJournal extends Component
{
    public ?int $batchId = null;

    public string $postingDate = '';

    public string $documentNo = '';

    public string $accountType = 'gl_account';

    public string $accountNo = '';

    public string $description = '';

    public string $debitAmount = '0';

    public string $creditAmount = '0';

    public string $balAccountType = 'bank_account';

    public string $balAccountNo = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $batch = GenJournalBatch::withoutGlobalScopes()->where('company_id', $company->id)->first();
        if (! $batch) {
            $batch = GenJournalBatch::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'name' => 'DEFAULT',
                'description' => 'Default General Journal Batch',
            ]);
        }
        $this->batchId = $batch->id;
        $this->postingDate = Carbon::today()->toDateString();
        $this->documentNo = 'GJ-'.now()->format('Ymd-His');
    }

    public function addLine(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.gl.journals.create'), 403);
        $this->errorMessage = null;

        $this->validate([
            'postingDate' => ['required', 'date'],
            'documentNo' => ['required', 'string', 'max:40'],
            'accountNo' => ['required', 'string', 'max:32'],
            'description' => ['required', 'string', 'max:200'],
        ]);

        $company = $companyContext->current();
        $nextLineNo = ((int) GenJournalLine::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('gen_journal_batch_id', $this->batchId)
            ->max('line_no')) + 10000;

        GenJournalLine::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'gen_journal_batch_id' => $this->batchId,
            'line_no' => $nextLineNo,
            'posting_date' => $this->postingDate,
            'document_type' => 'Journal',
            'document_no' => $this->documentNo,
            'account_type' => $this->accountType,
            'account_no' => $this->accountNo,
            'description' => $this->description,
            'debit_amount' => Money::normalize($this->debitAmount ?: 0),
            'credit_amount' => Money::normalize($this->creditAmount ?: 0),
            'bal_account_type' => $this->balAccountNo !== '' ? $this->balAccountType : null,
            'bal_account_no' => $this->balAccountNo !== '' ? $this->balAccountNo : null,
        ]);

        $this->reset(['description', 'balAccountNo']);
        $this->debitAmount = '0';
        $this->creditAmount = '0';
        $this->feedback = 'Journal line added.';
    }

    public function deleteLine(int $lineId, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.gl.journals.delete'), 403);
        GenJournalLine::withoutGlobalScopes()
            ->where('company_id', $companyContext->id())
            ->where('id', $lineId)
            ->delete();
    }

    public function postBatch(CompanyContext $companyContext, GlPostingService $glPostingService): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.gl.journals.post'), 403);
        $this->errorMessage = null;
        $this->feedback = null;

        $company = $companyContext->current();
        $batch = GenJournalBatch::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->batchId);

        try {
            $result = $glPostingService->postGeneralJournalBatch($company, $batch, auth()->user());
            $this->feedback = "Posted successfully to G/L Register #{$result['register']->no} (".count($result['entries'])." entries).";
            $this->documentNo = 'GJ-'.now()->format('Ymd-His');
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        $lines = GenJournalLine::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('gen_journal_batch_id', $this->batchId)
            ->orderBy('line_no')
            ->get();

        $totalDr = '0.0000';
        $totalCr = '0.0000';
        foreach ($lines as $l) {
            $totalDr = Money::add($totalDr, $l->debit_amount);
            $totalCr = Money::add($totalCr, $l->credit_amount);
            if ($l->bal_account_no) {
                $totalDr = Money::add($totalDr, $l->credit_amount);
                $totalCr = Money::add($totalCr, $l->debit_amount);
            }
        }
        $diff = Money::sub($totalDr, $totalCr);

        return view('livewire.accounting.general-journal', [
            'company' => $company,
            'lines' => $lines,
            'totalDr' => $totalDr,
            'totalCr' => $totalCr,
            'diff' => $diff,
            'glAccounts' => GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'posting')->where('blocked', false)->orderBy('no')->get(),
            'bankAccounts' => BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->orderBy('no')->get(),
        ]);
    }
}
