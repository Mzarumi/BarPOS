<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">General Journal</h1>
            <p class="text-sm text-slate-500">Post balanced double-entry journals or subledger bank/cash movements straight into immutable G/L Registers.</p>
        </div>
        @perm('accounting.gl.journals.post')
        <button wire:click="postBatch" wire:loading.attr="disabled" wire:target="postBatch" {{ $lines->isEmpty() ? 'disabled' : '' }}
                class="px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 text-white text-sm font-semibold shadow-xs">
            <span wire:loading.remove wire:target="postBatch">Post Journal Batch</span>
            <span wire:loading wire:target="postBatch">Posting...</span>
        </button>
        @endperm
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    @perm('accounting.gl.journals.create')
    <form wire:submit="addLine" class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-3 text-xs">
        <div class="font-bold text-slate-700 uppercase tracking-wider">Add Journal Line</div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Posting Date</label>
                <input wire:model="postingDate" type="date" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Document No.</label>
                <input wire:model="documentNo" type="text" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Account Type</label>
                <select wire:model.live="accountType" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    <option value="gl_account">G/L Account</option>
                    <option value="bank_account">Bank / Cash / M-Pesa</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Account No.</label>
                <select wire:model="accountNo" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    <option value="">Select Account...</option>
                    @if($accountType === 'bank_account')
                        @foreach($bankAccounts as $b)<option value="{{ $b->no }}">{{ $b->no }} — {{ $b->name }}</option>@endforeach
                    @else
                        @foreach($glAccounts as $a)<option value="{{ $a->no }}">{{ $a->no }} — {{ $a->name }}</option>@endforeach
                    @endif
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <div class="md:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Description</label>
                <input wire:model="description" type="text" placeholder="e.g. Monthly Rent Payment" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Debit</label>
                <input wire:model="debitAmount" type="number" step="0.01" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Credit</label>
                <input wire:model="creditAmount" type="number" step="0.01" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Bal. Bank/Cash (Optional)</label>
                <select wire:model="balAccountNo" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    <option value="">None (Multi-line)</option>
                    @foreach($bankAccounts as $b)<option value="{{ $b->no }}">{{ $b->no }} — {{ $b->name }}</option>@endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-700">+ Add Line</button>
        </div>
    </form>
    @endperm

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5 text-left">Date</th>
                    <th class="px-4 py-2.5 text-left">Document No.</th>
                    <th class="px-4 py-2.5 text-left">Account</th>
                    <th class="px-4 py-2.5 text-left">Description</th>
                    <th class="px-4 py-2.5 text-right">Debit</th>
                    <th class="px-4 py-2.5 text-right">Credit</th>
                    <th class="px-4 py-2.5 text-left">Bal. Account</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($lines as $line)
                    <tr>
                        <td class="px-4 py-2">{{ $line->posting_date->format('Y-m-d') }}</td>
                        <td class="px-4 py-2 font-mono">{{ $line->document_no }}</td>
                        <td class="px-4 py-2 font-mono">{{ $line->account_type }}: {{ $line->account_no }}</td>
                        <td class="px-4 py-2">{{ $line->description }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ number_format((float)$line->debit_amount, 2) }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ number_format((float)$line->credit_amount, 2) }}</td>
                        <td class="px-4 py-2 font-mono text-slate-500">{{ $line->bal_account_no ?: '—' }}</td>
                        <td class="px-4 py-2 text-right">
                            @perm('accounting.gl.journals.delete')
                            <button wire:click="deleteLine({{ $line->id }})" class="text-rose-600 hover:underline font-semibold">Remove</button>
                            @endperm
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">No draft journal lines yet.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="bg-slate-50 font-bold text-xs">
                <tr>
                    <td colspan="4" class="px-4 py-2.5 text-right">Effective Batch Totals:</td>
                    <td class="px-4 py-2.5 text-right font-mono">{{ number_format((float)$totalDr, 2) }}</td>
                    <td class="px-4 py-2.5 text-right font-mono">{{ number_format((float)$totalCr, 2) }}</td>
                    <td colspan="2" class="px-4 py-2.5">
                        @if(\App\Modules\Core\Support\Money::isZero($diff))
                            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">Balanced</span>
                        @else
                            <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800">Out by {{ number_format((float)$diff, 2) }}</span>
                        @endif
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
