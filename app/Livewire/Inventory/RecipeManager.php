<?php

declare(strict_types=1);

namespace App\Livewire\Inventory;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemRecipe;
use App\Modules\Inventory\Models\ItemRecipeLine;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Spirit Tots & Cocktail Recipes')]
class RecipeManager extends Component
{
    public ?int $recipeItemId = null;

    public string $recipeName = '';

    public ?int $ingredientItemId = null;

    public string $ingredientQty = '0.04';

    public string $ingredientUnit = '30ml (0.04 BTL)';

    public ?int $selectedRecipeId = null;

    public ?string $feedback = null;

    public function createRecipe(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('inventory.recipes.manage'), 403);
        $company = $companyContext->current();
        $this->validate([
            'recipeItemId' => ['required', 'integer'],
            'recipeName' => ['required', 'string', 'max:150'],
        ]);

        $recipe = ItemRecipe::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id, 'item_id' => $this->recipeItemId],
            ['name' => $this->recipeName, 'yield_quantity' => 1, 'is_active' => true]
        );

        $this->selectedRecipeId = $recipe->id;
        $this->reset(['recipeName']);
        $this->feedback = "Recipe [{$recipe->name}] saved.";
    }

    public function addIngredient(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('inventory.recipes.manage'), 403);
        $company = $companyContext->current();
        $this->validate([
            'selectedRecipeId' => ['required', 'integer'],
            'ingredientItemId' => ['required', 'integer'],
            'ingredientQty' => ['required', 'numeric', 'gt:0'],
        ]);

        ItemRecipeLine::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'item_recipe_id' => $this->selectedRecipeId,
            'ingredient_item_id' => $this->ingredientItemId,
            'quantity' => $this->ingredientQty,
            'unit_label' => $this->ingredientUnit ?: 'BTL',
        ]);

        $this->feedback = 'Ingredient added to recipe.';
    }

    public function removeIngredient(int $lineId, CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('inventory.recipes.manage'), 403);
        ItemRecipeLine::withoutGlobalScopes()
            ->where('company_id', $companyContext->id())
            ->where('id', $lineId)
            ->delete();
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();

        return view('livewire.inventory.recipe-manager', [
            'company' => $company,
            'recipes' => ItemRecipe::withoutGlobalScopes()
                ->with(['item', 'lines.ingredient'])
                ->where('company_id', $company->id)
                ->get(),
            'allItems' => Item::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('no')->get(),
            'inventoryItems' => Item::withoutGlobalScopes()->where('company_id', $company->id)->where('item_type', 'inventory')->orderBy('no')->get(),
        ]);
    }
}
