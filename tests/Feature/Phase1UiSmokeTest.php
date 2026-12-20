<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyCopyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->get('/login')->assertOk();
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
}
