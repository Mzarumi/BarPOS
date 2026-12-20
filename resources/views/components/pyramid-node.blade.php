@props(['nodes', 'selectedRole'])

@foreach($nodes as $node)
    @php
        $depth = $node['depth'] ?? 0;
        $hasChildren = ! empty($node['children']);
        $explicit = $node['explicit_effect'];
        $effective = $node['effective_effect'];
        $badgeClass = match($effective) {
            'allow' => 'bg-emerald-100 text-emerald-800',
            'deny' => 'bg-rose-100 text-rose-800',
            default => 'bg-slate-100 text-slate-500',
        };
    @endphp

    <div class="border-b border-slate-100 last:border-b-0" x-data="{ expanded: {{ $depth <= 1 ? 'true' : 'false' }} }">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-2.5 hover:bg-slate-50"
             style="padding-left: {{ 16 + ($depth * 22) }}px">
            <div class="flex items-center gap-2 min-w-0">
                @if($hasChildren)
                    <button type="button" @click="expanded = !expanded" class="w-5 h-5 flex items-center justify-center rounded text-slate-400 hover:bg-slate-200 hover:text-slate-700 shrink-0">
                        <span x-text="expanded ? '▾' : '▸'"></span>
                    </button>
                @else
                    <span class="w-5 h-5 flex items-center justify-center text-slate-300 shrink-0">•</span>
                @endif

                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-sm {{ $depth === 0 ? 'font-bold text-slate-900' : ($depth === 1 ? 'font-semibold text-slate-800' : 'text-slate-700') }}">
                            {{ $node['name'] }}
                        </span>
                        <span class="text-[10px] font-mono text-slate-400">{{ $node['code'] }}</span>
                        <span class="text-[10px] uppercase px-1.5 py-0.5 rounded font-semibold {{ $badgeClass }}">
                            {{ $explicit ? strtoupper($explicit) : ($effective === 'none' ? 'NONE' : 'INHERITED '.strtoupper($effective)) }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @if(!empty($node['constraint_schema']) && ! $selectedRole->is_super)
                    @php
                        $cKey = array_key_first($node['constraint_schema']);
                        $cDef = $node['constraint_schema'][$cKey];
                    @endphp
                    <div class="flex items-center gap-1">
                        <span class="text-[10px] text-slate-500">{{ $cDef['label'] ?? $cKey }}:</span>
                        <input type="number" min="0" max="100" step="1"
                               wire:model="constraints.{{ $node['id'] }}"
                               placeholder="%"
                               class="w-16 rounded border border-slate-300 px-1.5 py-0.5 text-xs font-mono">
                        <button type="button" wire:click="saveConstraint({{ $node['id'] }})"
                                class="px-1.5 py-0.5 rounded bg-slate-800 text-white text-[10px] font-semibold hover:bg-slate-700">
                            Save
                        </button>
                    </div>
                @endif

                @if(! $selectedRole->is_super && auth()->user()->hasPermission('security.permissions.configure'))
                    <div class="inline-flex rounded-md border border-slate-200 overflow-hidden text-[11px] font-semibold">
                        <button type="button" wire:click="setPermissionEffect({{ $node['id'] }}, 'allow')"
                                class="px-2 py-1 {{ $explicit === 'allow' ? 'bg-emerald-600 text-white' : 'bg-white text-slate-600 hover:bg-emerald-50' }}">
                            Allow
                        </button>
                        <button type="button" wire:click="setPermissionEffect({{ $node['id'] }}, 'inherit')"
                                class="px-2 py-1 border-x border-slate-200 {{ $explicit === null ? 'bg-slate-200 text-slate-800' : 'bg-white text-slate-500 hover:bg-slate-50' }}">
                            Inherit
                        </button>
                        <button type="button" wire:click="setPermissionEffect({{ $node['id'] }}, 'deny')"
                                class="px-2 py-1 {{ $explicit === 'deny' ? 'bg-rose-600 text-white' : 'bg-white text-slate-600 hover:bg-rose-50' }}">
                            Deny
                        </button>
                    </div>
                @endif
            </div>
        </div>

        @if($hasChildren)
            <div x-show="expanded">
                <x-pyramid-node :nodes="$node['children']" :selectedRole="$selectedRole" />
            </div>
        @endif
    </div>
@endforeach
