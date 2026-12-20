<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Purchasing &amp; Suppliers</h1>
        <p class="text-sm text-slate-500">Order crates/packs from suppliers, automatically convert into base bottles on receipt, and post Input VAT + Accounts Payable.</p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <div class="flex gap-2 border-b border-slate-200 pb-2 text-xs font-semibold">
        <button wire:click="$set('tab', 'orders')" class="px-3.5 py-2 rounded-lg {{ $tab === 'orders' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Purchase Orders</button>
        <button wire:click="$set('tab', 'vendors')" class="px-3.5 py-2 rounded-lg {{ $tab === 'vendors' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Suppliers &amp; A/P Balances</button>
    </div>

    @if($tab === 'orders')
        @perm('purchasing.orders.create')
        <form wire:submit="createPo" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-7 gap-2 text-xs items-end">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Supplier</label>
                <select wire:model="vendorId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    @foreach($vendors as $v)<option value="{{ $v->id }}">{{ $v->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Item</label>
                <select wire:model="itemId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    @foreach($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Unit (UoM)</label>
                <input wire:model="uomCode" type="text" placeholder="CRATE-25 or BTL" class="w-full rounded border border-slate-300 px-2 py-1.5 font-mono uppercase">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Qty</label>
                <input wire:model="qtyOrdered" type="number" step="0.01" class="w-full rounded border border-slate-300 px-2 py-1.5 font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Unit Cost (ex-VAT)</label>
                <input wire:model="unitCost" type="number" step="0.01" class="w-full rounded border border-slate-300 px-2 py-1.5 font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">VAT %</label>
                <input wire:model="vatPercent" type="number" step="0.01" class="w-full rounded border border-slate-300 px-2 py-1.5 font-mono">
            </div>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-700">+ Create PO</button>
        </form>
        @endperm

        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">PO #</th>
                        <th class="px-4 py-2.5 text-left">Supplier</th>
                        <th class="px-4 py-2.5 text-left">Lines (UoM → Base)</th>
                        <th class="px-4 py-2.5 text-right">Total ({{ $company->currency_code }})</th>
                        <th class="px-4 py-2.5 text-center">Status</th>
                        <th class="px-4 py-2.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($orders as $po)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold">{{ $po->po_no }}</td>
                            <td class="px-4 py-2">{{ $po->vendor?->name }}</td>
                            <td class="px-4 py-2 space-y-0.5">
                                @foreach($po->lines as $l)
                                    <div>{{ $l->item?->name }}: <span class="font-mono font-semibold">{{ number_format((float)$l->quantity_ordered, 0) }} {{ $l->unit_of_measure_code }}</span> ({{ number_format((float)$l->quantity_ordered * (float)$l->qty_per_unit_of_measure, 0) }} base)</div>
                                @endforeach
                            </td>
                            <td class="px-4 py-2 text-right font-mono font-bold">{{ number_format((float)$po->total_amount, 2) }}</td>
                            <td class="px-4 py-2 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $po->status === 'invoiced' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $po->status }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-right">
                                @if($po->status === 'draft')
                                    @perm('purchasing.orders.receive')
                                    <button wire:click="receivePo({{ $po->id }})" wire:loading.attr="disabled" wire:target="receivePo({{ $po->id }})"
                                            class="px-3 py-1 rounded bg-emerald-600 text-white font-semibold hover:bg-emerald-700 disabled:opacity-70">
                                        <span wire:loading.remove wire:target="receivePo({{ $po->id }})">Receive &amp; Post</span>
                                        <span wire:loading wire:target="receivePo({{ $po->id }})">Receiving...</span>
                                    </button>
                                    @endperm
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No purchase orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        @perm('purchasing.vendors.manage')
        <form wire:submit="createVendor" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-3 gap-2 text-xs items-end">
            <input wire:model="vendorName" type="text" placeholder="Supplier Name" class="rounded border border-slate-300 px-3 py-2">
            <input wire:model="vendorPhone" type="text" placeholder="Phone Number" class="rounded border border-slate-300 px-3 py-2">
            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">+ Add Supplier</button>
        </form>
        @endperm

        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Vendor No.</th>
                        <th class="px-4 py-2.5 text-left">Name</th>
                        <th class="px-4 py-2.5 text-left">Phone</th>
                        <th class="px-4 py-2.5 text-right">A/P Balance ({{ $company->currency_code }})</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($vendors as $v)
                        <tr>
                            <td class="px-4 py-2 font-mono">{{ $v->no }}</td>
                            <td class="px-4 py-2 font-semibold">{{ $v->name }}</td>
                            <td class="px-4 py-2 font-mono text-slate-500">{{ $v->phone }}</td>
                            <td class="px-4 py-2 text-right font-mono font-bold">{{ number_format((float)($apBalances[$v->id] ?? 0) * -1, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
