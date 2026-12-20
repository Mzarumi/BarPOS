<div class="space-y-4">
    <!-- Header bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div class="flex items-center gap-3 flex-wrap">
            <h1 class="text-xl font-bold text-slate-900">POS Terminal</h1>
            @if($activeShift)
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                    Shift {{ $activeShift->shift_no }} Open · {{ $activeShift->location?->code }}
                </span>
            @else
                <button wire:click="$set('showOpenShiftModal', true)" class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 hover:bg-amber-200">
                    No Open Shift — Click to Open
                </button>
            @endif
        </div>
        <div class="flex items-center gap-2 text-xs">
            @if($lastCompletedSale)
                <a href="{{ route('pos.receipt', $lastCompletedSale) }}" target="_blank"
                   class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-700">
                    Print Last Receipt ({{ $lastCompletedSale->receipt_no }})
                </a>
            @endif
            <a href="{{ route('pos.shifts') }}" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 font-semibold hover:bg-slate-50">Shifts</a>
            <a href="{{ route('pos.sales') }}" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 font-semibold hover:bg-slate-50">Sales History</a>
        </div>
    </div>

    @if($feedback)
        <div class="px-4 py-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center justify-between gap-2">
            <span>{{ $feedback }}</span>
            @if($lastCompletedSale)
                <a href="{{ route('pos.receipt', $lastCompletedSale) }}" target="_blank" class="text-xs font-bold underline shrink-0">80mm Receipt →</a>
            @endif
        </div>
    @endif
    @if($errorMessage && !$showCheckoutModal && !$showOpenShiftModal)
        <div class="px-4 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <!-- Product Grid -->
        <div class="lg:col-span-7 xl:col-span-8 space-y-3">
            <div class="flex flex-col sm:flex-row gap-2">
                <input wire:model.live.debounce.200ms="search" type="text" placeholder="Search drink, code, or scan barcode..."
                       class="flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm">
                <button wire:click="$set('categoryId', null)"
                        class="px-3 py-2 rounded-lg text-xs font-semibold {{ $categoryId === null ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">
                    All
                </button>
            </div>

            <div class="flex flex-wrap gap-1.5">
                @foreach($categories as $cat)
                    <button wire:click="$set('categoryId', {{ $cat->id }})"
                            class="px-3 py-1.5 rounded-full text-xs font-semibold transition {{ $categoryId === $cat->id ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                        {{ $cat->name }}
                    </button>
                @endforeach
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
                @foreach($items as $item)
                    <div class="bg-white rounded-xl border border-slate-200 hover:border-emerald-400 p-3 flex flex-col justify-between gap-2 shadow-xs transition">
                        <button wire:click="addToCart({{ $item->id }})" class="text-left w-full">
                            <div class="flex items-start justify-between gap-1">
                                <span class="text-[10px] font-mono text-slate-400">{{ $item->no }}</span>
                                @if($item->recipe)
                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-violet-100 text-violet-700 font-bold">RECIPE</span>
                                @endif
                            </div>
                            <div class="mt-1 text-sm font-bold text-slate-900 leading-snug line-clamp-2">{{ $item->name }}</div>
                            <div class="mt-1.5 text-sm font-mono font-bold text-emerald-700">
                                {{ $company->currency_code }} {{ number_format((float)$item->unit_price, 0) }}
                            </div>
                        </button>

                        @if($packUomEnabled && $item->unitsOfMeasure->count() > 1)
                            <div class="flex flex-wrap gap-1 pt-1.5 border-t border-slate-100">
                                @foreach($item->unitsOfMeasure->where('code', '!=', $item->base_unit_of_measure) as $uom)
                                    <button wire:click="addToCart({{ $item->id }}, '{{ $uom->code }}')"
                                            class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 hover:bg-emerald-100 text-slate-700">
                                        +{{ $uom->code }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Cart Panel -->
        <div class="lg:col-span-5 xl:col-span-4 bg-white rounded-xl border border-slate-200 shadow-xs flex flex-col self-start lg:sticky lg:top-20 overflow-hidden">
            <div class="px-4 py-3 bg-slate-900 text-white flex items-center justify-between">
                <span class="font-bold text-sm">Current Bill ({{ count($cart) }})</span>
                <button wire:click="clearCart" class="text-xs text-slate-300 hover:text-white">Clear</button>
            </div>

            @if($tablesEnabled)
                <div class="px-4 py-2 bg-slate-50 border-b border-slate-200 flex items-center gap-2 text-xs">
                    <span class="font-semibold text-slate-500">Table:</span>
                    <select wire:model="tableId" class="flex-1 rounded border border-slate-300 bg-white px-2 py-1 text-xs">
                        <option value="">Walk-in Counter</option>
                        @foreach($tables as $t)
                            <option value="{{ $t->id }}">{{ $t->code }} — {{ $t->name }} ({{ $t->status }})</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="divide-y divide-slate-100 max-h-[340px] overflow-y-auto">
                @forelse($cart as $idx => $line)
                    <div class="px-4 py-2.5 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-900 truncate">{{ $line['name'] }}</div>
                            <div class="text-[10px] text-slate-400 font-mono">{{ $line['uom_code'] }} · {{ number_format($line['unit_price'], 2) }}</div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button wire:click="updateQty({{ $idx }}, -1)" class="w-6 h-6 rounded bg-slate-100 hover:bg-slate-200 font-bold">−</button>
                            <span class="w-7 text-center font-mono font-bold">{{ $line['quantity'] }}</span>
                            <button wire:click="updateQty({{ $idx }}, 1)" class="w-6 h-6 rounded bg-slate-100 hover:bg-slate-200 font-bold">+</button>
                            <span class="w-16 text-right font-mono font-semibold">{{ number_format($line['quantity'] * $line['unit_price'], 0) }}</span>
                            <button wire:click="removeLine({{ $idx }})" class="text-rose-500 hover:text-rose-700 ml-1">✕</button>
                        </div>
                    </div>
                @empty
                    <div class="px-4 py-12 text-center text-xs text-slate-400">Tap any drink to start an order.</div>
                @endforelse
            </div>

            <div class="p-4 border-t border-slate-200 bg-slate-50 space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Discount % (Max {{ $maxDiscountPct }}%)</span>
                    <input wire:model.live="discountPercent" type="number" min="0" max="{{ $maxDiscountPct }}" step="1"
                           class="w-20 rounded border border-slate-300 bg-white px-2 py-1 text-right font-mono">
                </div>
                <div class="flex justify-between text-slate-600"><span>Subtotal</span><span class="font-mono">{{ number_format((float)$cartTotals['subtotal'], 2) }}</span></div>
                @if((float)$cartTotals['discount_total'] > 0)
                    <div class="flex justify-between text-rose-600"><span>Discount</span><span class="font-mono">-{{ number_format((float)$cartTotals['discount_total'], 2) }}</span></div>
                @endif
                <div class="flex justify-between text-slate-500"><span>VAT Included (16%)</span><span class="font-mono">{{ number_format((float)$cartTotals['vat_total'], 2) }}</span></div>
                <div class="flex justify-between text-base font-bold text-slate-900 pt-2 border-t border-slate-200">
                    <span>TOTAL</span>
                    <span class="font-mono text-emerald-700">{{ $company->currency_code }} {{ number_format((float)$cartTotals['total'], 2) }}</span>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-2">
                    @if($tablesEnabled)
                        <button wire:click="holdOnTable" wire:loading.attr="disabled" wire:target="holdOnTable"
                                class="py-2.5 rounded-lg border border-slate-300 bg-white text-slate-800 font-semibold text-xs hover:bg-slate-100 disabled:opacity-70">
                            <span wire:loading.remove wire:target="holdOnTable">Hold on Table</span>
                            <span wire:loading wire:target="holdOnTable">Holding...</span>
                        </button>
                    @endif
                    <button wire:click="openCheckoutModal"
                            class="{{ $tablesEnabled ? '' : 'col-span-2' }} py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-xs">
                        Charge &amp; Pay
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Split Payment Checkout Modal -->
    @if($showCheckoutModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <div>
                        <h3 class="font-bold text-sm">Checkout &amp; Split Payment</h3>
                        <p class="text-xs text-emerald-400 font-mono">Amount Due: {{ $company->currency_code }} {{ number_format((float)$cartTotals['total'], 2) }}</p>
                    </div>
                    <button wire:click="$set('showCheckoutModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="completeCheckout" class="p-6 space-y-4 text-xs">
                    @if($errorMessage)
                        <div class="p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-700">{{ $errorMessage }}</div>
                    @endif

                    <div class="space-y-3 max-h-[300px] overflow-y-auto">
                        @foreach($tenders as $idx => $t)
                            <div class="p-3 rounded-lg border border-slate-200 bg-slate-50 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <select wire:model.live="tenders.{{ $idx }}.method" class="flex-1 rounded border border-slate-300 bg-white px-2.5 py-1.5 font-semibold">
                                        <option value="cash">Cash</option>
                                        <option value="mpesa_manual">M-Pesa (Manual Ref)</option>
                                        @if($darajaEnabled)
                                            <option value="mpesa_daraja">M-Pesa STK Push (Daraja)</option>
                                        @endif
                                        <option value="card">Card / PDQ</option>
                                        @if($creditTabsEnabled)
                                            <option value="credit_tab">Customer Credit Tab (A/R)</option>
                                        @endif
                                    </select>
                                    @if(count($tenders) > 1)
                                        <button type="button" wire:click="removeSplitTender({{ $idx }})" class="text-rose-600 font-bold">✕</button>
                                    @endif
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Applied Amount</label>
                                        <input wire:model.live="tenders.{{ $idx }}.amount" type="number" step="0.01" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono">
                                    </div>
                                    @if($t['method'] === 'cash')
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Cash Tendered</label>
                                            <input wire:model.live="tenders.{{ $idx }}.tendered" type="number" step="0.01" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono">
                                        </div>
                                    @elseif(in_array($t['method'], ['mpesa_manual', 'mpesa_daraja', 'card'], true))
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Ref / M-Pesa Code</label>
                                            <input wire:model="tenders.{{ $idx }}.reference_no" type="text" placeholder="e.g. SLK84GH92P" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono uppercase">
                                        </div>
                                    @elseif($t['method'] === 'credit_tab')
                                        <div>
                                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Customer Account</label>
                                            <select wire:model="tenders.{{ $idx }}.customer_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                                                <option value="">Select Customer...</option>
                                                @foreach($creditCustomers as $c)
                                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex items-center justify-between">
                        @perm('payments.split')
                        <button type="button" wire:click="addSplitTender" class="text-emerald-700 font-bold hover:underline">+ Add Split Payment</button>
                        @endperm
                        <div class="font-mono font-bold {{ \App\Modules\Core\Support\Money::eq(\App\Modules\Core\Support\Money::round2($tenderSum), $cartTotals['total'], 2) ? 'text-emerald-700' : 'text-rose-600' }}">
                            Total Applied: {{ number_format((float)$tenderSum, 2) }} / {{ number_format((float)$cartTotals['total'], 2) }}
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t">
                        <button type="button" wire:click="$set('showCheckoutModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="completeCheckout"
                                class="px-5 py-2 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-700 disabled:opacity-70">
                            <span wire:loading.remove wire:target="completeCheckout">Complete &amp; Post Sale</span>
                            <span wire:loading wire:target="completeCheckout">Posting...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Open Shift Modal -->
    @if($showOpenShiftModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Open Cashier Shift</h3>
                    <button wire:click="$set('showOpenShiftModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="openShift" class="p-6 space-y-4 text-sm">
                    @if($errorMessage)
                        <div class="p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-700 text-xs">{{ $errorMessage }}</div>
                    @endif
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Bar Location</label>
                        <select wire:model="shiftLocationId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->code }} — {{ $l->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cash Till Account</label>
                        <select wire:model="shiftBankAccountId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            @foreach($cashTills as $b)<option value="{{ $b->id }}">{{ $b->no }} — {{ $b->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Opening Cash Float ({{ $company->currency_code }})</label>
                        <input wire:model="shiftOpeningFloat" type="number" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('showOpenShiftModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="openShift"
                                class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 disabled:opacity-70">
                            <span wire:loading.remove wire:target="openShift">Open Shift</span>
                            <span wire:loading wire:target="openShift">Opening...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
