<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Sales &amp; Receipts History</h1>
            <p class="text-sm text-slate-500">Reprint 80mm thermal receipts, inspect split tenders, or process audited refunds.</p>
        </div>
        <input wire:model.live.debounce.250ms="search" type="text" placeholder="Search receipt no..."
               class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-mono">
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5 text-left">Receipt No.</th>
                    <th class="px-4 py-2.5 text-left">Date</th>
                    <th class="px-4 py-2.5 text-left">Cashier / Table</th>
                    <th class="px-4 py-2.5 text-left">Tenders</th>
                    <th class="px-4 py-2.5 text-right">Total ({{ $company->currency_code }})</th>
                    <th class="px-4 py-2.5 text-center">Status</th>
                    <th class="px-4 py-2.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sales as $sale)
                    <tr>
                        <td class="px-4 py-2 font-mono font-bold">{{ $sale->receipt_no }}</td>
                        <td class="px-4 py-2">{{ ($sale->completed_at ?? $sale->created_at)->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-2">{{ $sale->cashier?->name }} @if($sale->table)<span class="ml-1 px-1 rounded bg-slate-100 font-mono text-[10px]">{{ $sale->table->code }}</span>@endif</td>
                        <td class="px-4 py-2">
                            @foreach($sale->payments as $p)
                                <span class="inline-block mr-1 px-1.5 py-0.5 rounded bg-slate-100 font-mono text-[10px] uppercase">{{ $p->payment_method }}: {{ number_format((float)$p->amount, 0) }}</span>
                            @endforeach
                        </td>
                        <td class="px-4 py-2 text-right font-mono font-bold">{{ number_format((float)$sale->total_amount, 2) }}</td>
                        <td class="px-4 py-2 text-center">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $sale->status === 'completed' ? 'bg-emerald-100 text-emerald-700' : ($sale->status === 'refunded' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">
                                {{ $sale->status }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap space-x-2">
                            <a href="{{ route('pos.receipt', $sale) }}" target="_blank" class="text-sky-700 hover:underline font-semibold">80mm</a>
                            @if($sale->status === 'completed')
                                @perm('pos.sales.refund.process')
                                <button wire:click="$set('refundSaleId', {{ $sale->id }})" class="text-rose-600 hover:underline font-semibold">Refund</button>
                                @endperm
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No POS sales recorded yet. Complete a sale in the POS Terminal.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($refundSaleId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Confirm Refund &amp; Reversal</h3>
                    <button wire:click="$set('refundSaleId', null)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="confirmRefund" class="p-6 space-y-4 text-sm">
                    <p class="text-xs text-slate-600">This reverses all associated G/L Registers (revenue + COGS) and restores FIFO stock.</p>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Reason for Refund</label>
                        <input wire:model="refundReason" type="text" required placeholder="e.g. Wrong drink poured" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('refundSaleId', null)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700">Process Refund</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
