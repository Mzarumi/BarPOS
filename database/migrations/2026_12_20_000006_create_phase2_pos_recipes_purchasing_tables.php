<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('shift_no', 40);
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('cash_bank_account_id')->constrained('bank_accounts');
            $table->string('status', 24)->default('open'); // open|closed|approved
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_float', 18, 4)->default(0);
            $table->decimal('expected_cash', 18, 4)->default(0);
            $table->decimal('counted_cash', 18, 4)->nullable();
            $table->decimal('cash_variance', 18, 4)->default(0);
            $table->decimal('expected_mpesa', 18, 4)->default(0);
            $table->decimal('expected_card', 18, 4)->default(0);
            $table->decimal('expected_credit', 18, 4)->default(0);
            $table->foreignId('variance_gl_register_id')->nullable()->constrained('gl_registers')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'shift_no'], 'pshift_comp_no_uq');
            $table->index(['company_id', 'user_id', 'status'], 'pshift_user_st_idx');
        });

        Schema::create('pos_tables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 24);
            $table->string('name', 80);
            $table->string('area', 64)->default('Main Floor');
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->string('status', 24)->default('available'); // available|occupied|reserved
            $table->boolean('is_active')->default(true);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'ptbl_comp_code_uq');
        });

        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('receipt_no', 40);
            $table->foreignId('pos_shift_id')->nullable()->constrained('pos_shifts')->nullOnDelete();
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('pos_table_id')->nullable()->constrained('pos_tables')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('cashier_user_id')->constrained('users');
            $table->foreignId('waiter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('open'); // open|completed|voided|refunded
            $table->decimal('subtotal_amount', 18, 4)->default(0);
            $table->decimal('discount_percent', 8, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->decimal('change_amount', 18, 4)->default(0);
            $table->foreignId('gl_register_id')->nullable()->constrained('gl_registers')->nullOnDelete();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 200)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'receipt_no'], 'psale_comp_rcpt_uq');
            $table->index(['company_id', 'status', 'completed_at'], 'psale_comp_st_dt_idx');
            $table->index(['company_id', 'pos_shift_id'], 'psale_comp_shift_idx');
        });

        Schema::create('pos_sale_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pos_sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('item_id')->constrained('items');
            $table->string('item_name', 150);
            $table->string('unit_of_measure_code', 24)->default('BTL');
            $table->decimal('qty_per_unit_of_measure', 18, 4)->default(1);
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 8, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('vat_percent', 8, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->string('status', 24)->default('active'); // active|voided
            $table->timestamps();

            $table->index(['company_id', 'pos_sale_id', 'line_no'], 'psl_sale_line_idx');
        });

        Schema::create('pos_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pos_sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $table->string('payment_method', 24); // cash|mpesa|card|credit_tab
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->decimal('tendered_amount', 18, 4)->default(0);
            $table->decimal('change_amount', 18, 4)->default(0);
            $table->string('reference_no', 80)->nullable();
            $table->string('driver_code', 32)->default('manual');
            $table->string('status', 24)->default('posted'); // posted|reversed
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'pos_sale_id'], 'ppay_comp_sale_idx');
            $table->index(['company_id', 'payment_method', 'status'], 'ppay_comp_meth_idx');
        });

        Schema::create('item_recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('name', 150);
            $table->decimal('yield_quantity', 18, 4)->default(1);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'item_id'], 'irec_comp_item_uq');
        });

        Schema::create('item_recipe_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('item_recipe_id')->constrained('item_recipes')->cascadeOnDelete();
            $table->foreignId('ingredient_item_id')->constrained('items');
            $table->decimal('quantity', 18, 4);
            $table->string('unit_label', 40)->default('BTL');
            $table->timestamps();

            $table->index(['company_id', 'item_recipe_id'], 'irecl_comp_rec_idx');
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('po_no', 40);
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->foreignId('location_id')->constrained('locations');
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('vendor_invoice_no', 64)->nullable();
            $table->string('status', 24)->default('draft'); // draft|received|invoiced|cancelled
            $table->decimal('subtotal_amount', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->foreignId('gl_register_id')->nullable()->constrained('gl_registers')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'po_no'], 'po_comp_no_uq');
            $table->index(['company_id', 'status'], 'po_comp_st_idx');
        });

        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('item_id')->constrained('items');
            $table->string('unit_of_measure_code', 24)->default('BTL');
            $table->decimal('qty_per_unit_of_measure', 18, 4)->default(1);
            $table->decimal('quantity_ordered', 18, 4);
            $table->decimal('quantity_received', 18, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('vat_percent', 8, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->timestamps();

            $table->index(['company_id', 'purchase_order_id', 'line_no'], 'pol_po_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('item_recipe_lines');
        Schema::dropIfExists('item_recipes');
        Schema::dropIfExists('pos_payments');
        Schema::dropIfExists('pos_sale_lines');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('pos_tables');
        Schema::dropIfExists('pos_shifts');
    }
};
