<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Chart of Accounts</h1>
            <p class="text-sm text-slate-500">Structured ERP hierarchy with Headings, Posting accounts, and live Totaling ranges.</p>
        </div>
        @perm('accounting.coa.create')
        <button wire:click="openCreateModal" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-xs">
            + New G/L Account
        </button>
        @endperm
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif

    <div class="flex flex-col sm:flex-row gap-3">
        <input wire:model.live.debounce.250ms="search" type="text" placeholder="Search account no. or name..."
               class="flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm">
        <select wire:model.live="categoryFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">All Categories</option>
            <option value="assets">Assets</option>
            <option value="liabilities">Liabilities</option>
            <option value="equity">Equity</option>
            <option value="income">Income</option>
            <option value="cogs">COGS</option>
            <option value="expense">Expense</option>
        </select>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-2.5 text-left">No.</th>
                        <th class="px-4 py-2.5 text-left">Name</th>
                        <th class="px-4 py-2.5 text-left">Statement</th>
                        <th class="px-4 py-2.5 text-left">Type</th>
                        <th class="px-4 py-2.5 text-left">Totaling</th>
                        <th class="px-4 py-2.5 text-center">Direct Post</th>
                        <th class="px-4 py-2.5 text-right">Balance ({{ $company->currency_code }})</th>
                        <th class="px-4 py-2.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($rows as $row)
                        @php
                            $acc = $row['account'];
                            $isBold = in_array($acc->account_type, ['heading', 'total', 'end_total'], true);
                        @endphp
                        <tr class="hover:bg-slate-50 {{ $isBold ? 'bg-slate-50/70 font-bold text-slate-900' : 'text-slate-700' }} {{ $acc->blocked ? 'opacity-50 line-through' : '' }}">
                            <td class="px-4 py-2 font-mono">{{ $acc->no }}</td>
                            <td class="px-4 py-2" style="padding-left: {{ 16 + ($acc->indentation * 18) }}px">
                                {{ $acc->name }}
                            </td>
                            <td class="px-4 py-2 uppercase text-[10px] text-slate-500">{{ $acc->income_balance === 'balance_sheet' ? 'BS' : 'P&L' }}</td>
                            <td class="px-4 py-2 capitalize">{{ str_replace('_', '-', $acc->account_type) }}</td>
                            <td class="px-4 py-2 font-mono text-slate-500">{{ $acc->totaling }}</td>
                            <td class="px-4 py-2 text-center">
                                @if($acc->account_type === 'posting')
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $acc->direct_posting ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $acc->direct_posting ? 'Yes' : 'Control' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right font-mono">
                                {{ $acc->account_type === 'heading' || $acc->account_type === 'begin_total' ? '' : number_format((float)$row['balance'], 2) }}
                            </td>
                            <td class="px-4 py-2 text-right whitespace-nowrap space-x-1">
                                @perm('accounting.coa.edit')
                                <button wire:click="openEditModal({{ $acc->id }})" class="text-sky-700 hover:underline font-semibold">Edit</button>
                                @endperm
                                @perm('accounting.coa.block')
                                <button wire:click="toggleBlock({{ $acc->id }})" class="text-amber-700 hover:underline font-semibold">
                                    {{ $acc->blocked ? 'Unblock' : 'Block' }}
                                </button>
                                @endperm
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">{{ $editingId ? 'Edit G/L Account' : 'Create G/L Account' }}</h3>
                    <button wire:click="$set('showModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="save" class="p-6 space-y-4 text-sm">
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">No.</label>
                            <input wire:model="no" type="text" {{ $editingId ? 'disabled' : '' }} class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono disabled:bg-slate-100">
                            @error('no') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Name</label>
                            <input wire:model="name" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Statement</label>
                            <select wire:model="incomeBalance" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="balance_sheet">Balance Sheet</option>
                                <option value="income_statement">Income Statement</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
                            <select wire:model="accountCategory" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="assets">Assets</option>
                                <option value="liabilities">Liabilities</option>
                                <option value="equity">Equity</option>
                                <option value="income">Income</option>
                                <option value="cogs">COGS</option>
                                <option value="expense">Expense</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Account Type</label>
                            <select wire:model="accountType" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="posting">Posting</option>
                                <option value="heading">Heading</option>
                                <option value="begin_total">Begin-Total</option>
                                <option value="end_total">End-Total</option>
                                <option value="total">Total</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Totaling (e.g. 6110..6190)</label>
                            <input wire:model="totaling" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-700">
                        <input wire:model="directPosting" type="checkbox" class="rounded border-slate-300 text-emerald-600">
                        Allow Direct Posting from General Journals
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Save Account</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
