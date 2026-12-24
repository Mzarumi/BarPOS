<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Users &amp; Company Role Access</h1>
            <p class="text-sm text-slate-500">Assign one or more custom roles to each user inside <span class="font-semibold">{{ $company->name }}</span>.</p>
        </div>
        @perm('security.users.create')
        <button wire:click="openCreateModal" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-xs">
            + Add / Attach User
        </button>
        @endperm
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

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left">User</th>
                        <th class="px-4 py-3 text-left">Assigned Roles (click to toggle)</th>
                        @perm('security.users.edit')
                        <th class="px-4 py-3 text-right">Security Actions</th>
                        @endperm
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($users as $u)
                        @php
                            $uRoleIds = $assignments[$u->id] ?? [];
                            $isActive = (bool) ($u->pivot->is_active ?? true);
                        @endphp
                        <tr class="{{ $isActive ? '' : 'bg-rose-50/40' }}">
                            <td class="px-4 py-3 align-top">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900">{{ $u->name }}</span>
                                    @if(! $isActive)
                                        <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold uppercase">Suspended</span>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 font-mono">{{ $u->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($roles as $r)
                                        @php $active = in_array($r->id, $uRoleIds, true); @endphp
                                        <button wire:click="toggleRole({{ $u->id }}, {{ $r->id }})"
                                                class="px-2.5 py-1 rounded-full text-xs font-semibold border transition {{ $active ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                                            {{ $r->code }}
                                        </button>
                                    @endforeach
                                </div>
                            </td>
                            @perm('security.users.edit')
                            <td class="px-4 py-3 align-top text-right whitespace-nowrap space-x-1.5">
                                <button type="button" wire:click="openPasswordModal({{ $u->id }})"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700">
                                    Reset Password
                                </button>
                                @if($u->id !== auth()->id())
                                    <button type="button" wire:click="toggleUserActive({{ $u->id }})"
                                            class="px-2.5 py-1 rounded-lg border text-xs font-semibold {{ $isActive ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                                        {{ $isActive ? 'Suspend' : 'Activate' }}
                                    </button>
                                @endif
                            </td>
                            @endperm
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($showPasswordModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Reset User Password</h3>
                    <button wire:click="$set('showPasswordModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="saveResetPassword" class="p-6 space-y-4 text-sm">
                    <div class="text-xs text-slate-500">Setting a new password for <span class="font-mono font-semibold text-slate-800">{{ $passwordUserEmail }}</span>.</div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">New Password (min 8 characters)</label>
                        <input wire:model="resetPasswordValue" type="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('resetPasswordValue') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showPasswordModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-700">Save Password</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
                    <h3 class="font-bold text-sm">Add or Attach User</h3>
                    <button wire:click="$set('showCreateModal', false)" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <form wire:submit="createUser" class="p-6 space-y-4 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
                        <input wire:model="name" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('name') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                        <input wire:model="email" type="email" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @error('email') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Password (new user only)</label>
                        <input wire:model="password" type="password" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Initial Role</label>
                        <select wire:model="initialRoleId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            <option value="">-- Select Role --</option>
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}">{{ $r->code }} — {{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Save User</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
