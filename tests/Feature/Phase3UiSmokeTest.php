<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Company\Models\Company;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3UiSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_power_bi_studio_qa_and_csv_export(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@cronus.co.ke')->firstOrFail();
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $cronus->id])
            ->get('/analytics')
            ->assertOk()
            ->assertSee('Analytics BI Studio');

        $this->actingAs($admin)
            ->withSession(['active_company_id' => $cronus->id])
            ->get('/analytics/qa?q=Top+5+beers+this+month')
            ->assertOk()
            ->assertSee('Ask Your Business');

        $csvResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => $cronus->id])
            ->get('/analytics/export/sales.csv');

        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
    }

    public function test_cashier_receives_403_on_executive_analytics_and_qa(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@cronus.co.ke')->firstOrFail();
        $cronus = Company::where('code', 'CRONUS')->firstOrFail();

        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/analytics')->assertForbidden();
        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/analytics/qa')->assertForbidden();
        $this->actingAs($cashier)->withSession(['active_company_id' => $cronus->id])->get('/analytics/export/sales.csv')->assertForbidden();
    }
}
