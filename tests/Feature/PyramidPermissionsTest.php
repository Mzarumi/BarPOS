<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyCopyService;
use App\Modules\Security\Models\Permission;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Services\PermissionResolver;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PyramidPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Company $cronus;

    private PermissionResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $this->resolver = app(PermissionResolver::class);
    }

    public function test_module_allow_cascades_and_explicit_leaf_deny_overrides(): void
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $this->cronus->id,
            'code' => 'JUNIOR_ACC',
            'name' => 'Junior Accountant',
        ]);

        $perms = Permission::all()->keyBy('code');
        $this->resolver->setRolePermission($role, $perms['accounting']->id, 'allow');
        $this->resolver->setRolePermission($role, $perms['accounting.gl.journals.post_backdated']->id, 'deny');
        $this->resolver->setRolePermission($role, $perms['accounting.gl.entries.reverse']->id, 'deny');

        $user = User::factory()->create();
        DB::table('company_user')->insert(['company_id' => $this->cronus->id, 'user_id' => $user->id, 'is_active' => true]);
        DB::table('company_user_roles')->insert(['company_id' => $this->cronus->id, 'user_id' => $user->id, 'role_id' => $role->id]);

        // Inherited ALLOW from root `accounting` module
        $this->assertTrue($this->resolver->can($user, $this->cronus, 'accounting.coa.view'));
        $this->assertTrue($this->resolver->can($user, $this->cronus, 'accounting.gl.journals.post'));

        // Explicit leaf DENY overrides ancestor ALLOW
        $this->assertFalse($this->resolver->can($user, $this->cronus, 'accounting.gl.journals.post_backdated'));
        $this->assertFalse($this->resolver->can($user, $this->cronus, 'accounting.gl.entries.reverse'));

        // Unrelated module stays denied
        $this->assertFalse($this->resolver->can($user, $this->cronus, 'security.roles.delete'));
    }

    public function test_numeric_constraint_resolves_highest_allowed_value_across_roles(): void
    {
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $this->assertSame(5.0, (float) $this->resolver->constraint($cashier, $this->cronus, 'pos.sales.discount.apply', 'max_percent'));

        // Also assign SUPERVISOR (max_percent = 20)
        $supRole = Role::withoutGlobalScopes()->where('company_id', $this->cronus->id)->where('code', 'SUPERVISOR')->firstOrFail();
        DB::table('company_user_roles')->insert(['company_id' => $this->cronus->id, 'user_id' => $cashier->id, 'role_id' => $supRole->id]);
        $this->resolver->forgetCompanyCache($this->cronus->id);

        $this->assertSame(20.0, (float) $this->resolver->constraint($cashier, $this->cronus, 'pos.sales.discount.apply', 'max_percent'));
    }

    public function test_company_scoped_role_isolation(): void
    {
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();

        $companyB = app(CompanyCopyService::class)->createBlank([
            'code' => 'BAR_B',
            'name' => 'Bar B Limited',
        ], $admin);

        // Cashier can sell in CRONUS, but has NO permissions in BAR_B
        $this->assertTrue($this->resolver->can($cashier, $this->cronus, 'pos.terminal.sell'));
        $this->assertFalse($this->resolver->can($cashier, $companyB, 'pos.terminal.sell'));
    }
}
