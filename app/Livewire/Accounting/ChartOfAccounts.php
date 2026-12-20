<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Services\CompanyContext;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Chart of Accounts')]
class ChartOfAccounts extends Component
{
    public string $search = '';

    public string $categoryFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $no = '';

    public string $name = '';

    public string $incomeBalance = 'income_statement';

    public string $accountCategory = 'expense';

    public string $accountType = 'posting';

    public string $totaling = '';

    public int $indentation = 1;

    public bool $directPosting = true;

    public ?string $feedback = null;

    public function openCreateModal(): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.coa.create'), 403);
        $this->reset(['editingId', 'no', 'name', 'totaling']);
        $this->incomeBalance = 'income_statement';
        $this->accountCategory = 'expense';
        $this->accountType = 'posting';
        $this->indentation = 1;
        $this->directPosting = true;
        $this->showModal = true;
    }

    public function openEditModal(int $id, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.coa.edit'), 403);
        $acc = GlAccount::withoutGlobalScopes()
            ->where('company_id', $companyContext->id())
            ->findOrFail($id);

        $this->editingId = $acc->id;
        $this->no = $acc->no;
        $this->name = $acc->name;
        $this->incomeBalance = $acc->income_balance;
        $this->accountCategory = $acc->account_category;
        $this->accountType = $acc->account_type;
        $this->totaling = (string) ($acc->totaling ?? '');
        $this->indentation = $acc->indentation;
        $this->directPosting = $acc->direct_posting;
        $this->showModal = true;
    }

    public function save(CompanyContext $companyContext): void
    {
        $perm = $this->editingId ? 'accounting.coa.edit' : 'accounting.coa.create';
        abort_unless(auth()->user()->hasPermission($perm), 403);

        $company = $companyContext->current();
        $this->validate([
            'no' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'incomeBalance' => ['required', 'in:balance_sheet,income_statement'],
            'accountCategory' => ['required', 'in:assets,liabilities,equity,income,cogs,expense'],
            'accountType' => ['required', 'in:posting,heading,total,begin_total,end_total'],
        ]);

        if ($this->editingId) {
            $acc = GlAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->findOrFail($this->editingId);
            $acc->update([
                'name' => $this->name,
                'income_balance' => $this->incomeBalance,
                'account_category' => $this->accountCategory,
                'account_type' => $this->accountType,
                'totaling' => $this->totaling ?: null,
                'indentation' => $this->indentation,
                'direct_posting' => $this->directPosting,
            ]);
            $this->feedback = "Updated G/L Account [{$acc->no} - {$acc->name}].";
        } else {
            $exists = GlAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('no', $this->no)
                ->exists();
            if ($exists) {
                $this->addError('no', "G/L Account [{$this->no}] already exists.");

                return;
            }
            GlAccount::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'no' => $this->no,
                'name' => $this->name,
                'income_balance' => $this->incomeBalance,
                'account_category' => $this->accountCategory,
                'account_type' => $this->accountType,
                'totaling' => $this->totaling ?: null,
                'indentation' => $this->indentation,
                'direct_posting' => $this->directPosting,
            ]);
            $this->feedback = "Created G/L Account [{$this->no} - {$this->name}].";
        }

        $this->showModal = false;
    }

    public function toggleBlock(int $id, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.coa.block'), 403);
        $acc = GlAccount::withoutGlobalScopes()
            ->where('company_id', $companyContext->id())
            ->findOrFail($id);
        $acc->update(['blocked' => ! $acc->blocked]);
        $this->feedback = "Account [{$acc->no}] is now ".($acc->blocked ? 'BLOCKED' : 'ACTIVE').'.';
    }

    public function render(CompanyContext $companyContext, FinancialReportService $reports): View
    {
        $company = $companyContext->current();
        $rows = $reports->chartOfAccountsWithBalances($company);

        if ($this->search !== '') {
            $q = strtolower($this->search);
            $rows = $rows->filter(fn ($r) => str_contains(strtolower($r['account']->no), $q) || str_contains(strtolower($r['account']->name), $q));
        }

        if ($this->categoryFilter !== '') {
            $rows = $rows->filter(fn ($r) => $r['account']->account_category === $this->categoryFilter);
        }

        return view('livewire.accounting.chart-of-accounts', [
            'company' => $company,
            'rows' => $rows,
        ]);
    }
}
