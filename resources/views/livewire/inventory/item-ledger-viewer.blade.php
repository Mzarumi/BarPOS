<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Items, Item Ledger &amp; Value Entries</h1>
            <p class="text-sm text-slate-500">Full ERP inventory subledger with FIFO open-lot tracking, Value Entries, and automatic G/L posting.</p>
        </div>
        @if(auth()->user()->hasPermission('inventory.adjustments.positive') || auth()->user()->hasPermission('inventory.adjustments.negative'))
        <button wire:click="openMoveModal" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-xs">
            + Post Stock Movement
        </button>
        @endif
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2 text-xs font-semibold">
        <button wire:click="$set('tab', 'items')" class="px-3.5 py-2 rounded-lg {{ $tab === 'items' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Items &amp; Valuation</button>
        <button wire:click="$set('tab', 'ile')" class="px-3.5 py-2 rounded-lg {{ $tab === 'ile' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Item Ledger Entries (Qty)</button>
        <button wire:click="$set('tab', 'value')" class="px-3.5 py-2 rounded-lg {{ $tab === 'value' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Value Entries (Cost &amp; G/L)</button>
    </div>

    @if($tab === 'items')
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Item No.</th>
                        <th class="px-4 py-2.5 text-left">Name</th>
                        <th class="px-4 py-2.5 text-left">Posting Groups</th>
                        <th class="px-4 py-2.5 text-right">On Hand</th>
                        <th class="px-4 py-2.5 text-right">Unit Price</th>
                        <th class="px-4 py-2.5 text-right">FIFO Valuation</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($items as $item)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $item->no }}</td>
                            <td class="px-4 py-2">
                                <div class="font-medium text-slate-900">{{ $item->name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $item->category?->name }} · {{ $item->base_unit_of_measure }}</div>
                            </td>
                            <td class="px-4 py-2 font-mono text-[10px] text-slate-500">
                                INV: {{ $item->inventoryPostingGroup?->code }} | PROD: {{ $item->genProdPostingGroup?->code }}
                            </td>
                            <td class="px-4 py-2 text-right font-mono font-bold">{{ number_format((float)($stockQty[$item->id] ?? 0), 2) }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ number_format((float)$item->unit_price, 2) }}</td>
                            <td class="px-4 py-2 text-right font-mono font-semibold text-emerald-700">{{ number_format((float)($stockVal[$item->id] ?? 0), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'ile')
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Entry #</th>
                        <th class="px-3 py-2.5 text-left">Date</th>
                        <th class="px-3 py-2.5 text-left">Type</th>
                        <th class="px-3 py-2.5 text-left">Document No.</th>
                        <th class="px-3 py-2.5 text-left">Item</th>
                        <th class="px-3 py-2.5 text-left">Location</th>
                        <th class="px-3 py-2.5 text-right">Quantity</th>
                        <th class="px-3 py-2.5 text-right">Remaining Qty</th>
                        <th class="px-3 py-2.5 text-center">Open</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($ileEntries as $ile)
                        <tr>
                            <td class="px-3 py-2 font-mono text-slate-500">{{ $ile->entry_no }}</td>
                            <td class="px-3 py-2">{{ $ile->posting_date->format('Y-m-d') }}</td>
                            <td class="px-3 py-2 capitalize">{{ str_replace('_', ' ', $ile->entry_type) }}</td>
                            <td class="px-3 py-2 font-mono">{{ $ile->document_no }}</td>
                            <td class="px-3 py-2">{{ $ile->item?->name }}</td>
                            <td class="px-3 py-2 font-mono">{{ $ile->location?->code }}</td>
                            <td class="px-3 py-2 text-right font-mono {{ (float)$ile->quantity < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ number_format((float)$ile->quantity, 2) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format((float)$ile->remaining_quantity, 2) }}</td>
                            <td class="px-3 py-2 text-center">
                                @if($ile->open)
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold">OPEN</span>
                                @else
                                    <span class="text-slate-400">Closed</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Entry #</th>
                        <th class="px-3 py-2.5 text-left">Date</th>
                        <th class="px-3 py-2.5 text-left">Document No.</th>
                        <th class="px-3 py-2.5 text-left">Item</th>
                        <th class="px-3 py-2.5 text-right">Valued Qty</th>
                        <th class="px-3 py-2.5 text-right">Unit Cost</th>
                        <th class="px-3 py-2.5 text-right">Cost Actual</th>
                        <th class="px-3 py-2.5 text-right">Sales Actual</th>
                        <th class="px-3 py-2.5 text-center">G/L Links</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($valueEntries as $ve)
                        <tr>
                            <td class="px-3 py-2 font-mono text-slate-500">{{ $ve->entry_no }}</td>
                            <td class="px-3 py-2">{{ $ve->posting_date->format('Y-m-d') }}</td>
                            <td class="px-3 py-2 font-mono">{{ $ve->document_no }}</td>
                            <td class="px-3 py-2">{{ $ve->item?->name }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format((float)$ve->valued_quantity, 2) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format((float)$ve->cost_per_unit, 2) }}</td>
                            <td class="px-3 py-2 text-right font-mono {{ (float)$ve->cost_amount_actual < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ number_format((float)$ve->cost_amount_actual, 2) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format((float)$ve->sales_amount_actual, 2) }}</td>
                            <td class="px-3 py-2 text-center font-mono">
                                <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 text-[10px] font-bold">{{ $ve->glRelations->count() }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($showMoveModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Post Stock Movement (ILE → Value → G/L)</h3>
                    <button wire:click="$set('showMoveModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="postMovement" class="p-6 space-y-4 text-sm">
                    @if($errorMessage)
                        <div class="p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-700 text-xs">{{ $errorMessage }}</div>
                    @endif
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Movement Type</label>
                        <select wire:model="moveType" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            <option value="positive_adjmt">Positive Adjustment (Stock In)</option>
                            <option value="purchase">Purchase Receipt (Stock In)</option>
                            <option value="negative_adjmt">Negative Adjustment / Wastage (FIFO Out)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Item</label>
                        <select wire:model="moveItemId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            @foreach($items as $i)<option value="{{ $i->id }}">{{ $i->no }} — {{ $i->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Location</label>
                        <select wire:model="moveLocationId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Quantity</label>
                            <input wire:model="moveQty" type="number" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Unit Cost (blank = item cost)</label>
                            <input wire:model="moveUnitCost" type="number" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Document No.</label>
                        <input wire:model="moveDocNo" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showMoveModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Post Entry</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
