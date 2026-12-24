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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase1UiSmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Company $cronus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('admin@cronus.co.ke')
            ->assertDontSee('CRONUS Demo Accounts');
    }

    public function test_admin_can_access_all_phase1_screens(): void
    {
        $routes = [
            '/',
            '/companies',
            '/features',
            '/security/roles',
            '/security/users',
            '/accounting/coa',
            '/accounting/posting-setup',
            '/accounting/journals',
            '/accounting/gl-entries',
            '/accounting/statements',
            '/inventory/ledger',
        ];

        foreach ($routes as $uri) {
            $this->actingAs($this->admin)
                ->withSession(['active_company_id' => $this->cronus->id])
                ->get($uri)
                ->assertOk();
        }
    }

    public function test_cashier_receives_403_on_restricted_accounting_and_security_routes(): void
    {
        $this->actingAs($this->cashier)
            ->withSession(['active_company_id' => $this->cronus->id])
            ->get('/accounting/posting-setup')
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->withSession(['active_company_id' => $this->cronus->id])
            ->get('/security/roles')
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->withSession(['active_company_id' => $this->cronus->id])
            ->get('/features')
            ->assertForbidden();
    }

    public function test_company_switch_updates_session_for_authorized_user(): void
    {
        $second = app(CompanyCopyService::class)->createBlank([
            'code' => 'SECOND',
            'name' => 'Second Bar',
        ], $this->admin);

        $this->actingAs($this->admin)
            ->withSession(['active_company_id' => $this->cronus->id])
            ->post(route('company.switch', $second))
            ->assertRedirect()
            ->assertSessionHas('active_company_id', $second->id);
    }

    public function test_user_is_fixed_to_assigned_company_without_switch_or_create_permission(): void
    {
        $companyX = app(CompanyCopyService::class)->copy($this->cronus, [
            'code' => 'CLIENTX',
            'name' => 'Client X Lounge',
        ], CompanyCopyService::MODE_SETUP_ONLY, $this->admin);

        $companyY = app(CompanyCopyService::class)->copy($this->cronus, [
            'code' => 'CLIENTY',
            'name' => 'Client Y Lounge',
        ], CompanyCopyService::MODE_SETUP_ONLY, $this->admin);

        $tester = User::create([
            'name' => 'Client Tester',
            'email' => 'tester@clientx.co.ke',
            'password' => Hash::make('secret123'),
        ]);

        $ownerRoleX = Role::withoutGlobalScopes()
            ->where('company_id', $companyX->id)
            ->where('code', 'OWNER')
            ->firstOrFail();

        // Attach tester ONLY to Company X as OWNER
        DB::table('company_user')->insert([
            'company_id' => $companyX->id,
            'user_id' => $tester->id,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('company_user_roles')->insert([
            'company_id' => $companyX->id,
            'user_id' => $tester->id,
            'role_id' => $ownerRoleX->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. OWNER cannot access /companies to create or copy companies
        $this->actingAs($tester)
            ->withSession(['active_company_id' => $companyX->id])
            ->get('/companies')
            ->assertForbidden();

        // 2. Attach tester to Company Y too, WITHOUT granting company.switch -> still locked in Company X
        DB::table('company_user')->insert([
            'company_id' => $companyY->id,
            'user_id' => $tester->id,
            'is_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($tester)
            ->withSession(['active_company_id' => $companyX->id])
            ->post(route('company.switch', $companyY))
            ->assertForbidden();

        // 3. Grant company.switch explicitly to OWNER in Company X -> now tester can switch to Company Y
        $switchPerm = Permission::where('code', 'company.switch')->firstOrFail();
        app(PermissionResolver::class)->setRolePermission($ownerRoleX, $switchPerm->id, 'allow');

        $this->actingAs($tester)
            ->withSession(['active_company_id' => $companyX->id])
            ->post(route('company.switch', $companyY))
            ->assertRedirect()
            ->assertSessionHas('active_company_id', $companyY->id);
    }
}
