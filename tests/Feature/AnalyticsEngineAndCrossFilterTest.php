<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Company\Models\Company;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Reporting\Services\AnalyticsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsEngineAndCrossFilterTest extends TestCase
{
    use RefreshDatabase;

    private Company $cronus;

    private AnalyticsService $analytics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $this->analytics = app(AnalyticsService::class);
    }

    public function test_dashboard_returns_rich_cronus_kpis_charts_and_respects_margin_permission(): void
    {
        $full = $this->analytics->dashboard($this->cronus, ['range' => '30d'], true);

        $this->assertGreaterThan(0, $full['kpis']['revenue']['value']);
        $this->assertNotNull($full['kpis']['gross_profit']);
        $this->assertGreaterThanOrEqual(18, $full['kpis']['receipts']['value']);
        $this->assertNotEmpty($full['by_category']);
        $this->assertNotEmpty($full['by_payment']);
        $this->assertCount(7, $full['hourly_heatmap']); // Mon..Sun
        $this->assertCount(5, $full['pnl_waterfall']);
        $this->assertNotEmpty($full['top_products']);
        $this->assertNotEmpty($full['stock_runway']);
        $this->assertNotEmpty($full['cashier_leaderboard']);
        $this->assertNotEmpty($full['drill_receipts']);

        // When user lacks profit_margins permission, COGS & margins MUST be hidden
        $restricted = $this->analytics->dashboard($this->cronus, ['range' => '30d'], false);
        $this->assertNull($restricted['kpis']['gross_profit']);
        $this->assertEmpty($restricted['pnl_waterfall']);
        $this->assertNull($restricted['by_category'][0]['gross_profit']);
    }

    public function test_cross_filtering_by_category_and_payment_method_narrows_metrics(): void
    {
        $all = $this->analytics->dashboard($this->cronus, ['range' => '30d'], true);
        $beers = ItemCategory::where('company_id', $this->cronus->id)->where('code', 'BEERS')->firstOrFail();

        $beerOnly = $this->analytics->dashboard($this->cronus, ['range' => '30d', 'category_id' => $beers->id], true);
        $this->assertGreaterThan(0, $beerOnly['kpis']['revenue']['value']);
        $this->assertLessThan($all['kpis']['revenue']['value'], $beerOnly['kpis']['revenue']['value']);

        $mpesaOnly = $this->analytics->dashboard($this->cronus, ['range' => '30d', 'payment_method' => 'mpesa'], true);
        $this->assertGreaterThan(0, $mpesaOnly['kpis']['revenue']['value']);
        $this->assertLessThan($all['kpis']['revenue']['value'], $mpesaOnly['kpis']['revenue']['value']);
        $this->assertGreaterThan(0, count($mpesaOnly['drill_receipts']));
    }

    public function test_sales_csv_export_contains_header_and_rows(): void
    {
        $csv = $this->analytics->exportSalesCsv($this->cronus, ['range' => '30d']);
        $this->assertStringContainsString('Receipt No', $csv);
        $this->assertStringContainsString('FIFO Cost', $csv);
        $this->assertGreaterThan(5, substr_count($csv, "\n"));
    }
}
