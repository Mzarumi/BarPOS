<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Tables &amp; Open Tabs</h1>
        <p class="text-sm text-slate-500">Manage floor tables, resume open waiter bills in the POS Terminal, or transfer open orders between tables.</p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <form wire:submit="createTable" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-2 md:grid-cols-5 gap-2 text-xs items-end">
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Code</label>
            <input wire:model="newCode" type="text" placeholder="T5" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono uppercase">
        </div>
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Table Name</label>
            <input wire:model="newName" type="text" placeholder="Table 5" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
        </div>
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Area</label>
            <input wire:model="newArea" type="text" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
        </div>
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Seats</label>
            <input wire:model="newCapacity" type="number" min="1" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
        </div>
        <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">+ Add Table</button>
    </form>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        @foreach($tables as $t)
            @php $open = $t->openSale; @endphp
            <div class="bg-white rounded-xl border-2 {{ $open ? 'border-amber-400' : 'border-slate-200' }} p-5 shadow-xs space-y-3">
                <div class="flex items-start justify-between">
                    <div>
                        <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-800">{{ $t->code }}</span>
                        <h3 class="mt-1.5 text-base font-bold text-slate-900">{{ $t->name }}</h3>
                        <p class="text-xs text-slate-500">{{ $t->area }} · {{ $t->capacity }} seats</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $open ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">
                        {{ $open ? 'Occupied' : 'Available' }}
                    </span>
                </div>

                @if($open)
                    <div class="p-3 rounded-lg bg-amber-50 text-xs space-y-1">
                        <div class="font-mono font-bold text-amber-900">{{ $open->receipt_no }}</div>
                        <div class="text-amber-800 font-mono text-sm font-bold">{{ $company->currency_code }} {{ number_format((float)$open->total_amount, 2) }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('pos.terminal', ['saleId' => $open->id]) }}" class="flex-1 text-center py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-700">
                            Resume / Pay
                        </a>
                        @perm('pos.tables.transfer_order')
                        <button wire:click="$set('transferSaleId', {{ $open->id }})" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold hover:bg-slate-50">
                            Transfer
                        </button>
                        @endperm
                    </div>
                @else
                    <a href="{{ route('pos.terminal', ['tableId' => $t->id]) }}" class="block text-center py-1.5 rounded-lg border border-emerald-600 text-emerald-700 text-xs font-semibold hover:bg-emerald-50">
                        Start Order
                    </a>
                @endif
            </div>
        @endforeach
    </div>

    @if($transferSaleId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Transfer Order to Table</h3>
                    <button wire:click="$set('transferSaleId', null)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="transferOrder" class="p-6 space-y-4 text-sm">
                    <select wire:model="transferTargetTableId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">Select Available Table...</option>
                        @foreach($availableTables as $at)
                            <option value="{{ $at->id }}">{{ $at->code }} — {{ $at->name }}</option>
                        @endforeach
                    </select>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('transferSaleId', null)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Transfer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
