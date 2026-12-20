<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2UiSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_all_phase2_screens(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();

        foreach (['/pos', '/pos/shifts', '/pos/tables', '/pos/sales', '/inventory/recipes', '/purchasing'] as $uri) {
            $this->actingAs($admin)
                ->withSession(['active_company_id' => $cronus->id])
                ->get($uri)
                ->assertOk();
        }
    }

    public function test_cashier_can_use_pos_and_shifts_but_not_purchasing_or_recipes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();

        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/pos')->assertOk();
        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/pos/shifts')->assertOk();
        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/purchasing')->assertForbidden();
        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/inventory/recipes')->assertForbidden();
    }
}
