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
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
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

    public function test_security_password_reset_user_suspension_and_company_freeze_lifecycle(): void
    {
        $owner = User::create([
            'name' => 'Tenant Owner',
            'email' => 'tenant-owner@example.test',
            'password' => Hash::make('InitPass123!'),
        ]);
        $staff = User::create([
            'name' => 'Tenant Staff',
            'email' => 'tenant-staff@example.test',
            'password' => Hash::make('StaffPass123!'),
        ]);

        $tenantCompany = app(CompanyCopyService::class)->createBlank([
            'code' => 'CLIENT01',
            'name' => 'Client One Lounge',
        ], $owner);

        $tenantCompany->users()->attach($staff->id, ['is_active' => true]);

        // 1. Signed-in user can change their own password (requires valid current password)
        $this->actingAs($staff)
            ->withSession(['active_company_id' => $tenantCompany->id])
            ->post(route('account.password.update'), [
                'current_password' => 'WrongCurrent123!',
                'password' => 'StaffUpdated123!',
                'password_confirmation' => 'StaffUpdated123!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($staff)
            ->withSession(['active_company_id' => $tenantCompany->id])
            ->post(route('account.password.update'), [
                'current_password' => 'StaffPass123!',
                'password' => 'StaffUpdated123!',
                'password_confirmation' => 'StaffUpdated123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('StaffUpdated123!', $staff->fresh()->password));

        // 2. Company admin can reset another user's password and suspend/reactivate them
        session(['active_company_id' => $tenantCompany->id]);
        $this->actingAs($owner)->withSession(['active_company_id' => $tenantCompany->id])
            ->get('/security/users')
            ->assertOk();

        \Livewire\Livewire::test(\App\Livewire\Security\UserRoleManager::class)
            ->call('openPasswordModal', $staff->id)
            ->set('resetPasswordValue', 'AdminReset999!')
            ->call('saveResetPassword')
            ->assertOk()
            ->assertSet('showPasswordModal', false);

        $this->assertTrue(Hash::check('AdminReset999!', $staff->fresh()->password));

        \Livewire\Livewire::test(\App\Livewire\Security\UserRoleManager::class)
            ->call('toggleUserActive', $staff->id)
            ->assertOk();

        $this->assertFalse((bool) DB::table('company_user')
            ->where('company_id', $tenantCompany->id)
            ->where('user_id', $staff->id)
            ->value('is_active'));

        // Suspended staff cannot access company routes or sign in
        $this->actingAs($staff)
            ->withSession(['active_company_id' => $tenantCompany->id])
            ->get(route('dashboard'))
            ->assertStatus(403);

        auth()->logout();
        $this->post('/login', [
            'email' => 'tenant-staff@example.test',
            'password' => 'AdminReset999!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Reactivate staff
        session(['active_company_id' => $tenantCompany->id]);
        $this->actingAs($owner)
            ->withSession(['active_company_id' => $tenantCompany->id])
            ->get('/security/users')
            ->assertOk();

        \Livewire\Livewire::test(\App\Livewire\Security\UserRoleManager::class)
            ->call('toggleUserActive', $staff->id)
            ->assertOk();

        $this->assertTrue((bool) DB::table('company_user')
            ->where('company_id', $tenantCompany->id)
            ->where('user_id', $staff->id)
            ->value('is_active'));

        // 3. Admin can freeze and reactivate a non-demo company (when currently on another company)
        $baseCompany = app(CompanyCopyService::class)->createBlank([
            'code' => 'BASEHQ',
            'name' => 'Base HQ',
        ], $owner);

        session(['active_company_id' => $baseCompany->id]);
        $this->actingAs($owner)
            ->withSession(['active_company_id' => $baseCompany->id])
            ->get('/companies')
            ->assertOk();

        \Livewire\Livewire::test(\App\Livewire\Company\CompanyManager::class)
            ->call('toggleCompanyActive', $tenantCompany->id)
            ->assertOk();

        $this->assertFalse((bool) $tenantCompany->fresh()->is_active);

        $this->actingAs($owner)
            ->withSession(['active_company_id' => $baseCompany->id])
            ->post(route('company.switch', $tenantCompany))
            ->assertStatus(403);

        \Livewire\Livewire::test(\App\Livewire\Company\CompanyManager::class)
            ->call('toggleCompanyActive', $tenantCompany->id)
            ->assertOk();

        $this->assertTrue((bool) $tenantCompany->fresh()->is_active);
    }

    public function test_admin_can_delete_full_data_copied_company_safely_with_demo_protected(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        }

        $cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();

        $fullCopy = app(CompanyCopyService::class)->copy(
            $cronus,
            ['code' => 'DELPOS', 'name' => 'Deletable Bar'],
            CompanyCopyService::MODE_FULL_DATA,
            $admin,
        );

        session(['active_company_id' => $cronus->id]);
        $this->actingAs($admin)
            ->withSession(['active_company_id' => $cronus->id])
            ->get('/companies')
            ->assertOk();

        // Demo company cannot be deleted
        \Livewire\Livewire::test(\App\Livewire\Company\CompanyManager::class)
            ->call('openDeleteModal', $cronus->id)
            ->assertOk()
            ->assertSet('showDeleteModal', false);

        // Wrong confirmation code is rejected and keeps company intact
        \Livewire\Livewire::test(\App\Livewire\Company\CompanyManager::class)
            ->call('openDeleteModal', $fullCopy->id)
            ->assertOk()
            ->assertSet('showDeleteModal', true)
            ->set('deleteConfirmCode', 'WRONG')
            ->call('confirmDeleteCompany')
            ->assertHasErrors('deleteConfirmCode');

        $this->assertDatabaseHas('companies', ['id' => $fullCopy->id]);

        // Exact code deletes the copied company and all its ledgers cleanly
        \Livewire\Livewire::test(\App\Livewire\Company\CompanyManager::class)
            ->call('openDeleteModal', $fullCopy->id)
            ->assertOk()
            ->set('deleteConfirmCode', 'delpos')
            ->call('confirmDeleteCompany')
            ->assertOk()
            ->assertHasNoErrors()
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseMissing('companies', ['id' => $fullCopy->id]);
        $this->assertDatabaseHas('companies', ['id' => $cronus->id]);
    }

    public function test_guest_can_request_and_complete_email_password_reset(): void
    {
        Notification::fake();

        $this->get('/login')->assertOk()->assertSee('Forgot password?');
        $this->get('/forgot-password')->assertOk()->assertSee('Email Password Reset Link');

        $this->post('/forgot-password', ['email' => $this->admin->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        $capturedToken = null;
        Notification::assertSentTo($this->admin, ResetPassword::class, function (ResetPassword $notification) use (&$capturedToken): bool {
            $capturedToken = $notification->token;

            return true;
        });

        $this->assertNotNull($capturedToken);

        $this->get('/reset-password/'.$capturedToken.'?email='.urlencode($this->admin->email))
            ->assertOk()
            ->assertSee('Save New Password');

        $this->post('/reset-password', [
            'token' => $capturedToken,
            'email' => $this->admin->email,
            'password' => 'RecoveredPass123!',
            'password_confirmation' => 'RecoveredPass123!',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('RecoveredPass123!', $this->admin->fresh()->password));
    }
}
