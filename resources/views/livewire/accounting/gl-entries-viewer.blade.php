<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">G/L Entries &amp; Registers</h1>
            <p class="text-sm text-slate-500">Immutable append-only General Ledger. Click any Document No. to run <strong>Find Entries</strong> across every ledger.</p>
        </div>
        <div class="flex items-center gap-2">
            <input wire:model.live.debounce.250ms="docSearch" type="text" placeholder="Filter Document No..."
                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-mono">
            @if($docSearch !== '')
                <button wire:click="findEntries('{{ $docSearch }}')" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">
                    Find Entries
                </button>
            @endif
        </div>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <div class="flex gap-2 border-b border-slate-200 pb-2 text-xs font-semibold">
        <button wire:click="$set('tab', 'entries')" class="px-3.5 py-2 rounded-lg {{ $tab === 'entries' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">
            G/L Entries
        </button>
        <button wire:click="$set('tab', 'registers')" class="px-3.5 py-2 rounded-lg {{ $tab === 'registers' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">
            G/L Registers (Reverse)
        </button>
    </div>

    @if($tab === 'entries')
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Entry #</th>
                        <th class="px-3 py-2.5 text-left">Date</th>
                        <th class="px-3 py-2.5 text-left">Document No.</th>
                        <th class="px-3 py-2.5 text-left">Account</th>
                        <th class="px-3 py-2.5 text-left">Description</th>
                        <th class="px-3 py-2.5 text-right">Debit</th>
                        <th class="px-3 py-2.5 text-right">Credit</th>
                        <th class="px-3 py-2.5 text-center">Source</th>
                        <th class="px-3 py-2.5 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($entries as $e)
                        <tr class="hover:bg-slate-50 {{ $e->reversed ? 'bg-amber-50/40' : '' }}">
                            <td class="px-3 py-2 font-mono text-slate-500">{{ $e->entry_no }}</td>
                            <td class="px-3 py-2">{{ $e->posting_date->format('Y-m-d') }}</td>
                            <td class="px-3 py-2">
                                <button wire:click="findEntries('{{ $e->document_no }}')" class="font-mono font-semibold text-emerald-700 hover:underline">
                                    {{ $e->document_no }}
                                </button>
                            </td>
                            <td class="px-3 py-2"><span class="font-mono text-slate-500">{{ $e->account?->no }}</span> {{ $e->account?->name }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $e->description }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ (float)$e->debit_amount > 0 ? number_format((float)$e->debit_amount, 2) : '' }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ (float)$e->credit_amount > 0 ? number_format((float)$e->credit_amount, 2) : '' }}</td>
                            <td class="px-3 py-2 text-center font-mono text-[10px] text-slate-500">
                                {{ $e->source_code }}
                                @if($e->itemLedgerRelations->isNotEmpty())
                                    <span class="ml-1 px-1 rounded bg-sky-100 text-sky-700 font-bold">ILE</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-center">
                                @if($e->reversed)
                                    <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">REV</span>
                                @else
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold">POSTED</span>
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
                        <th class="px-4 py-2.5 text-left">Register #</th>
                        <th class="px-4 py-2.5 text-left">Date</th>
                        <th class="px-4 py-2.5 text-left">Entry Range</th>
                        <th class="px-4 py-2.5 text-left">Source Code</th>
                        <th class="px-4 py-2.5 text-left">Posted By</th>
                        <th class="px-4 py-2.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($registers as $reg)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold">#{{ $reg->no }}</td>
                            <td class="px-4 py-2">{{ $reg->posting_date->format('Y-m-d') }}</td>
                            <td class="px-4 py-2 font-mono">{{ $reg->from_entry_no }} .. {{ $reg->to_entry_no }}</td>
                            <td class="px-4 py-2 font-mono">{{ $reg->source_code }}</td>
                            <td class="px-4 py-2">{{ $reg->postedBy?->name ?? 'System' }}</td>
                            <td class="px-4 py-2 text-right">
                                @if($reg->source_code !== 'REVERSAL')
                                    @perm('accounting.gl.entries.reverse')
                                    <button wire:click="reverseRegister({{ $reg->id }})"
                                            class="px-2.5 py-1 rounded border border-amber-300 bg-amber-50 text-amber-800 font-semibold hover:bg-amber-100">
                                        Reverse Register
                                    </button>
                                    @endperm
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- Find Entries Modal -->
    @if($showFindModal && $findResults)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Find Entries — Document <span class="font-mono text-emerald-400">{{ $findDocNo }}</span></h3>
                    <button wire:click="$set('showFindModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">G/L Entries</div><div class="text-lg font-bold">{{ $findResults['gl_entries']->count() }}</div></div>
                        <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Item Ledger</div><div class="text-lg font-bold">{{ $findResults['item_ledger_entries']->count() }}</div></div>
                        <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Value Entries</div><div class="text-lg font-bold">{{ $findResults['value_entries']->count() }}</div></div>
                        <div class="p-3 rounded-lg bg-slate-50 border"><div class="text-slate-500">Bank / VAT</div><div class="text-lg font-bold">{{ $findResults['bank_entries']->count() }} / {{ $findResults['vat_entries']->count() }}</div></div>
                    </div>

                    @if($findResults['gl_entries']->isNotEmpty())
                        <div>
                            <div class="font-bold text-slate-700 mb-1">G/L Entries</div>
                            <table class="min-w-full border text-xs divide-y">
                                @foreach($findResults['gl_entries'] as $ge)
                                    <tr>
                                        <td class="px-2 py-1 font-mono">{{ $ge->account?->no }} {{ $ge->account?->name }}</td>
                                        <td class="px-2 py-1 text-right font-mono">Dr {{ number_format((float)$ge->debit_amount, 2) }}</td>
                                        <td class="px-2 py-1 text-right font-mono">Cr {{ number_format((float)$ge->credit_amount, 2) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endif

                    @if($findResults['value_entries']->isNotEmpty())
                        <div>
                            <div class="font-bold text-slate-700 mb-1">Value Entries (Costing &amp; Sales)</div>
                            <table class="min-w-full border text-xs divide-y">
                                @foreach($findResults['value_entries'] as $ve)
                                    <tr>
                                        <td class="px-2 py-1">{{ $ve->item?->name }} ({{ $ve->location?->code }})</td>
                                        <td class="px-2 py-1 text-right font-mono">Qty {{ number_format((float)$ve->valued_quantity, 2) }}</td>
                                        <td class="px-2 py-1 text-right font-mono">Cost {{ number_format((float)$ve->cost_amount_actual, 2) }}</td>
                                        <td class="px-2 py-1 text-right font-mono">Sales {{ number_format((float)$ve->sales_amount_actual, 2) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
