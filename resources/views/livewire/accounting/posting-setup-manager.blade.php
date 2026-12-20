<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Posting Groups &amp; Setup Matrices</h1>
        <p class="text-sm text-slate-500">The smart ERP posting translation layer connecting Items, Locations, Cash/M-Pesa, Customers &amp; Suppliers to G/L Accounts.</p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2 text-xs font-semibold">
        @foreach(['general' => 'General Posting Setup', 'inventory' => 'Inventory Posting Setup', 'subledgers' => 'Bank, Customer & Vendor Groups', 'vat' => 'VAT Posting Setup'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')"
                    class="px-3.5 py-2 rounded-lg transition {{ $tab === $key ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if($tab === 'general')
        @perm('accounting.posting_groups.configure')
        <form wire:submit="saveGeneralSetup" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-6 gap-2 text-xs items-end">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Gen. Bus. Group</label>
                <select wire:model="gpsBusId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">(Blank / Default)</option>
                    @foreach($genBusGroups as $g)<option value="{{ $g->id }}">{{ $g->code }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Gen. Prod. Group</label>
                <select wire:model="gpsProdId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">Select...</option>
                    @foreach($genProdGroups as $g)<option value="{{ $g->id }}">{{ $g->code }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Sales Account</label>
                <select wire:model="gpsSalesId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">--</option>
                    @foreach($glAccounts as $a)<option value="{{ $a->id }}">{{ $a->no }} {{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">COGS Account</label>
                <select wire:model="gpsCogsId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">--</option>
                    @foreach($glAccounts as $a)<option value="{{ $a->id }}">{{ $a->no }} {{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Inv. Adjmt Acct</label>
                <select wire:model="gpsAdjId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">--</option>
                    @foreach($glAccounts as $a)<option value="{{ $a->id }}">{{ $a->no }} {{ $a->name }}</option>@endforeach
                </select>
            </div>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Save Rule</button>
        </form>
        @endperm

        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Gen. Bus. Group</th>
                        <th class="px-4 py-2.5 text-left">Gen. Prod. Group</th>
                        <th class="px-4 py-2.5 text-left">Sales Account</th>
                        <th class="px-4 py-2.5 text-left">COGS Account</th>
                        <th class="px-4 py-2.5 text-left">Inv. Adjmt / Wastage</th>
                        <th class="px-4 py-2.5 text-left">Direct Cost Applied</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($generalSetups as $s)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $s->genBusPostingGroup?->code ?? '(BLANK)' }}</td>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $s->genProdPostingGroup?->code }}</td>
                            <td class="px-4 py-2">{{ $s->salesAccount?->no }} {{ $s->salesAccount?->name }}</td>
                            <td class="px-4 py-2">{{ $s->cogsAccount?->no }} {{ $s->cogsAccount?->name }}</td>
                            <td class="px-4 py-2">{{ $s->inventoryAdjmtAccount?->no }} {{ $s->inventoryAdjmtAccount?->name }}</td>
                            <td class="px-4 py-2">{{ $s->directCostAppliedAccount?->no }} {{ $s->directCostAppliedAccount?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'inventory')
        @perm('accounting.posting_groups.configure')
        <form wire:submit="saveInventorySetup" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-4 gap-2 text-xs items-end">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Location</label>
                <select wire:model="ipsLocationId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">Select...</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Inventory Posting Group</label>
                <select wire:model="ipsGroupId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">Select...</option>
                    @foreach($invGroups as $g)<option value="{{ $g->id }}">{{ $g->code }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Inventory Asset G/L</label>
                <select wire:model="ipsAccountId" class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">Select...</option>
                    @foreach($glAccounts as $a)<option value="{{ $a->id }}">{{ $a->no }} {{ $a->name }}</option>@endforeach
                </select>
            </div>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Save Mapping</button>
        </form>
        @endperm

        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Location</th>
                        <th class="px-4 py-2.5 text-left">Inventory Posting Group</th>
                        <th class="px-4 py-2.5 text-left">Inventory Asset G/L Account</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($inventorySetups as $s)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $s->location?->code }} — {{ $s->location?->name }}</td>
                            <td class="px-4 py-2 font-mono">{{ $s->inventoryPostingGroup?->code }}</td>
                            <td class="px-4 py-2">{{ $s->inventoryAccount?->no }} {{ $s->inventoryAccount?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'subledgers')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b text-xs font-bold uppercase text-slate-600">Bank / Cash / M-Pesa Groups</div>
                <table class="min-w-full text-xs divide-y divide-slate-100">
                    @foreach($bankGroups as $g)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $g->code }}</td>
                            <td class="px-4 py-2">{{ $g->glBankAccount?->no }} {{ $g->glBankAccount?->name }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b text-xs font-bold uppercase text-slate-600">Customer Posting Groups (A/R)</div>
                <table class="min-w-full text-xs divide-y divide-slate-100">
                    @foreach($customerGroups as $g)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $g->code }}</td>
                            <td class="px-4 py-2">{{ $g->receivablesAccount?->no }} {{ $g->receivablesAccount?->name }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b text-xs font-bold uppercase text-slate-600">Vendor Posting Groups (A/P)</div>
                <table class="min-w-full text-xs divide-y divide-slate-100">
                    @foreach($vendorGroups as $g)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $g->code }}</td>
                            <td class="px-4 py-2">{{ $g->payablesAccount?->no }} {{ $g->payablesAccount?->name }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    @else
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">VAT Bus.</th>
                        <th class="px-4 py-2.5 text-left">VAT Prod.</th>
                        <th class="px-4 py-2.5 text-right">VAT %</th>
                        <th class="px-4 py-2.5 text-left">Sales VAT Output Acct</th>
                        <th class="px-4 py-2.5 text-left">Purchase VAT Input Acct</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($vatSetups as $s)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $s->vatBusPostingGroup?->code }}</td>
                            <td class="px-4 py-2 font-mono font-semibold">{{ $s->vatProdPostingGroup?->code }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ number_format((float)$s->vat_percent, 2) }}%</td>
                            <td class="px-4 py-2">{{ $s->salesVatAccount?->no }} {{ $s->salesVatAccount?->name }}</td>
                            <td class="px-4 py-2">{{ $s->purchaseVatAccount?->no }} {{ $s->purchaseVatAccount?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
