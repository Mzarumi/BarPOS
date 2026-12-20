<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Company\Models\Company;
use App\Modules\Reporting\Services\BusinessQaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessQaEngineTest extends TestCase
{
    use RefreshDatabase;

    private Company $cronus;

    private BusinessQaService $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cronus = Company::where('code', 'CRONUS')->firstOrFail();
        $this->qa = app(BusinessQaService::class);
    }

    public function test_natural_language_intents_return_structured_charts_and_tables(): void
    {
        $cases = [
            'Top 5 beers this month' => ['top_items', 'bar'],
            'M-Pesa vs cash last 30 days' => ['payment_mix', 'donut'],
            'Gross margin by category this month' => ['gross_margin', 'bar'],
            'Which cashier had variance this month?' => ['cashier_variance', 'bar'],
            'Low stock items' => ['low_stock', 'bar'],
            'What are our busiest hours?' => ['peak_hours', 'bar'],
            'Compare sales this week vs last week' => ['compare_periods', 'bar'],
            'Wastage and expenses this month' => ['wastage_expenses', 'bar'],
            'Total sales trend last 30 days' => ['sales_summary', 'area'],
        ];

        foreach ($cases as $prompt => [$expectedIntent, $expectedChart]) {
            $res = $this->qa->ask($this->cronus, $prompt, true);
            $this->assertSame($expectedIntent, $res['intent'], "Prompt failed intent match: {$prompt}");
            $this->assertSame($expectedChart, $res['chart_type'], "Prompt failed chart type: {$prompt}");
            $this->assertNotEmpty($res['headline']);
            $this->assertNotEmpty($res['rows'], "Expected rows for prompt: {$prompt}");
        }
    }

    public function test_margin_question_is_blocked_without_profit_margin_permission(): void
    {
        $res = $this->qa->ask($this->cronus, 'Gross margin by category', false);
        $this->assertSame('gross_margin', $res['intent']);
        $this->assertSame('none', $res['chart_type']);
        $this->assertStringContainsString('Restricted', $res['headline']);
        $this->assertEmpty($res['rows']);
    }

    public function test_cashier_variance_identifies_seeded_shortage(): void
    {
        $res = $this->qa->ask($this->cronus, 'Which cashier had variance this month?', true);
        $this->assertStringContainsString('150.00', $res['headline']);
    }
}
