<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Companies &amp; Copy Engine</h1>
            <p class="text-sm text-slate-500">
                Enterprise multi-company workspace. Copy <strong>CRONUS</strong> or <strong>any company</strong> blank, setup-only, or with full ledger history.
            </p>
        </div>
        <div class="flex items-center gap-2">
            @perm('company.create')
            <button wire:click="openCreateModal" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-xs">
                + New Blank Company
            </button>
            @endperm
        </div>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ $feedback }}
        </div>
    @endif
    @if($errorMessage)
        <div class="px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            {{ $errorMessage }}
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($companies as $comp)
            <div class="bg-white rounded-xl border {{ $comp->id === $activeCompany?->id ? 'border-emerald-500 ring-1 ring-emerald-200' : (! $comp->is_active ? 'border-rose-200 bg-rose-50/20' : 'border-slate-200') }} p-5 shadow-xs flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ $comp->code }}</span>
                                @if($comp->is_demo)
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-amber-100 text-amber-800">CRONUS Demo</span>
                                @endif
                                @if($comp->id === $activeCompany?->id)
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">Active</span>
                                @elseif(! $comp->is_active)
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-rose-100 text-rose-800">Frozen</span>
                                @endif
                            </div>
                            <h3 class="mt-2 text-base font-bold text-slate-900">{{ $comp->name }}</h3>
                        </div>
                        <span class="text-xs font-mono text-slate-500">{{ $comp->currency_code }}</span>
                    </div>

                    <div class="mt-3 text-xs text-slate-500 space-y-1">
                        <div>Experience Tier: <span class="font-semibold text-slate-700">{{ $comp->experience_tier === 'simple_pos' ? 'Simple Bar POS' : 'Full ERP' }}</span></div>
                        @if($comp->copiedFrom)
                            <div>Copied from: <span class="font-mono text-slate-700">{{ $comp->copiedFrom->code }}</span></div>
                        @endif
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                    @if($comp->id === $activeCompany?->id)
                        <span class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-500">Current</span>
                    @elseif(! $comp->is_active)
                        <span class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-100 text-rose-700">Frozen</span>
                    @elseif(auth()->user()->hasPermission('company.switch'))
                        <form method="POST" action="{{ route('company.switch', $comp) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white hover:bg-slate-700">
                                Switch To
                            </button>
                        </form>
                    @else
                        <span class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-400">Locked</span>
                    @endif

                    <div class="flex items-center gap-1.5">
                        @if(! $comp->is_demo && $comp->id !== $activeCompany?->id)
                            @perm('company.deactivate')
                            <button type="button" wire:click="toggleCompanyActive({{ $comp->id }})"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border {{ $comp->is_active ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                                {{ $comp->is_active ? 'Freeze' : 'Reactivate' }}
                            </button>
                            @endperm

                            @perm('company.delete')
                            <button type="button" wire:click="openDeleteModal({{ $comp->id }})"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-rose-300 bg-rose-50/60 text-rose-700 hover:bg-rose-600 hover:text-white transition">
                                Delete
                            </button>
                            @endperm
                        @endif

                        @perm('company.copy')
                        <button wire:click="openCopyModal({{ $comp->id }})"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-emerald-600 text-emerald-700 hover:bg-emerald-50">
                            Copy Company
                        </button>
                        @endperm
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Create Blank Modal -->
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Create Blank Company</h3>
                    <button wire:click="$set('showCreateModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="createBlank" class="p-6 space-y-4 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Company Code</label>
                        <input wire:model="newCode" type="text" placeholder="e.g. KILIMANI" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                        @error('newCode') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Company Name</label>
                        <input wire:model="newName" type="text" placeholder="Kilimani Sunset Bar" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('newName') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Currency</label>
                            <input wire:model="newCurrency" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Experience Tier</label>
                            <select wire:model="newTier" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="simple_pos">Simple Bar POS</option>
                                <option value="full_erp">Full ERP</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Create Company</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Copy Company Modal -->
    @if($showCopyModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Copy Company Engine</h3>
                    <button wire:click="$set('showCopyModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="executeCopy" class="p-6 space-y-4 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">New Company Code</label>
                            <input wire:model="copyCode" type="text" placeholder="e.g. WESTY" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                            @error('copyCode') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Currency</label>
                            <input wire:model="copyCurrency" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">New Company Name</label>
                        <input wire:model="copyName" type="text" placeholder="Westlands Live Bar" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('copyName') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-2">Copy Mode</label>
                        <div class="space-y-2">
                            <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer {{ $copyMode === 'blank' ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="copyMode" value="blank" class="mt-0.5 text-emerald-600">
                                <div>
                                    <div class="font-semibold text-slate-900">Blank Shell</div>
                                    <div class="text-xs text-slate-500">Empty company with default SUPER role only.</div>
                                </div>
                            </label>
                            <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer {{ $copyMode === 'setup_only' ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="copyMode" value="setup_only" class="mt-0.5 text-emerald-600">
                                <div>
                                    <div class="font-semibold text-slate-900">Setup &amp; Master Data Only (Recommended for Go-Live)</div>
                                    <div class="text-xs text-slate-500">Clones COA, Posting Groups, Roles, Locations, Units &amp; optional Items with zero transactions.</div>
                                </div>
                            </label>
                            <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer {{ $copyMode === 'full_data' ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200' }}">
                                <input type="radio" wire:model.live="copyMode" value="full_data" class="mt-0.5 text-emerald-600">
                                <div>
                                    <div class="font-semibold text-slate-900">Full Copy (With All Data &amp; Ledgers)</div>
                                    <div class="text-xs text-slate-500">Deep-clones everything including G/L, Item Ledger, Value Entries &amp; audit links with remapped IDs.</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    @if($copyMode === 'setup_only')
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="includeMasterItems" class="rounded border-slate-300 text-emerald-600">
                            Also copy Items, Customers &amp; Vendors master cards
                        </label>
                    @endif

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCopyModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">
                            <span wire:loading.remove wire:target="executeCopy">Run Copy Engine</span>
                            <span wire:loading wire:target="executeCopy">Copying...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Delete Company Confirmation Modal -->
    @if($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-rose-700 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Delete Company Permanently</h3>
                    <button wire:click="$set('showDeleteModal', false)" class="text-rose-200 hover:text-white">✕</button>
                </div>
                <form wire:submit="confirmDeleteCompany" class="p-6 space-y-4 text-sm">
                    <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs leading-relaxed">
                        This permanently deletes <strong>{{ $deleteTargetCode }} — {{ $deleteTargetName }}</strong> along with all its sales, inventory ledgers, expenses, G/L entries, and company roles. User logins remain intact but will be detached from this company.
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Type <span class="font-mono font-bold text-rose-700">{{ $deleteTargetCode }}</span> to confirm *</label>
                        <input wire:model="deleteConfirmCode" type="text" placeholder="{{ $deleteTargetCode }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                        @error('deleteConfirmCode') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showDeleteModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-rose-600 text-white font-semibold hover:bg-rose-700">
                            <span wire:loading.remove wire:target="confirmDeleteCompany">Delete Permanently</span>
                            <span wire:loading wire:target="confirmDeleteCompany">Deleting...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
