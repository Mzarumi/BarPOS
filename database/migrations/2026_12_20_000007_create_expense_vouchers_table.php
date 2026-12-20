<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('voucher_no', 40);
            $table->date('posting_date');
            $table->string('category', 40)->default('kitchen_market');
            $table->string('payee', 140);
            $table->string('description', 255);
            $table->foreignId('expense_gl_account_id')->constrained('gl_accounts')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->decimal('amount', 18, 4);
            $table->string('reference_no', 80)->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('gl_register_id')->nullable()->constrained('gl_registers')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'voucher_no']);
            $table->index(['company_id', 'posting_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_vouchers');
    }
};
