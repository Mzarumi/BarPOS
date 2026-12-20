<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Models\User;
use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Accounting\Services\PostingGroupResolver;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Core\Support\Money;
use App\Modules\Inventory\Models\Location;
use App\Modules\Pos\Models\PosPayment;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function __construct(
        private readonly NoSeriesService $noSeriesService,
        private readonly GlPostingService $glPostingService,
        private readonly PostingGroupResolver $postingGroupResolver,
        private readonly PermissionResolver $permissionResolver,
        private readonly AuditService $auditService,
    ) {
    }

    public function activeShiftForUser(Company $company, User $user): ?PosShift
    {
        return PosShift::withoutGlobalScopes()
            ->with(['location', 'cashBankAccount'])
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();
    }

    public function openShift(
        Company $company,
        User $user,
        Location $location,
        BankAccount $cashBankAccount,
        string|int|float $openingFloat = 0,
        ?CarbonInterface $openedAt = null,
    ): PosShift {
        if (! $this->permissionResolver->can($user, $company, 'pos.shifts.open')) {
            throw new DomainException('You do not have permission to open a cashier shift.');
        }

        return DB::transaction(function () use ($company, $user, $location, $cashBankAccount, $openingFloat, $openedAt): PosShift {
            $existing = $this->activeShiftForUser($company, $user);
            if ($existing) {
                throw new DomainException("You already have an open shift [{$existing->shift_no}]. Close it before opening a new one.");
            }

            $float = Money::normalize($openingFloat);
            if (Money::lt($float, '0')) {
                throw new DomainException('Opening float cannot be negative.');
            }

            $openedTime = $openedAt ? Carbon::instance($openedAt) : now();
            $shiftNo = $this->noSeriesService->nextNumber($company, 'SHF', $openedTime);

            $shift = PosShift::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'shift_no' => $shiftNo,
                'user_id' => $user->id,
                'location_id' => $location->id,
                'cash_bank_account_id' => $cashBankAccount->id,
                'status' => 'open',
                'opened_at' => $openedTime,
                'opening_float' => $float,
                'expected_cash' => $float,
                'expected_mpesa' => '0.0000',
                'expected_card' => '0.0000',
                'expected_credit' => '0.0000',
                'cash_variance' => '0.0000',
            ]);

            $this->auditService->log($company, $user, 'pos', 'shift_open', $shift, null, [
                'shift_no' => $shiftNo,
                'opening_float' => $float,
            ]);

            return $shift;
        });
    }

    /**
     * Compute expected tender totals for a shift from completed, posted payments.
     *
     * @return array{expected_cash: string, cash_sales: string, expected_mpesa: string, expected_card: string, expected_credit: string}
     */
    public function computeShiftTotals(Company $company, PosShift $shift): array
    {
        $rows = PosPayment::withoutGlobalScopes()
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_payments.pos_sale_id')
            ->where('pos_payments.company_id', $company->id)
            ->where('pos_sales.pos_shift_id', $shift->id)
            ->where('pos_sales.status', 'completed')
            ->where('pos_payments.status', 'posted')
            ->groupBy('pos_payments.payment_method')
            ->select([
                'pos_payments.payment_method',
                DB::raw('COALESCE(SUM(pos_payments.amount), 0) as total'),
            ])
            ->pluck('total', 'payment_method');

        $cashSales = Money::normalize($rows['cash'] ?? 0);
        $mpesa = Money::normalize($rows['mpesa'] ?? 0);
        $card = Money::normalize($rows['card'] ?? 0);
        $credit = Money::normalize($rows['credit_tab'] ?? 0);
        $expectedCash = Money::add($shift->opening_float, $cashSales);

        return [
            'expected_cash' => $expectedCash,
            'cash_sales' => $cashSales,
            'expected_mpesa' => $mpesa,
            'expected_card' => $card,
            'expected_credit' => $credit,
        ];
    }

    public function closeShift(
        Company $company,
        PosShift $shift,
        string|int|float $countedCash,
        User $actor,
        ?string $notes = null,
        ?CarbonInterface $closedAt = null,
    ): PosShift {
        if (! $this->permissionResolver->can($actor, $company, 'pos.shifts.close')) {
            throw new DomainException('You do not have permission to close a cashier shift.');
        }

        if ($shift->status !== 'open') {
            throw new DomainException("Shift [{$shift->shift_no}] is already {$shift->status}.");
        }

        return DB::transaction(function () use ($company, $shift, $countedCash, $actor, $notes, $closedAt): PosShift {
            $totals = $this->computeShiftTotals($company, $shift);
            $counted = Money::normalize($countedCash);
            $closedTime = $closedAt ? Carbon::instance($closedAt) : now();

            if (Money::lt($counted, '0')) {
                throw new DomainException('Counted cash cannot be negative.');
            }

            $variance = Money::sub($counted, $totals['expected_cash']);
            $varianceRegId = null;

            // Auto-post Cash Over / Short variance to G/L 6140 & Till Bank Subledger
            if (! Money::isZero($variance)) {
                $varianceAccount = GlAccount::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('no', '6140')
                    ->first();

                if (! $varianceAccount) {
                    throw new AccountingException('G/L Account [6140 - Cash Till Over / Short Variance] is missing.');
                }

                $cashBank = BankAccount::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->findOrFail($shift->cash_bank_account_id);
                $cashGlId = $this->postingGroupResolver->resolveBankGlAccountId($company, $cashBank);

                $absVar = Money::abs($variance);
                $isShort = Money::lt($variance, '0');

                $glLines = [
                    [
                        'gl_account_id' => $varianceAccount->id,
                        'description' => ($isShort ? 'Cash Short: ' : 'Cash Over: ')."Shift {$shift->shift_no}",
                        'debit_amount' => $isShort ? $absVar : '0',
                        'credit_amount' => $isShort ? '0' : $absVar,
                        'source_type' => 'shift',
                        'source_no' => $shift->shift_no,
                        'allow_indirect' => true,
                    ],
                    [
                        'gl_account_id' => $cashGlId,
                        'description' => ($isShort ? 'Till Short Adjustment: ' : 'Till Over Adjustment: ')."Shift {$shift->shift_no}",
                        'debit_amount' => $isShort ? '0' : $absVar,
                        'credit_amount' => $isShort ? $absVar : '0',
                        'source_type' => 'bank_account',
                        'source_no' => $cashBank->no,
                        'subledger_type' => 'bank_account',
                        'subledger_id' => $cashBank->id,
                        'allow_indirect' => true,
                    ],
                ];

                $posted = $this->glPostingService->postBatch($company, $glLines, [
                    'posting_date' => $closedTime->copy()->startOfDay(),
                    'document_type' => 'Shift Close',
                    'document_no' => $shift->shift_no,
                    'source_code' => 'SHIFT',
                ], $actor);

                $varianceRegId = $posted['register']->id;
            }

            $shift->update([
                'status' => Money::isZero($variance) ? 'approved' : 'closed',
                'closed_at' => $closedTime,
                'expected_cash' => $totals['expected_cash'],
                'counted_cash' => $counted,
                'cash_variance' => $variance,
                'expected_mpesa' => $totals['expected_mpesa'],
                'expected_card' => $totals['expected_card'],
                'expected_credit' => $totals['expected_credit'],
                'variance_gl_register_id' => $varianceRegId,
                'notes' => $notes,
            ]);

            $this->auditService->log($company, $actor, 'pos', 'shift_close', $shift, null, [
                'expected_cash' => $totals['expected_cash'],
                'counted_cash' => $counted,
                'cash_variance' => $variance,
            ]);

            return $shift->fresh();
        });
    }

    public function approveShiftVariance(Company $company, PosShift $shift, User $approver): PosShift
    {
        if (! $this->permissionResolver->can($approver, $company, 'pos.shifts.approve_variance')) {
            throw new DomainException('You do not have permission to approve shift variances.');
        }

        if ($shift->status !== 'closed') {
            throw new DomainException("Only closed shifts can be approved (current: {$shift->status}).");
        }

        $shift->update([
            'status' => 'approved',
            'approved_by_user_id' => $approver->id,
        ]);

        $this->auditService->log($company, $approver, 'pos', 'shift_approve_variance', $shift);

        return $shift->fresh();
    }
}
