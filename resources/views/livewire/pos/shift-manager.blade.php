<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Cashier Shifts &amp; Reconciliation</h1>
        <p class="text-sm text-slate-500">
            Supports <strong>Blind Cash Counts</strong>: cashiers without <code class="font-mono text-xs bg-slate-100 px-1 rounded">pos.shifts.view_expected_cash</code> cannot see expected cash before closing. Any variance auto-posts to G/L 6140.
        </p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    @if(! $activeShift)
        <form wire:submit="openShift" class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs grid grid-cols-1 md:grid-cols-4 gap-3 items-end text-sm">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Location</label>
                <select wire:model="locationId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Cash Till</label>
                <select wire:model="cashBankAccountId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    @foreach($cashTills as $b)<option value="{{ $b->id }}">{{ $b->no }} — {{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Opening Float ({{ $company->currency_code }})</label>
                <input wire:model="openingFloat" type="number" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
            </div>
            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Open Shift</button>
        </form>
    @else
        <div class="bg-white rounded-xl border-2 border-emerald-500 p-5 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold">OPEN SHIFT</span>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">{{ $activeShift->shift_no }} · {{ $activeShift->location?->name }}</h2>
                    <p class="text-xs text-slate-500">Opened {{ $activeShift->opened_at->format('Y-m-d H:i') }} · Float: {{ $company->currency_code }} {{ number_format((float)$activeShift->opening_float, 2) }}</p>
                </div>
                <a href="{{ route('pos.terminal') }}" class="px-4 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-700">Open POS Terminal →</a>
            </div>

            @if($canViewExpected && $liveTotals)
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Expected Cash</div><div class="text-base font-bold font-mono">{{ number_format((float)$liveTotals['expected_cash'], 2) }}</div></div>
                    <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Expected M-Pesa</div><div class="text-base font-bold font-mono">{{ number_format((float)$liveTotals['expected_mpesa'], 2) }}</div></div>
                    <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Expected Card</div><div class="text-base font-bold font-mono">{{ number_format((float)$liveTotals['expected_card'], 2) }}</div></div>
                    <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Credit Tabs (A/R)</div><div class="text-base font-bold font-mono">{{ number_format((float)$liveTotals['expected_credit'], 2) }}</div></div>
                </div>
            @else
                <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium">
                    Blind Cash Count mode active — enter your physically counted drawer cash below to close and reconcile this shift.
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end text-sm pt-2 border-t">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Physically Counted Cash ({{ $company->currency_code }})</label>
                    <input wire:model="countedCash" type="number" step="0.01" placeholder="Enter drawer count..." class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Notes</label>
                    <input wire:model="closeNotes" type="text" placeholder="Optional handover notes" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <button wire:click="closeShift({{ $activeShift->id }})" class="px-4 py-2 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700">
                    Close &amp; Reconcile Shift
                </button>
            </div>
        </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5 text-left">Shift #</th>
                    <th class="px-4 py-2.5 text-left">Cashier</th>
                    <th class="px-4 py-2.5 text-left">Status</th>
                    <th class="px-4 py-2.5 text-right">Float</th>
                    <th class="px-4 py-2.5 text-right">Expected Cash</th>
                    <th class="px-4 py-2.5 text-right">Counted</th>
                    <th class="px-4 py-2.5 text-right">Variance</th>
                    <th class="px-4 py-2.5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($shifts as $s)
                    <tr>
                        <td class="px-4 py-2 font-mono font-semibold">{{ $s->shift_no }}</td>
                        <td class="px-4 py-2">{{ $s->user?->name }}</td>
                        <td class="px-4 py-2">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $s->status === 'approved' ? 'bg-emerald-100 text-emerald-700' : ($s->status === 'closed' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800') }}">
                                {{ $s->status }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-right font-mono">{{ number_format((float)$s->opening_float, 2) }}</td>
                        <td class="px-4 py-2 text-right font-mono">
                            {{ ($s->status === 'open' && !$canViewExpected) ? 'HIDDEN' : number_format((float)$s->expected_cash, 2) }}
                        </td>
                        <td class="px-4 py-2 text-right font-mono">{{ $s->counted_cash !== null ? number_format((float)$s->counted_cash, 2) : '—' }}</td>
                        <td class="px-4 py-2 text-right font-mono font-bold {{ (float)$s->cash_variance < 0 ? 'text-rose-600' : ((float)$s->cash_variance > 0 ? 'text-amber-600' : 'text-emerald-700') }}">
                            {{ number_format((float)$s->cash_variance, 2) }}
                        </td>
                        <td class="px-4 py-2 text-right">
                            @if($s->status === 'closed')
                                @perm('pos.shifts.approve_variance')
                                <button wire:click="approveVariance({{ $s->id }})" class="px-2 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold hover:bg-emerald-700">
                                    Approve
                                </button>
                                @endperm
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">No shifts recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
