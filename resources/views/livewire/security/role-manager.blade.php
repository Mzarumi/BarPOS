<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Roles &amp; Pyramid Permissions</h1>
            <p class="text-sm text-slate-500">
                Allow whole modules at the top and override down to the tiniest action (with explicit <strong>Deny</strong> &amp; numeric limits).
            </p>
        </div>
        @perm('security.roles.create')
        <button wire:click="openCreateModal" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-xs">
            + New Custom Role
        </button>
        @endperm
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ $feedback }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Roles List -->
        <div class="lg:col-span-4 bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden self-start">
            <div class="px-4 py-3 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-500">
                Company Roles ({{ $company->code }})
            </div>
            <div class="divide-y divide-slate-100">
                @foreach($roles as $role)
                    <div wire:click="selectRole({{ $role->id }})"
                         class="px-4 py-3 cursor-pointer hover:bg-slate-50 flex items-start justify-between gap-2 {{ $selectedRole?->id === $role->id ? 'bg-emerald-50 border-l-4 border-emerald-600' : '' }}">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-bold text-slate-800">{{ $role->code }}</span>
                                @if($role->is_super)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">SUPER</span>
                                @elseif($role->is_system)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-semibold">SYSTEM</span>
                                @endif
                            </div>
                            <div class="text-sm font-medium text-slate-900 truncate">{{ $role->name }}</div>
                            @if($role->description)
                                <div class="text-xs text-slate-500 line-clamp-1">{{ $role->description }}</div>
                            @endif
                        </div>

                        <div class="flex items-center gap-1 shrink-0" @click.stop>
                            @perm('security.roles.clone')
                            <button wire:click="openCreateModal({{ $role->id }})" title="Clone Role"
                                    class="px-2 py-1 text-[10px] font-semibold rounded border border-slate-200 text-slate-600 hover:bg-white">
                                Clone
                            </button>
                            @endperm
                            @if(!$role->is_system && !$role->is_super)
                                @perm('security.roles.delete')
                                <button wire:click="deleteRole({{ $role->id }})"
                                        class="px-2 py-1 text-[10px] font-semibold rounded border border-rose-200 text-rose-600 hover:bg-rose-50">
                                    Del
                                </button>
                                @endperm
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Pyramid Permission Tree -->
        <div class="lg:col-span-8 bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
            @if($selectedRole)
                <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">{{ $selectedRole->name }} <span class="font-mono text-xs text-slate-400">({{ $selectedRole->code }})</span></h2>
                        <p class="text-xs text-slate-500">
                            @if($selectedRole->is_super)
                                Super Administrator bypasses all permission checks automatically.
                            @else
                                Most specific rule wins: leaf <strong>Deny</strong> overrides parent module <strong>Allow</strong>.
                            @endif
                        </p>
                    </div>
                </div>
                <div class="max-h-[680px] overflow-y-auto">
                    <x-pyramid-node :nodes="$tree" :selectedRole="$selectedRole" />
                </div>
            @endif
        </div>
    </div>

    <!-- Create / Clone Role Modal -->
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">{{ $cloneFromRoleId ? 'Clone Role' : 'Create Custom Role' }}</h3>
                    <button wire:click="$set('showCreateModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="createRole" class="p-6 space-y-4 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Role Code</label>
                        <input wire:model="newRoleCode" type="text" placeholder="e.g. NIGHT_SUP" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono uppercase">
                        @error('newRoleCode') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Role Name</label>
                        <input wire:model="newRoleName" type="text" placeholder="Night Shift Supervisor" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('newRoleName') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Description</label>
                        <textarea wire:model="newRoleDescription" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Save Role</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
