<?php

declare(strict_types=1);

namespace App\Livewire\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Company\Services\CompanyCopyService;
use App\Modules\Core\Services\FeatureService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Companies & Copy Engine')]
class CompanyManager extends Component
{
    public bool $showCreateModal = false;

    public bool $showCopyModal = false;

    public string $newCode = '';

    public string $newName = '';

    public string $newCurrency = 'KES';

    public string $newTaxPin = '';

    public string $newTier = FeatureService::TIER_SIMPLE_POS;

    public ?int $copySourceId = null;

    public string $copyCode = '';

    public string $copyName = '';

    public string $copyCurrency = 'KES';

    public string $copyMode = CompanyCopyService::MODE_SETUP_ONLY;

    public bool $includeMasterItems = true;

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function openCreateModal(): void
    {
        $this->reset(['newCode', 'newName', 'newTaxPin']);
        $this->newCurrency = 'KES';
        $this->newTier = FeatureService::TIER_SIMPLE_POS;
        $this->showCreateModal = true;
    }

    public function openCopyModal(int $sourceCompanyId): void
    {
        $source = Company::findOrFail($sourceCompanyId);
        abort_unless(
            auth()->user()->companies()->wherePivot('is_active', true)->where('companies.id', $source->id)->exists(),
            403
        );
        $this->copySourceId = $source->id;
        $this->copyCode = '';
        $this->copyName = '';
        $this->copyCurrency = $source->currency_code;
        $this->copyMode = CompanyCopyService::MODE_SETUP_ONLY;
        $this->includeMasterItems = true;
        $this->showCopyModal = true;
    }

    public function createBlank(CompanyCopyService $copyService): void
    {
        abort_unless(auth()->user()->hasPermission('company.create'), 403);

        $this->validate([
            'newCode' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:companies,code'],
            'newName' => ['required', 'string', 'max:150'],
            'newCurrency' => ['required', 'string', 'max:10'],
        ]);

        $created = $copyService->createBlank([
            'code' => strtoupper($this->newCode),
            'name' => $this->newName,
            'currency_code' => strtoupper($this->newCurrency),
            'tax_pin' => $this->newTaxPin ?: null,
            'experience_tier' => $this->newTier,
        ], auth()->user());

        $this->showCreateModal = false;
        $this->feedback = "Created blank company [{$created->code} - {$created->name}].";
    }

    public function executeCopy(CompanyCopyService $copyService): void
    {
        $permCode = match ($this->copyMode) {
            CompanyCopyService::MODE_BLANK => 'company.copy.blank',
            CompanyCopyService::MODE_SETUP_ONLY => 'company.copy.setup',
            CompanyCopyService::MODE_FULL_DATA => 'company.copy.full',
            default => 'company.copy',
        };
        abort_unless(auth()->user()->hasPermission($permCode), 403);

        $this->validate([
            'copySourceId' => ['required', 'exists:companies,id'],
            'copyCode' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:companies,code'],
            'copyName' => ['required', 'string', 'max:150'],
            'copyCurrency' => ['required', 'string', 'max:10'],
            'copyMode' => ['required', 'in:blank,setup_only,full_data'],
        ]);

        $source = Company::findOrFail($this->copySourceId);
        abort_unless(
            auth()->user()->companies()->wherePivot('is_active', true)->where('companies.id', $source->id)->exists(),
            403
        );
        $copy = $copyService->copy($source, [
            'code' => strtoupper($this->copyCode),
            'name' => $this->copyName,
            'currency_code' => strtoupper($this->copyCurrency),
        ], $this->copyMode, auth()->user(), $this->includeMasterItems);

        $this->showCopyModal = false;
        $modeLabel = match ($this->copyMode) {
            'blank' => 'Blank Shell',
            'setup_only' => 'Setup & Master Data Only',
            'full_data' => 'Full Copy With All Data & Ledgers',
        };
        $this->feedback = "Copied [{$source->code}] → [{$copy->code} - {$copy->name}] ({$modeLabel}).";
    }

    public function toggleCompanyActive(int $companyId, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('company.deactivate'), 403);
        $this->errorMessage = null;

        $target = auth()->user()
            ->companies()
            ->wherePivot('is_active', true)
            ->where('companies.id', $companyId)
            ->firstOrFail();

        if ($target->is_demo) {
            $this->errorMessage = 'The CRONUS demo company cannot be frozen.';

            return;
        }

        if ($target->id === $companyContext->id()) {
            $this->errorMessage = "Switch to another company before freezing [{$target->code}].";

            return;
        }

        $next = ! (bool) $target->is_active;
        $target->update(['is_active' => $next]);

        $this->feedback = $next
            ? "Reactivated company [{$target->code} - {$target->name}]."
            : "Froze company [{$target->code} - {$target->name}]. Assigned users are blocked from signing in or switching to it.";
    }

    public function render(CompanyContext $companyContext): View
    {
        $active = $companyContext->current();
        $companies = auth()->user()
            ->companies()
            ->wherePivot('is_active', true)
            ->with('copiedFrom')
            ->orderByDesc('is_demo')
            ->orderBy('name')
            ->get();

        return view('livewire.company.company-manager', [
            'companies' => $companies,
            'activeCompany' => $active,
        ]);
    }
}
