<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserReport;
use App\Services\OpenAiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PersonalAstrologyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);

        config([
            'database.default' => 'astrology_testing',
            'database.connections.astrology_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'cache.default' => 'array',
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->unsignedInteger('role_id');
            $table->date('dob');
            $table->time('birth_time');
            $table->json('birth_place');
            $table->softDeletes();
            $table->timestamps();
        });

        foreach ([
            '2026_07_21_165841_create_user_astrology_charts_table.php',
            '2026_12_15_000001_create_marriage_matches_table.php',
            '2026_12_15_000002_create_user_report_table.php',
            '2026_12_15_000003_allow_guest_marriage_matches.php',
            '2026_12_16_000004_add_yearly_report_languages_and_queue.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        Http::preventStrayRequests();
    }

    public function test_yearly_forecast_is_saved_once_and_private(): void
    {
        $this->getJson('/api/user/astrology/yearly-reports')->assertUnauthorized();

        $user = $this->account('Forecast Owner');
        $user->astrologyChart()->create(['ascendant' => 'Aries', 'moon_rashi' => 'Taurus', 'nakshatra_name' => 'Rohini']);
        Sanctum::actingAs($user);

        Http::fake(['*/gochara/range' => function (Request $request) {
            $days = [];
            foreach (\Carbon\CarbonPeriod::create($request['from_date'], $request['to_date']) as $date) {
                $days[] = ['date' => $date->format('Y-m-d'), 'planets' => [
                    ['planet' => 'Jupiter', 'sign' => $date->month === 1 ? 'Cancer' : 'Leo', 'house_from_lagna' => 4],
                ]];
            }
            return Http::response(['gochara_range' => ['days' => $days, 'natal_ref' => ['lagna_sign' => 'Aries']]]);
        }]);

        $content = [
            'overview' => 'A saved yearly reading.',
            'themes' => ['career' => 'Work', 'relationships' => 'Relationships', 'finances' => 'Planning', 'wellbeing' => 'Rest'],
            'months' => array_map(fn ($month) => ['month' => $month, 'title' => 'Month ' . $month, 'text' => 'Notes for month ' . $month, 'action' => 'Reflect', 'career'=>'Work','business'=>'Business','finances'=>'Budget','relationships'=>'Family','wellbeing'=>'Rest','opportunity'=>'Open','caution'=>'Review'], range(1, 12)),
            'remedies' => array_fill(0, 4, ['title' => 'Reflection', 'practice' => 'Take time for reflection.', 'reason' => 'The chart suggests reflection.']),
        ];
        $hindi = [
            'overview' => 'सहेजा हुआ वार्षिक भविष्यफल।',
            'themes' => ['career' => 'काम', 'relationships' => 'रिश्ते', 'finances' => 'योजना', 'wellbeing' => 'विश्राम'],
            'months' => array_map(fn ($month) => ['month' => $month, 'title' => 'महीना ' . $month, 'text' => 'मासिक विवरण', 'action' => 'चिंतन करें।','career'=>'काम','business'=>'व्यापार','finances'=>'बचत','relationships'=>'परिवार','wellbeing'=>'आराम','opportunity'=>'अवसर','caution'=>'ध्यान'], range(1, 12)),
            'remedies' => array_fill(0, 4, ['title' => 'चिंतन', 'practice' => 'चिंतन के लिए समय निकालें।', 'reason' => 'कुंडली चिंतन का संकेत देती है।']),
        ];
        $writer = $this->mock(OpenAiService::class);
        $writer->shouldReceive('streamForecast')->once()->ordered()->andReturnUsing(function ($messages, $progress) use ($content) {
            $this->assertDatabaseHas('user_report', ['forecast_stage' => 'writing', 'hindi_stage' => 'queued']);
            $progress(5);
            $this->getJson('/api/user/astrology/yearly-reports/' . UserReport::firstOrFail()->id)->assertJsonPath('data.completed_months', 5);
            return json_encode($content);
        });
        $writer->shouldReceive('streamForecast')->once()->ordered()->andReturnUsing(function ($messages) use ($content, $hindi) {
            $this->assertDatabaseHas('user_report', ['forecast_stage' => 'ready', 'hindi_stage' => 'translating']);
            $this->assertSame($content, json_decode($messages[1]['content'], true));
            return json_encode($hindi);
        });

        $this->withoutExceptionHandling();
        $path = '/api/user/astrology/yearly-reports';
        $pending = $this->postJson($path, ['language' => 'hi'])->assertAccepted()->assertJsonPath('data.stage', 'queued')->json('data');
        $id = $pending['id'];
        $this->postJson($path, ['language' => 'hi'])->assertAccepted();
        Http::assertNothingSent();
        $queue = Queue::connection('yearly-forecasts');
        $this->assertSame(1, $queue->size());
        $queue->push(new \App\Jobs\GenerateYearlyForecast(9999));
        $this->postJson("$path/$id/start")->assertAccepted();
        $this->assertSame(1, $queue->size());
        $this->postJson("$path/$id/start")->assertOk();

        $created = $this->getJson("$path/$id")->assertOk()->assertJsonPath('data.stage', 'ready')
            ->assertJsonPath('data.chart.nakshatra', 'Rohini')->assertJsonPath('data.birth.name', 'Forecast Owner')->json('data');
        $this->getJson("$path/$id?language=hi")->assertOk()->assertJsonPath('data.stage', 'ready')
            ->assertJsonPath('data.content', $hindi)->assertJsonPath('data.id', $id);
        foreach (['en','hi'] as $language) {
            $pdf = $this->getJson("$path/$id/pdf?language=$language")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        }
        $this->getJson("$path/$id?compact=1")->assertJsonMissingPath('data.content')->assertJsonPath('data.stage','ready');
        $user->update(['name' => 'Updated profile name']);

        $this->postJson('/api/user/astrology/yearly-reports')->assertOk()->assertExactJson(['data' => $created]);
        $this->assertDatabaseCount('user_report', 1);
        Http::assertSentCount(7);
        $this->assertSame('Leo', $created['transits'][1]['events'][0]['sign']);

        $this->getJson('/api/user/astrology/yearly-reports/' . $created['id'])->assertOk()->assertExactJson(['data' => $created]);
        $this->withExceptionHandling();
        Sanctum::actingAs($this->account('Different User'));
        $this->getJson('/api/user/astrology/yearly-reports/' . $created['id'])->assertNotFound();
        $this->getJson("$path/$id/pdf?language=en")->assertNotFound();
        $this->postJson("$path/$id/start")->assertNotFound();
        $this->getJson('/api/user/astrology/yearly-reports')->assertOk()->assertJsonPath('history', []);
    }

    public function test_marriage_match_reuses_only_the_signed_in_profile_and_is_private(): void
    {
        $user = $this->account('Match Owner');
        Sanctum::actingAs($user);
        Http::fake(['*/marriage-match' => Http::response(['north_indian' => [
            'overall_compatibility' => ['total_score' => 24, 'max_possible_score' => 36],
        ]])]);

        $payload = [
            'boy' => ['use_profile' => true, 'name' => 'Ignored input', 'user_id' => 500],
            'girl' => ['name' => 'Other Partner', 'date' => '1995-01-01', 'time' => '10:25', 'place' => 'Pune', 'latitude' => 18.52, 'longitude' => 73.86, 'timezone' => 5.5],
        ];
        $this->withoutExceptionHandling();
        $id = $this->postJson('/api/user/astrology/marriage-matches', $payload)->assertCreated()
            ->assertJsonPath('data.boy.name', 'Match Owner')->assertJsonPath('data.girl.name', 'Other Partner')->json('data.id');
        $this->postJson('/api/user/astrology/marriage-matches', $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseHas('marriage_matches', ['id' => $id, 'user_id' => $user->id, 'boy_user_id' => $user->id, 'girl_user_id' => null]);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['boy_birth_details']['date'] === '1994-01-01'
            && $request['girl_birth_details']['time'] === '10:25:00' && !isset($request['boy_birth_details']['name']));

        $this->withExceptionHandling();
        $url = "/api/user/astrology/marriage-matches/$id/pdf?language=en";
        $this->getJson($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Sanctum::actingAs($this->account('Different Match User'));
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/user/astrology/marriage-matches/' . $id)->assertNotFound();
    }

    public function test_hindi_can_be_added_to_a_saved_english_forecast_without_recalculating(): void
    {
        $user = $this->account('Returning Reader');
        Sanctum::actingAs($user);
        $english = [
            'overview' => 'Existing overview',
            'themes' => ['career' => 'Work', 'relationships' => 'Relationships', 'finances' => 'Planning', 'wellbeing' => 'Rest'],
            'months' => array_map(fn (int $month) => ['month' => $month, 'text' => "Month $month"], range(1, 12)),
        ];
        $hindi = [
            'overview' => 'सहेजा हुआ सारांश',
            'themes' => ['career' => 'काम', 'relationships' => 'रिश्ते', 'finances' => 'योजना', 'wellbeing' => 'विश्राम'],
            'months' => array_map(fn (int $month) => ['month' => $month, 'text' => "महीना $month"], range(1, 12)),
        ];
        $report = UserReport::create([
            'user_id' => $user->id, 'year' => now('Asia/Kolkata')->year - 1,
            'birth_snapshot' => ['name' => 'Returning Reader'], 'chart_snapshot' => [], 'transit_snapshots' => [], 'content' => $english,
        ]);
        $this->mock(OpenAiService::class)->shouldReceive('streamForecast')->once()->andReturnUsing(function ($messages) use ($english, $hindi) {
            $this->assertSame($english, json_decode($messages[1]['content'], true));
            return json_encode($hindi);
        });

        $path = '/api/user/astrology/yearly-reports';
        $this->postJson($path, ['year' => $report->year, 'language' => 'hi'])->assertAccepted()->assertJsonPath('data.id', $report->id);
        Queue::connection('yearly-forecasts')->pop()->fire();
        $this->getJson("$path/{$report->id}")->assertOk()->assertJsonPath('data.content', $english);
        $this->getJson("$path/{$report->id}?language=hi")->assertOk()->assertJsonPath('data.content', $hindi);
        $this->assertDatabaseCount('user_report', 1);
        Http::assertNothingSent();
    }

    public function test_manual_start_recovers_missing_and_expired_jobs_but_skips_active_work(): void
    {
        $user = $this->account('Interrupted forecast');
        Sanctum::actingAs($user);
        $content = [
            'overview' => 'Year overview',
            'themes' => ['career' => 'Work', 'relationships' => 'Relationships', 'finances' => 'Planning', 'wellbeing' => 'Rest'],
            'months' => array_map(fn ($month) => ['month' => $month, 'title' => "Month $month", 'text' => 'Reading', 'action' => 'Reflect', 'career'=>'Work','business'=>'Business','finances'=>'Budget','relationships'=>'Family','wellbeing'=>'Rest','opportunity'=>'Open','caution'=>'Review'], range(1, 12)),
            'remedies' => array_fill(0, 4, ['title' => 'Quiet time', 'practice' => 'Pause.', 'reason' => 'Reflection.']),
        ];
        $this->mock(OpenAiService::class)->shouldReceive('streamForecast')->twice()->andReturn(json_encode($content));
        $path = '/api/user/astrology/yearly-reports';
        foreach (['queued', 'writing'] as $index => $stage) {
            $report = UserReport::create([
                'user_id' => $user->id, 'year' => now()->year + $index,
                'birth_snapshot' => ['name' => 'Saved name'], 'chart_snapshot' => [],
                'transit_snapshots' => array_fill(0, 12, []), 'content' => [], 'forecast_stage' => $stage,
            ]);
            if ($stage === 'writing') {
                $queue = Queue::connection('yearly-forecasts');
                $queue->push(new \App\Jobs\GenerateYearlyForecast($report->id));
                $queue->pop();
                $this->postJson("$path/{$report->id}/start")->assertOk();
                $this->assertSame('writing', $report->fresh()->forecast_stage);
                $this->travel(9)->minutes();
            }
            $this->postJson("$path/{$report->id}/start")->assertAccepted();
            $this->assertSame('ready', $report->fresh()->forecast_stage);
            $this->assertDatabaseCount('yearly_forecast_jobs', 0);
        }
        Http::assertNothingSent();
    }

    public function test_guests_can_select_birthplaces_and_calculate_a_match(): void
    {
        $location = ['displayName' => 'Pune, India', 'latitude' => 18.52, 'longitude' => 73.86, 'timezone' => 5.5];
        Http::fake([
            '*/location/autocomplete*' => Http::response(['results' => [$location]]),
            '*/marriage-match' => Http::response(['north_indian' => [
                'overall_compatibility' => ['total_score' => 24, 'max_possible_score' => 36],
            ]]),
        ]);

        $this->getJson('/api/astrology/birth-locations?q=Pune')->assertOk()->assertJsonPath('data.0', $location);
        $this->postJson('/api/astrology/marriage-match', ['boy' => ['use_profile' => true], 'girl' => ['use_profile' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('boy.date');

        $birth = ['date' => '1995-01-01', 'time' => '10:25', 'place' => 'Pune, India', 'latitude' => 18.52, 'longitude' => 73.86, 'timezone' => 5.5];
        $this->postJson('/api/astrology/marriage-match', [
            'user_id' => 500,
            'boy' => $birth + ['name' => 'Guest One', 'user_id' => 500],
            'girl' => $birth + ['name' => 'Guest Two'],
        ])->assertOk()->assertJsonPath('data.id', null)->assertJsonPath('data.boy.name', 'Guest One')->assertJsonPath('data.girl.name', 'Guest Two');
        $partner = ['name'=>'Guest', 'details'=>[['Birthplace','Pune']], 'dosha'=>[['Sun',0],['Mars',0],['Saturn',3],['Rahu–Ketu',1],['Total',4]]];
        $summary = ['partners'=>[$partner,$partner], 'score'=>24,'maximum'=>36,'kootas'=>[['Varna','1 / 1','Full points']], 'porutham'=>[], 'additional'=>[]];
        $this->postJson('/api/astrology/marriage-match/pdf?language=hi', compact('summary'))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertDatabaseCount('marriage_matches', 0);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/marriage-match')
            && $request['boy_birth_details'] == ['date' => '1995-01-01', 'time' => '10:25:00', 'latitude' => 18.52, 'longitude' => 73.86, 'timezone' => 5.5, 'elevation' => 0]
            && !isset($request['girl_birth_details']['name']));

        $this->getJson('/api/user/astrology/marriage-matches')->assertUnauthorized();
    }

    public function test_forecast_progress_counts_complete_months_across_stream_chunks(): void
    {
        $json = json_encode(['months' => [
            ['month' => 1, 'text' => 'A "quoted" {phrase}.'],
            ['month' => 2, 'text' => 'Another reading.'],
        ]], JSON_THROW_ON_ERROR);
        $events = '';
        foreach (str_split($json, 3) as $part) {
            $event = ['id' => 'test', 'created' => 1, 'model' => 'test', 'object' => 'chat.completion.chunk',
                'choices' => [['index' => 0, 'delta' => ['content' => $part], 'finish_reason' => null]]];
            $events .= 'data: ' . json_encode($event) . "\n\n";
        }
        \OpenAI\Laravel\Facades\OpenAI::fake([new \OpenAI\Responses\StreamResponse(
            \OpenAI\Responses\Chat\CreateStreamedResponse::class,
            new \GuzzleHttp\Psr7\Response(200, [], $events . "data: [DONE]\n\n")
        )]);
        $counts = [];
        $actual = (new OpenAiService())->streamForecast([], function ($count) use (&$counts) { $counts[] = $count; });
        $this->assertSame($json, $actual);
        $this->assertSame([1, 2], $counts);
    }

    private function account(string $name): User
    {
        return User::create([
            'name' => $name,
            'type' => 'user',
            'role_id' => 3,
            'dob' => '1994-01-01',
            'birth_time' => '12:30:00',
            'birth_place' => ['displayName' => 'Delhi, India', 'latitude' => 28.61, 'longitude' => 77.21, 'timezone' => 5.5],
        ]);
    }
}
