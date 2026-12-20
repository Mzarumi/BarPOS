<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->foreignId('parent_id')->nullable()->constrained('item_categories')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'icat_comp_code_uq');
        });

        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('no', 32);
            $table->string('barcode', 64)->nullable();
            $table->string('name', 150);
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->nullOnDelete();
            $table->string('item_type', 24)->default('inventory'); // inventory|service|non_inventory
            $table->string('base_unit_of_measure', 24)->default('BTL');
            $table->string('costing_method', 24)->default('fifo'); // fifo|average|standard
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->foreignId('inventory_posting_group_id')->nullable()->constrained('inventory_posting_groups')->nullOnDelete();
            $table->foreignId('gen_prod_posting_group_id')->nullable()->constrained('gen_prod_posting_groups')->nullOnDelete();
            $table->foreignId('vat_prod_posting_group_id')->nullable()->constrained('vat_prod_posting_groups')->nullOnDelete();
            $table->decimal('reorder_point', 18, 4)->default(0);
            $table->boolean('is_pos_visible')->default(true);
            $table->boolean('blocked')->default(false);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'no'], 'items_comp_no_uq');
            $table->index(['company_id', 'barcode'], 'items_comp_bar_idx');
        });

        Schema::create('item_units_of_measure', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('code', 24);
            $table->decimal('qty_per_unit_of_measure', 18, 4)->default(1);
            $table->decimal('selling_price', 18, 4)->nullable();
            $table->string('barcode', 64)->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'code'], 'iuom_item_code_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_units_of_measure');
        Schema::dropIfExists('items');
        Schema::dropIfExists('item_categories');
    }
};
