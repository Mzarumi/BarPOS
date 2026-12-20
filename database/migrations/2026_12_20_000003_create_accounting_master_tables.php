<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 64);
            $table->date('starting_date');
            $table->date('ending_date');
            $table->boolean('new_fiscal_year')->default(false);
            $table->boolean('closed')->default(false);
            $table->boolean('date_locked')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'starting_date'], 'accper_comp_start_uq');
        });

        Schema::create('dimensions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->boolean('is_global_1')->default(false);
            $table->boolean('is_global_2')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'dim_comp_code_uq');
        });

        Schema::create('dimension_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('dimension_id')->constrained('dimensions')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->boolean('blocked')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'dimension_id', 'code'], 'dimval_comp_dim_code_uq');
        });

        Schema::create('dimension_sets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('signature_hash', 64);
            $table->timestamps();

            $table->unique(['company_id', 'signature_hash'], 'dimset_comp_sig_uq');
        });

        Schema::create('dimension_set_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('dimension_set_id')->constrained('dimension_sets')->cascadeOnDelete();
            $table->foreignId('dimension_id')->constrained('dimensions')->cascadeOnDelete();
            $table->foreignId('dimension_value_id')->constrained('dimension_values')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['dimension_set_id', 'dimension_id'], 'dimset_ent_dim_uq');
        });

        // Posting group header tables (created before gl_accounts to avoid circular FKs)
        Schema::create('gen_bus_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'gbpg_comp_code_uq');
        });

        Schema::create('gen_prod_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'gppg_comp_code_uq');
        });

        Schema::create('inventory_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'invpg_comp_code_uq');
        });

        Schema::create('vat_bus_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'vbpg_comp_code_uq');
        });

        Schema::create('vat_prod_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'vppg_comp_code_uq');
        });

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 150);
            $table->string('address', 250)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_pos_location')->default(false);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'loc_comp_code_uq');
        });

        // Chart of Accounts (Business Central structure)
        Schema::create('gl_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('no', 32);
            $table->string('name', 150);
            $table->string('income_balance', 32)->default('balance_sheet'); // balance_sheet | income_statement
            $table->string('account_category', 32)->default('assets'); // assets|liabilities|equity|income|cogs|expense
            $table->string('account_subcategory', 80)->nullable();
            $table->string('account_type', 24)->default('posting'); // posting|heading|total|begin_total|end_total
            $table->string('totaling', 120)->nullable();
            $table->unsignedTinyInteger('indentation')->default(0);
            $table->boolean('direct_posting')->default(true);
            $table->boolean('blocked')->default(false);
            $table->string('gen_posting_type', 24)->nullable(); // sale | purchase | null
            $table->foreignId('gen_bus_posting_group_id')->nullable()->constrained('gen_bus_posting_groups')->nullOnDelete();
            $table->foreignId('gen_prod_posting_group_id')->nullable()->constrained('gen_prod_posting_groups')->nullOnDelete();
            $table->foreignId('vat_prod_posting_group_id')->nullable()->constrained('vat_prod_posting_groups')->nullOnDelete();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'no'], 'gla_comp_no_uq');
            $table->index(['company_id', 'account_category'], 'gla_comp_cat_idx');
        });

        // Posting Group setup matrices referencing gl_accounts
        Schema::create('customer_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->foreignId('receivables_account_id')->constrained('gl_accounts');
            $table->foreignId('service_charge_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'custpg_comp_code_uq');
        });

        Schema::create('vendor_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->foreignId('payables_account_id')->constrained('gl_accounts');
            $table->foreignId('service_charge_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'vendpg_comp_code_uq');
        });

        Schema::create('bank_account_posting_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->foreignId('gl_bank_account_id')->constrained('gl_accounts');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'bankpg_comp_code_uq');
        });

        Schema::create('general_posting_setups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('gen_bus_posting_group_id')->nullable()->constrained('gen_bus_posting_groups')->cascadeOnDelete();
            $table->foreignId('gen_prod_posting_group_id')->nullable()->constrained('gen_prod_posting_groups')->cascadeOnDelete();
            $table->foreignId('sales_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('sales_credit_memo_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('sales_line_disc_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('purch_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('purch_credit_memo_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('cogs_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('inventory_adjmt_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('direct_cost_applied_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'gen_bus_posting_group_id', 'gen_prod_posting_group_id'], 'gps_comp_bus_prod_uq');
        });

        Schema::create('inventory_posting_setups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('inventory_posting_group_id')->constrained('inventory_posting_groups')->cascadeOnDelete();
            $table->foreignId('inventory_account_id')->constrained('gl_accounts');
            $table->foreignId('inventory_interim_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'location_id', 'inventory_posting_group_id'], 'ips_comp_loc_inv_uq');
        });

        Schema::create('vat_posting_setups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('vat_bus_posting_group_id')->constrained('vat_bus_posting_groups')->cascadeOnDelete();
            $table->foreignId('vat_prod_posting_group_id')->constrained('vat_prod_posting_groups')->cascadeOnDelete();
            $table->string('vat_calculation_type', 32)->default('normal_vat');
            $table->decimal('vat_percent', 8, 4)->default(0);
            $table->foreignId('sales_vat_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->foreignId('purchase_vat_account_id')->nullable()->constrained('gl_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'vat_bus_posting_group_id', 'vat_prod_posting_group_id'], 'vps_comp_bus_prod_uq');
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('no', 32);
            $table->string('name', 150);
            $table->string('account_type', 32)->default('cash_till'); // cash_till|mpesa|bank|card_clearing
            $table->foreignId('bank_account_posting_group_id')->constrained('bank_account_posting_groups');
            $table->string('currency_code', 10)->default('KES');
            $table->boolean('is_active')->default(true);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'no'], 'bank_comp_no_uq');
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('no', 32);
            $table->string('name', 150);
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->foreignId('customer_posting_group_id')->constrained('customer_posting_groups');
            $table->foreignId('gen_bus_posting_group_id')->nullable()->constrained('gen_bus_posting_groups')->nullOnDelete();
            $table->foreignId('vat_bus_posting_group_id')->nullable()->constrained('vat_bus_posting_groups')->nullOnDelete();
            $table->decimal('credit_limit', 18, 4)->default(0);
            $table->boolean('is_walkin')->default(false);
            $table->boolean('blocked')->default(false);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'no'], 'cust_comp_no_uq');
        });

        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('no', 32);
            $table->string('name', 150);
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->foreignId('vendor_posting_group_id')->constrained('vendor_posting_groups');
            $table->foreignId('gen_bus_posting_group_id')->nullable()->constrained('gen_bus_posting_groups')->nullOnDelete();
            $table->foreignId('vat_bus_posting_group_id')->nullable()->constrained('vat_bus_posting_groups')->nullOnDelete();
            $table->boolean('blocked')->default(false);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'no'], 'vend_comp_no_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('vat_posting_setups');
        Schema::dropIfExists('inventory_posting_setups');
        Schema::dropIfExists('general_posting_setups');
        Schema::dropIfExists('bank_account_posting_groups');
        Schema::dropIfExists('vendor_posting_groups');
        Schema::dropIfExists('customer_posting_groups');
        Schema::dropIfExists('gl_accounts');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('vat_prod_posting_groups');
        Schema::dropIfExists('vat_bus_posting_groups');
        Schema::dropIfExists('inventory_posting_groups');
        Schema::dropIfExists('gen_prod_posting_groups');
        Schema::dropIfExists('gen_bus_posting_groups');
        Schema::dropIfExists('dimension_set_entries');
        Schema::dropIfExists('dimension_sets');
        Schema::dropIfExists('dimension_values');
        Schema::dropIfExists('dimensions');
        Schema::dropIfExists('accounting_periods');
    }
};
