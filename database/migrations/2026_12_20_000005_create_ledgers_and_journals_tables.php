<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gl_registers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('no');
            $table->unsignedBigInteger('from_entry_no');
            $table->unsignedBigInteger('to_entry_no');
            $table->string('source_code', 32)->default('GENJNL');
            $table->string('journal_batch_name', 64)->nullable();
            $table->foreignId('posted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('posting_date');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'no'], 'glreg_comp_no_uq');
            $table->index(['company_id', 'posting_date'], 'glreg_comp_date_idx');
        });

        Schema::create('gl_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->foreignId('gl_account_id')->constrained('gl_accounts');
            $table->string('description', 200)->default('');
            $table->decimal('debit_amount', 18, 4)->default(0);
            $table->decimal('credit_amount', 18, 4)->default(0);
            $table->decimal('amount', 18, 4)->default(0); // debit - credit
            $table->string('source_type', 32)->nullable();
            $table->string('source_no', 40)->nullable();
            $table->string('source_code', 32)->default('GENJNL');
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->boolean('reversed')->default(false);
            $table->unsignedBigInteger('reversed_by_entry_no')->nullable();
            $table->unsignedBigInteger('reversed_entry_no')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'gle_comp_entno_uq');
            $table->index(['company_id', 'gl_account_id', 'posting_date'], 'gle_comp_acc_dt_idx');
            $table->index(['company_id', 'document_no'], 'gle_comp_docno_idx');
        });

        Schema::create('item_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->date('posting_date');
            $table->string('entry_type', 32); // purchase|sale|positive_adjmt|negative_adjmt|transfer|consumption|output
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('location_id')->constrained('locations');
            $table->string('description', 200)->default('');
            $table->string('unit_of_measure_code', 24)->default('BTL');
            $table->decimal('qty_per_unit_of_measure', 18, 4)->default(1);
            $table->decimal('quantity', 18, 4);
            $table->decimal('invoiced_quantity', 18, 4);
            $table->decimal('remaining_quantity', 18, 4)->default(0);
            $table->boolean('open')->default(false);
            $table->boolean('positive')->default(true);
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->string('source_type', 32)->nullable();
            $table->string('source_no', 40)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'ile_comp_entno_uq');
            $table->index(['company_id', 'item_id', 'location_id', 'open'], 'ile_fifo_lookup_idx');
            $table->index(['company_id', 'document_no'], 'ile_comp_docno_idx');
        });

        Schema::create('value_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('item_ledger_entry_id')->constrained('item_ledger_entries')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('item_ledger_entry_type', 32);
            $table->string('entry_type', 32)->default('direct_cost'); // direct_cost|revaluation|rounding|indirect_cost|variance
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('location_id')->constrained('locations');
            $table->decimal('valued_quantity', 18, 4);
            $table->decimal('invoiced_quantity', 18, 4);
            $table->decimal('cost_per_unit', 18, 4)->default(0);
            $table->decimal('cost_amount_actual', 18, 4)->default(0);
            $table->decimal('cost_amount_expected', 18, 4)->default(0);
            $table->decimal('sales_amount_actual', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->boolean('cost_posted_to_gl')->default(true);
            $table->foreignId('gen_bus_posting_group_id')->nullable()->constrained('gen_bus_posting_groups')->nullOnDelete();
            $table->foreignId('gen_prod_posting_group_id')->nullable()->constrained('gen_prod_posting_groups')->nullOnDelete();
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 've_comp_entno_uq');
            $table->index(['company_id', 'document_no'], 've_comp_docno_idx');
            $table->index(['company_id', 'item_id', 'posting_date'], 've_comp_item_dt_idx');
        });

        Schema::create('item_application_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('inbound_item_ledger_entry_id')->constrained('item_ledger_entries')->cascadeOnDelete();
            $table->foreignId('outbound_item_ledger_entry_id')->constrained('item_ledger_entries')->cascadeOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->date('posting_date');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'outbound_item_ledger_entry_id'], 'iae_out_idx');
            $table->index(['company_id', 'inbound_item_ledger_entry_id'], 'iae_in_idx');
        });

        Schema::create('gl_item_ledger_relations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('gl_entry_id')->constrained('gl_entries')->cascadeOnDelete();
            $table->foreignId('value_entry_id')->constrained('value_entries')->cascadeOnDelete();
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'gl_entry_id'], 'glile_gle_idx');
            $table->index(['company_id', 'value_entry_id'], 'glile_ve_idx');
        });

        Schema::create('bank_account_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('bank_account_id')->constrained('bank_accounts');
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->string('external_document_no', 64)->nullable();
            $table->string('description', 200)->default('');
            $table->decimal('amount', 18, 4)->default(0);
            $table->decimal('debit_amount', 18, 4)->default(0);
            $table->decimal('credit_amount', 18, 4)->default(0);
            $table->boolean('open')->default(true);
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'bale_comp_entno_uq');
            $table->index(['company_id', 'document_no'], 'bale_comp_docno_idx');
        });

        Schema::create('customer_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->string('description', 200)->default('');
            $table->decimal('amount', 18, 4)->default(0);
            $table->decimal('remaining_amount', 18, 4)->default(0);
            $table->boolean('open')->default(true);
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'cle_comp_entno_uq');
            $table->index(['company_id', 'document_no'], 'cle_comp_docno_idx');
        });

        Schema::create('vendor_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->string('description', 200)->default('');
            $table->decimal('amount', 18, 4)->default(0);
            $table->decimal('remaining_amount', 18, 4)->default(0);
            $table->boolean('open')->default(true);
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'vle_comp_entno_uq');
            $table->index(['company_id', 'document_no'], 'vle_comp_docno_idx');
        });

        Schema::create('vat_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_no');
            $table->foreignId('gl_register_id')->constrained('gl_registers')->cascadeOnDelete();
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40);
            $table->string('type', 24); // sale | purchase
            $table->foreignId('vat_bus_posting_group_id')->nullable()->constrained('vat_bus_posting_groups')->nullOnDelete();
            $table->foreignId('vat_prod_posting_group_id')->nullable()->constrained('vat_prod_posting_groups')->nullOnDelete();
            $table->decimal('base_amount', 18, 4)->default(0);
            $table->decimal('vat_amount', 18, 4)->default(0);
            $table->decimal('vat_percent', 8, 4)->default(0);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'entry_no'], 'vat_comp_entno_uq');
            $table->index(['company_id', 'document_no'], 'vat_comp_docno_idx');
        });

        Schema::create('gen_journal_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('description', 150)->default('');
            $table->foreignId('no_series_id')->nullable()->constrained('no_series')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'gjb_comp_name_uq');
        });

        Schema::create('gen_journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('gen_journal_batch_id')->constrained('gen_journal_batches')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->date('posting_date');
            $table->string('document_type', 32)->default('');
            $table->string('document_no', 40)->default('');
            $table->string('account_type', 24)->default('gl_account'); // gl_account|bank_account|customer|vendor
            $table->string('account_no', 32)->default('');
            $table->string('description', 200)->default('');
            $table->decimal('debit_amount', 18, 4)->default(0);
            $table->decimal('credit_amount', 18, 4)->default(0);
            $table->string('bal_account_type', 24)->nullable();
            $table->string('bal_account_no', 32)->nullable();
            $table->foreignId('dimension_set_id')->nullable()->constrained('dimension_sets')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'gen_journal_batch_id', 'line_no'], 'gjl_batch_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_journal_lines');
        Schema::dropIfExists('gen_journal_batches');
        Schema::dropIfExists('vat_entries');
        Schema::dropIfExists('vendor_ledger_entries');
        Schema::dropIfExists('customer_ledger_entries');
        Schema::dropIfExists('bank_account_ledger_entries');
        Schema::dropIfExists('gl_item_ledger_relations');
        Schema::dropIfExists('item_application_entries');
        Schema::dropIfExists('value_entries');
        Schema::dropIfExists('item_ledger_entries');
        Schema::dropIfExists('gl_entries');
        Schema::dropIfExists('gl_registers');
    }
};
