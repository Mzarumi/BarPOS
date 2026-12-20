<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Features &amp; Experience Tier</h1>
        <p class="text-sm text-slate-500">
            Keep the system simple when optional modules (like M-Pesa Daraja or advanced accounting UI) are not in use.
            Silent auto-accounting always stays active behind the scenes for <span class="font-semibold">{{ $company->name }}</span>.
        </p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ $feedback }}
        </div>
    @endif

    <!-- Experience Tier Selector -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border {{ $company->experience_tier === 'simple_pos' ? 'border-sky-500 ring-1 ring-sky-200' : 'border-slate-200' }} p-5 shadow-xs flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">Simple Bar POS</h2>
                    @if($company->experience_tier === 'simple_pos')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800 uppercase">Current Tier</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">Hides advanced accounting journals, posting setup matrices, recipes, eTIMS, and M-Pesa Daraja until needed.</p>
            </div>
            <button wire:click="applyTier('simple_pos')"
                    class="self-start px-4 py-2 rounded-lg text-xs font-semibold {{ $company->experience_tier === 'simple_pos' ? 'bg-sky-600 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                Apply Simple Bar POS Tier
            </button>
        </div>

        <div class="bg-white rounded-xl border {{ $company->experience_tier === 'full_erp' ? 'border-indigo-500 ring-1 ring-indigo-200' : 'border-slate-200' }} p-5 shadow-xs flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">Full ERP &amp; Accounting</h2>
                    @if($company->experience_tier === 'full_erp')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 uppercase">Current Tier</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">Exposes full double-entry ERP accounting screens, posting matrices, purchasing, recipes, pack conversions, and credit tabs.</p>
            </div>
            <button wire:click="applyTier('full_erp')"
                    class="self-start px-4 py-2 rounded-lg text-xs font-semibold {{ $company->experience_tier === 'full_erp' ? 'bg-indigo-600 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                Apply Full ERP Tier
            </button>
        </div>
    </div>

    <!-- Individual Feature Toggles -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Optional Module Toggles</h2>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach($definitions as $key => $def)
                @php $enabled = $enabledMap[$key] ?? false; @endphp
                <div class="px-5 py-4 flex items-center justify-between gap-4 hover:bg-slate-50">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-sm text-slate-900">{{ $def['name'] }}</span>
                            <span class="text-[10px] uppercase font-mono px-1.5 py-0.5 rounded bg-slate-100 text-slate-500">{{ $def['module'] }}</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $def['description'] }}</p>
                    </div>

                    <button wire:click="toggleFeature('{{ $key }}')"
                            class="shrink-0 relative inline-flex h-6 w-11 items-center rounded-full transition {{ $enabled ? 'bg-emerald-600' : 'bg-slate-300' }}">
                        <span class="inline-block h-4 w-4 transform rounded-full bg-white transition {{ $enabled ? 'translate-x-6' : 'translate-x-1' }}"></span>
                    </button>
                </div>
            @endforeach
        </div>
    </div>
</div>
