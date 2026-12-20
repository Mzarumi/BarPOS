<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Petty Cash &amp; Market Expenses</h1>
            <p class="text-sm text-slate-500">
                Log daily kitchen gas, charcoal, spices, market runs, and cleaning supplies in seconds — auto-posting balanced double-entry records straight to the General Ledger.
            </p>
        </div>
        @if($maxCap !== null)
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 self-start sm:self-auto">
                Role Limit: {{ $company->currency_code }} {{ number_format($maxCap, 0) }} / voucher
            </span>
        @endif
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm font-medium">{{ $errorMessage }}</div>
    @endif

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Today's Vouchers</div>
            <div class="mt-1.5 text-xl font-bold font-mono text-slate-900">{{ $company->currency_code }} {{ number_format((float)$todayTotal, 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">MTD Kitchen (6170)</div>
            <div class="mt-1.5 text-xl font-bold font-mono text-emerald-700">{{ $company->currency_code }} {{ number_format((float)$mtdKitchen, 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">MTD Total Petty Cash</div>
            <div class="mt-1.5 text-xl font-bold font-mono text-slate-900">{{ $company->currency_code }} {{ number_format((float)$mtdTotal, 2) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">MTD Till vs M-Pesa</div>
            <div class="mt-1.5 text-xs font-mono text-slate-700 space-y-0.5">
                <div>Cash: <span class="font-bold">{{ number_format((float)$mtdCash, 0) }}</span></div>
                <div>M-Pesa: <span class="font-bold text-emerald-700">{{ number_format((float)$mtdMpesa, 0) }}</span></div>
            </div>
        </div>
    </div>

    <!-- Fast Voucher Entry Form -->
    @perm('accounting.expenses.create')
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold">New Expense Voucher</h2>
            <div class="flex flex-wrap gap-1.5 text-[11px]">
                <button type="button" wire:click="applyPreset('gas')" class="px-2.5 py-1 rounded-full bg-white/10 hover:bg-emerald-600 text-white font-semibold transition">LPG Gas &amp; Charcoal</button>
                <button type="button" wire:click="applyPreset('market')" class="px-2.5 py-1 rounded-full bg-white/10 hover:bg-emerald-600 text-white font-semibold transition">Fresh Market Run</button>
                <button type="button" wire:click="applyPreset('cleaning')" class="px-2.5 py-1 rounded-full bg-white/10 hover:bg-emerald-600 text-white font-semibold transition">Cleaning &amp; Supplies</button>
                <button type="button" wire:click="applyPreset('utilities')" class="px-2.5 py-1 rounded-full bg-white/10 hover:bg-emerald-600 text-white font-semibold transition">Power / Water</button>
            </div>
        </div>

        <form wire:submit="submitVoucher" class="p-5 space-y-4 text-xs">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Posting Date</label>
                    <input wire:model="postingDate" type="date" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    @error('postingDate') <div class="text-rose-600 mt-1">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Category</label>
                    <select wire:model="category" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Payee / Supplier</label>
                    <input wire:model="payee" type="text" placeholder="e.g. Wakulima Market / Total Gas" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    @error('payee') <div class="text-rose-600 mt-1">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Receipt / M-Pesa Ref</label>
                    <input wire:model="referenceNo" type="text" placeholder="Optional ref no." class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-4">
                    <label class="block font-semibold text-slate-600 mb-1">What was bought?</label>
                    <input wire:model="description" type="text" placeholder="e.g. Tomatoes, onions, charcoal sack" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    @error('description') <div class="text-rose-600 mt-1">{{ $message }}</div> @enderror
                </div>
                <div class="md:col-span-3">
                    <label class="block font-semibold text-slate-600 mb-1">Expense Account</label>
                    <select wire:model="expenseGlAccountId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @foreach($expenseAccounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->no }} — {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block font-semibold text-slate-600 mb-1">Paid From</label>
                    <select wire:model="bankAccountId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @foreach($bankAccounts as $b)
                            <option value="{{ $b->id }}">{{ $b->no }} — {{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-1">
                    <label class="block font-semibold text-slate-600 mb-1">Amount</label>
                    <input wire:model="amount" type="number" step="0.01" min="0.01" placeholder="0.00" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-right">
                    @error('amount') <div class="text-rose-600 mt-1">{{ $message }}</div> @enderror
                </div>
                <div class="md:col-span-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="submitVoucher"
                            class="w-full py-2 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-70 text-white font-bold shadow-xs transition">
                        <span wire:loading.remove wire:target="submitVoucher">Post Expense Voucher</span>
                        <span wire:loading wire:target="submitVoucher">Posting...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
    @endperm

    <!-- Filter Bar -->
    <div class="flex flex-col sm:flex-row gap-2 text-xs">
        <input wire:model.live.debounce.250ms="search" type="text" placeholder="Search voucher #, payee, description, or ref..."
               class="flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2">
        <select wire:model.live="categoryFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
            <option value="">All Categories</option>
            @foreach($categories as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <!-- Voucher History Table -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5 text-left">Voucher #</th>
                    <th class="px-4 py-2.5 text-left">Date</th>
                    <th class="px-4 py-2.5 text-left">Payee &amp; Description</th>
                    <th class="px-4 py-2.5 text-left">Expense Account</th>
                    <th class="px-4 py-2.5 text-left">Paid From</th>
                    <th class="px-4 py-2.5 text-right">Amount ({{ $company->currency_code }})</th>
                    <th class="px-4 py-2.5 text-center">Status</th>
                    <th class="px-4 py-2.5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($vouchers as $v)
                    <tr class="hover:bg-slate-50 {{ $v->status === 'reversed' ? 'opacity-65 bg-amber-50/40' : '' }}">
                        <td class="px-4 py-2.5 font-mono font-bold text-slate-900">
                            {{ $v->voucher_no }}
                            @if($v->reference_no)
                                <div class="text-[10px] text-slate-400 font-normal">Ref: {{ $v->reference_no }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $v->posting_date->format('Y-m-d') }}</td>
                        <td class="px-4 py-2.5">
                            <div class="font-semibold text-slate-900">{{ $v->payee }}</div>
                            <div class="text-slate-500">{{ $v->description }}</div>
                        </td>
                        <td class="px-4 py-2.5">
                            <span class="font-mono text-slate-500">{{ $v->expenseAccount?->no }}</span>
                            {{ $v->expenseAccount?->name }}
                        </td>
                        <td class="px-4 py-2.5 font-mono text-slate-600">{{ $v->bankAccount?->no }}</td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold text-slate-900">{{ number_format((float)$v->amount, 2) }}</td>
                        <td class="px-4 py-2.5 text-center">
                            @if($v->status === 'posted')
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold uppercase">Posted</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold uppercase">Reversed</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            @if($v->status === 'posted')
                                @perm('accounting.expenses.reverse')
                                <button wire:click="reverseVoucher({{ $v->id }})"
                                        wire:confirm="Reverse voucher {{ $v->voucher_no }} with mirror G/L entries?"
                                        class="px-2.5 py-1 rounded border border-rose-200 text-rose-700 hover:bg-rose-50 font-semibold">
                                    Reverse
                                </button>
                                @endperm
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-slate-400">No expense vouchers recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
