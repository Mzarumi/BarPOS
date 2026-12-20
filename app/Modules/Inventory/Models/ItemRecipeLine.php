<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Company\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemRecipeLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'item_recipe_id',
        'ingredient_item_id',
        'quantity',
        'unit_label',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
        ];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(ItemRecipe::class, 'item_recipe_id')->withoutGlobalScopes();
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'ingredient_item_id')->withoutGlobalScopes();
    }
}
