<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Company\Services\CompanyContext;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('G/L Entries & Registers')]
class GlEntriesViewer extends Component
{
    public string $tab = 'entries';

    public string $docSearch = '';

    public bool $showFindModal = false;

    public string $findDocNo = '';

    public ?array $findResults = null;

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function findEntries(string $documentNo, CompanyContext $companyContext, FinancialReportService $reports): void
    {
        $this->findDocNo = $documentNo;
        $this->findResults = $reports->findEntries($companyContext->current(), $documentNo);
        $this->showFindModal = true;
    }

    public function reverseRegister(int $registerId, CompanyContext $companyContext, GlPostingService $glPostingService): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.gl.entries.reverse'), 403);
        $this->errorMessage = null;
        $this->feedback = null;

        $company = $companyContext->current();
        $register = GlRegister::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($registerId);

        try {
            $rev = $glPostingService->reverseRegister($company, $register, Carbon::today(), auth()->user());
            $this->feedback = "Reversed G/L Register #{$register->no}. New Reversal Register: #{$rev->no}.";
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();

        $entries = GlEntry::withoutGlobalScopes()
            ->with(['account', 'register', 'itemLedgerRelations'])
            ->where('company_id', $company->id)
            ->when($this->docSearch !== '', fn ($q) => $q->where('document_no', 'like', "%{$this->docSearch}%"))
            ->orderByDesc('entry_no')
            ->limit(150)
            ->get();

        $registers = GlRegister::withoutGlobalScopes()
            ->with('postedBy')
            ->where('company_id', $company->id)
            ->orderByDesc('no')
            ->limit(100)
            ->get();

        return view('livewire.accounting.gl-entries-viewer', [
            'company' => $company,
            'entries' => $entries,
            'registers' => $registers,
        ]);
    }
}
