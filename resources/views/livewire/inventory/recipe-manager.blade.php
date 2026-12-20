<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Spirit Tots &amp; Cocktail Recipes</h1>
        <p class="text-sm text-slate-500">Every POS sale of a recipe item automatically deducts exact bottle fractions (e.g., 30ml = 0.04 of a 750ml bottle) and mixers from FIFO stock.</p>
    </div>

    @if($feedback)
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ $feedback }}</div>
    @endif

    @perm('inventory.recipes.manage')
    <form wire:submit="createRecipe" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-3 gap-3 items-end text-xs">
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Sellable Menu Item</label>
            <select wire:model="recipeItemId" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                <option value="">Select Item...</option>
                @foreach($allItems as $i)<option value="{{ $i->id }}">{{ $i->no }} — {{ $i->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block font-semibold text-slate-600 mb-1">Recipe Name</label>
            <input wire:model="recipeName" type="text" placeholder="e.g. Dawa Cocktail Pour" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
        </div>
        <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">+ Create / Open Recipe</button>
    </form>
    @endperm

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach($recipes as $recipe)
            @php
                $cost = 0;
                foreach ($recipe->lines as $l) {
                    $cost += (float)$l->quantity * (float)($l->ingredient?->unit_cost ?? 0);
                }
                $price = (float)($recipe->item?->unit_price ?? 0);
                $marginPct = $price > 0 ? (($price - $cost) / $price) * 100 : 0;
            @endphp
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-3">
                <div class="flex items-start justify-between">
                    <div>
                        <span class="font-mono text-[10px] font-bold px-2 py-0.5 rounded bg-violet-100 text-violet-700">{{ $recipe->item?->no }}</span>
                        <h3 class="mt-1 text-base font-bold text-slate-900">{{ $recipe->name }}</h3>
                        <p class="text-xs text-slate-500">{{ $recipe->notes }}</p>
                    </div>
                    <div class="text-right text-xs font-mono">
                        <div class="font-bold text-slate-900">Sell: {{ number_format($price, 2) }}</div>
                        <div class="text-slate-500">Est Cost: {{ number_format($cost, 2) }}</div>
                        <div class="font-bold text-emerald-700">Margin: {{ number_format($marginPct, 1) }}%</div>
                    </div>
                </div>

                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    @foreach($recipe->lines as $rl)
                        <tr>
                            <td class="py-1.5">{{ $rl->ingredient?->name }}</td>
                            <td class="py-1.5 font-mono text-slate-500">{{ number_format((float)$rl->quantity, 4) }} ({{ $rl->unit_label }})</td>
                            <td class="py-1.5 text-right font-mono">{{ number_format((float)$rl->quantity * (float)($rl->ingredient?->unit_cost ?? 0), 2) }}</td>
                            <td class="py-1.5 text-right">
                                @perm('inventory.recipes.manage')
                                <button wire:click="removeIngredient({{ $rl->id }})" class="text-rose-500 hover:underline">✕</button>
                                @endperm
                            </td>
                        </tr>
                    @endforeach
                </table>

                @perm('inventory.recipes.manage')
                <div class="pt-2 border-t flex gap-2 text-xs">
                    <select wire:model="ingredientItemId" class="flex-1 rounded border border-slate-300 px-2 py-1">
                        <option value="">Ingredient...</option>
                        @foreach($inventoryItems as $inv)<option value="{{ $inv->id }}">{{ $inv->name }}</option>@endforeach
                    </select>
                    <input wire:model="ingredientQty" type="number" step="0.0001" class="w-20 rounded border border-slate-300 px-2 py-1 font-mono">
                    <button wire:click="$set('selectedRecipeId', {{ $recipe->id }}); addIngredient()" class="px-2.5 py-1 rounded bg-slate-900 text-white font-semibold">+ Add</button>
                </div>
                @endperm
            </div>
        @endforeach
    </div>
</div>
