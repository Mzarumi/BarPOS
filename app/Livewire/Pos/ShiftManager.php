<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Location;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Pos\Services\ShiftService;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Cashier Shifts & Reconciliation')]
class ShiftManager extends Component
{
    public ?int $locationId = null;

    public ?int $cashBankAccountId = null;

    public string $openingFloat = '5000';

    public string $countedCash = '';

    public string $closeNotes = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $this->locationId = Location::withoutGlobalScopes()->where('company_id', $company->id)->orderByDesc('is_pos_location')->value('id');
        $this->cashBankAccountId = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'cash_till')->value('id');
    }

    public function openShift(CompanyContext $companyContext, ShiftService $shiftService): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $loc = Location::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->locationId);
            $bank = BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($this->cashBankAccountId);
            $shift = $shiftService->openShift($company, auth()->user(), $loc, $bank, $this->openingFloat);
            $this->feedback = "Opened shift [{$shift->shift_no}].";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function closeShift(int $shiftId, CompanyContext $companyContext, ShiftService $shiftService): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $shift = PosShift::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($shiftId);
            $closed = $shiftService->closeShift($company, $shift, $this->countedCash ?: '0', auth()->user(), $this->closeNotes);
            $this->countedCash = '';
            $this->closeNotes = '';
            $this->feedback = "Shift [{$closed->shift_no}] closed. Cash Variance: {$company->currency_code} ".number_format((float) $closed->cash_variance, 2).($closed->variance_gl_register_id ? " (Posted to G/L Reg #{$closed->variance_gl_register_id})" : '');
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function approveVariance(int $shiftId, CompanyContext $companyContext, ShiftService $shiftService): void
    {
        $this->errorMessage = null;
        $this->feedback = null;
        try {
            $company = $companyContext->current();
            $shift = PosShift::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($shiftId);
            $shiftService->approveShiftVariance($company, $shift, auth()->user());
            $this->feedback = "Shift [{$shift->shift_no}] variance approved.";
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext, ShiftService $shiftService): View
    {
        $company = $companyContext->current();
        $user = auth()->user();
        $activeShift = $shiftService->activeShiftForUser($company, $user);
        $canViewExpected = $user->hasPermission('pos.shifts.view_expected_cash');
        $canViewAll = $user->hasPermission('pos.shifts.view_all');

        $liveTotals = ($activeShift && $canViewExpected)
            ? $shiftService->computeShiftTotals($company, $activeShift)
            : null;

        $shifts = PosShift::withoutGlobalScopes()
            ->with(['user', 'location', 'cashBankAccount', 'approvedBy'])
            ->where('company_id', $company->id)
            ->when(! $canViewAll, fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('livewire.pos.shift-manager', [
            'company' => $company,
            'activeShift' => $activeShift,
            'liveTotals' => $liveTotals,
            'canViewExpected' => $canViewExpected,
            'shifts' => $shifts,
            'locations' => Location::withoutGlobalScopes()->where('company_id', $company->id)->get(),
            'cashTills' => BankAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'cash_till')->get(),
        ]);
    }
}
