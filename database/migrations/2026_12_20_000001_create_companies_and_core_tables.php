<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique('comp_code_uq');
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('currency_code', 10)->default('KES');
            $table->string('tax_pin', 50)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('experience_tier', 32)->default('full_erp');
            $table->foreignId('copied_from_company_id')
                ->nullable()
                ->constrained('companies')
                ->nullOnDelete();
            $table->json('settings')->nullable();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();
        });

        Schema::create('company_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('feature_key', 64);
            $table->boolean('is_enabled')->default(false);
            $table->json('config')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'feature_key'], 'comp_feat_uq');
        });

        Schema::create('no_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 150);
            $table->boolean('default_nos')->default(true);
            $table->boolean('manual_nos')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'noser_comp_code_uq');
        });

        Schema::create('no_series_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('no_series_id')->constrained('no_series')->cascadeOnDelete();
            $table->string('prefix', 20)->default('');
            $table->string('starting_no', 32);
            $table->string('ending_no', 32)->nullable();
            $table->string('last_no_used', 32)->nullable();
            $table->date('last_date_used')->nullable();
            $table->unsignedInteger('increment_by')->default(1);
            $table->unsignedTinyInteger('pad_length')->default(5);
            $table->timestamps();

            $table->index(['company_id', 'no_series_id'], 'noser_line_comp_idx');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 64);
            $table->string('action', 64);
            $table->string('auditable_type', 150)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'module', 'created_at'], 'audit_comp_mod_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('no_series_lines');
        Schema::dropIfExists('no_series');
        Schema::dropIfExists('company_features');
        Schema::dropIfExists('companies');
    }
};
