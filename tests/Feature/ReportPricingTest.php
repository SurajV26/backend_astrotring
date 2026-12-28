<?php

namespace Tests\Feature;

use App\Models\ReportPricing;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportPricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        config([
            'database.default' => 'report_pricing_testing',
            'database.connections.report_pricing_testing' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
            ],
        ]);
        (require database_path('migrations/2026_12_18_163806_create_report_pricings_table.php'))->up();
    }

    public function test_modal_create_update_list_and_delete(): void
    {
        $create = route('admin.report_pricings.create.index');
        $this->get($create)->assertOk()->assertSee('report-pricing-form');

        $post = route('admin.report_pricings.create');
        $this->postJson($post, ['name' => 'Career Report', 'slug' => 'career-report', 'price' => '499.00', 'status' => 1])
            ->assertCreated();
        $pricing = ReportPricing::firstOrFail();
        $this->assertSame('499.00', $pricing->price);
        $this->postJson($post, ['name' => 'Duplicate', 'slug' => 'career-report', 'price' => '1.00', 'status' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');

        $this->withoutExceptionHandling();
        $edit = route('admin.report_pricings.update.index', ['pricing' => $pricing]);
        $this->get($edit)->assertOk()->assertSee('Career Report');
        $update = route('admin.report_pricings.update', ['pricing' => $pricing]);
        $this->postJson($update, ['name' => 'Career Guidance', 'slug' => 'career-report', 'price' => '299.50', 'status' => 0])
            ->assertOk();
        $this->assertDatabaseHas('report_pricing', ['id' => $pricing->id, 'price' => '299.50', 'status' => 0]);
        $this->getJson(route('admin.report_pricings.list').'?draw=1&start=0&length=10')
            ->assertOk()->assertJsonPath('data.0.name', 'Career Guidance');

        $this->postJson(route('admin.report_pricings.delete', ['pricing' => $pricing]))->assertOk();
        $this->assertDatabaseCount('report_pricing', 0);
    }

    public function test_migration_rolls_back_the_created_table(): void
    {
        (require database_path('migrations/2026_12_18_163806_create_report_pricings_table.php'))->down();
        $this->assertFalse(Schema::hasTable('report_pricing'));
    }
}
