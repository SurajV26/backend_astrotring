<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Chat\CreateResponse;
use Tests\TestCase;

class DeepVedicReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config([
            'database.default' => 'deep_report_testing',
            'database.connections.deep_report_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'cache.default' => 'array',
        ]);
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('type'); $table->unsignedInteger('role_id');
            $table->date('dob'); $table->time('birth_time'); $table->json('birth_place');
            $table->softDeletes(); $table->timestamps();
        });
        foreach (['2026_07_21_165841_create_user_astrology_charts_table.php',
            '2026_12_17_000001_create_deep_vedic_reports_table.php',
            '2026_12_17_000002_add_hindi_to_deep_vedic_reports.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    public function test_reports_require_a_chart_and_are_saved_once_for_the_account(): void
    {
        $path = '/api/user/astrology/deep-vedic-reports';
        $this->getJson($path)->assertUnauthorized();
        $user = $this->account('Reader One');
        Sanctum::actingAs($user);
        $this->postJson($path, ['slug' => 'unknown'])->assertUnprocessable();
        $this->postJson($path, ['slug' => 'career-mastery'])->assertUnprocessable()->assertJsonValidationErrors('birth');
        $user->astrologyChart()->create(['ascendant' => 'Aries', 'moon_rashi' => 'Taurus',
            'nakshatra_name' => 'Rohini', 'd10_chart' => ['Sun' => ['sign' => 'Leo']]]);
        $chapters = array_map(fn ($i) => ['title' => "Chapter $i", 'evidence' => ['Aries ascendant'],
            'reading' => 'A chart-based reading.', 'guidance' => ['Reflect on your options.']], range(1, 10));
        $hindi = array_map(fn ($i) => ['title' => "अध्याय $i", 'evidence' => ['मेष लग्न'],
            'reading' => 'कुंडली पर आधारित विश्लेषण।', 'guidance' => ['अपने विकल्पों पर विचार करें।']], range(1, 10));
        OpenAI::fake([
            CreateResponse::fake(['choices' => [['message' => ['content' => json_encode(['chapters' => $chapters])]]]]),
            CreateResponse::fake(['choices' => [['message' => ['content' => json_encode(['chapters' => $hindi], JSON_UNESCAPED_UNICODE)]]]]),
        ]);

        $first = $this->postJson($path, ['slug' => 'career-mastery'])->assertAccepted()
            ->assertJsonPath('data.chart_snapshot.ascendant', 'Aries')
            ->assertJsonPath('data.birth_snapshot.name', 'Reader One')->json('data');
        $this->postJson($path, ['slug' => 'career-mastery'])->assertOk()->assertJsonPath('data.id', $first['id']);
        $this->assertDatabaseCount('deep_vedic_reports', 1);
        $this->getJson($path)->assertOk()->assertJsonPath('reports.0.slug', 'career-mastery');
        $this->getJson("$path/{$first['id']}")->assertOk()->assertJsonPath('data.id', $first['id']);
        $this->postJson("$path/{$first['id']}/hindi")->assertAccepted();
        $this->getJson("$path/{$first['id']}")->assertJsonPath('data.hindi_status', 'ready')
            ->assertJsonPath('data.content_hi.chapters.0.reading', 'कुंडली पर आधारित विश्लेषण।')
            ->assertJsonPath('data.content.chapters.0.reading', 'A chart-based reading.');
        $this->postJson("$path/{$first['id']}/hindi")->assertOk();

        $url = "$path/{$first['id']}/pdf";
        $this->getJson($url.'?language=fr')->assertUnprocessable();
        config(['reports.pdf_workers'=>1]);
        $busy = \Illuminate\Support\Facades\Cache::lock('reports:pdf:slot:0', 60);
        $this->assertTrue($busy->get());
        $this->getJson($url.'?language=en')->assertStatus(503)->assertHeader('Retry-After','3');
        $busy->release();
        // Shared hosting can disable child processes.
        config(['reports.php_cli'=>false]);
        foreach (['en','hi'] as $language) {
            $pdf = $this->getJson($url.'?language='.$language)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        }
        // Exercise the isolated PHP process used when the host permits proc_open.
        config(['reports.php_cli'=>PHP_BINARY]);
        $childPdf = $this->getJson($url.'?language=en')->assertOk();
        $this->assertStringStartsWith('%PDF-', $childPdf->getContent());

        Sanctum::actingAs($this->account('Reader Two'));
        $this->getJson($url.'?language=hi')->assertNotFound();
        $this->getJson("$path/{$first['id']}")->assertNotFound();
        $this->postJson("$path/{$first['id']}/hindi")->assertNotFound();
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'reports');
    }

    private function account(string $name): User
    {
        return User::create(['name' => $name, 'type' => 'user', 'role_id' => 3,
            'dob' => '1994-01-01', 'birth_time' => '12:30:00',
            'birth_place' => ['displayName' => 'Delhi, India', 'latitude' => 28.61,
                'longitude' => 77.21, 'timezone' => 5.5]]);
    }
}
