<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('permissions')->nullOnDelete();
            $table->string('code', 120)->unique('perm_code_uq');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('module_key', 64)->index('perm_mod_idx');
            $table->string('node_type', 24)->default('action');
            $table->unsignedTinyInteger('depth')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('constraint_schema')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_super')->default(false);
            $table->json('ext_attributes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'roles_comp_code_uq');
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('effect', 16)->default('allow');
            $table->json('constraints')->nullable();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id'], 'role_perm_uq');
            $table->index(['company_id', 'role_id'], 'role_perm_comp_idx');
        });

        Schema::create('company_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'user_id'], 'comp_user_uq');
        });

        Schema::create('company_user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'role_id'], 'comp_user_role_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user_roles');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
