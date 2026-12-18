<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateYearlyForecast;
use App\Models\MarriageMatch;
use App\Models\User;
use App\Models\UserAstrologyChart;
use App\Models\UserReport;
use App\Services\PersonalAstrologyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PersonalAstrologyController extends Controller
{
    public function __construct(private PersonalAstrologyService $astrology)
    {
    }

    public function locations(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        return response()->json(['data' => $this->astrology->locations($validated['q'])]);
    }

    public function matches(Request $request): JsonResponse
    {
        $user = $request->user();
        $history = MarriageMatch::where('user_id', $user->id)->latest('id')->paginate(10)->through(fn (MarriageMatch $match) => [
            'id' => $match->id,
            'boy_name' => $match->boy_birth['name'],
            'girl_name' => $match->girl_birth['name'],
            'score' => data_get($match->result, 'north_indian.overall_compatibility.total_score'),
            'created_at' => $match->created_at,
        ]);

        return response()->json([
            'history' => $history,
            'profile_ready' => $this->astrology->profile($user, $this->chart($user)) !== null,
        ]);
    }

    public function showMatch(Request $request, int $id): JsonResponse
    {
        $match = MarriageMatch::where('user_id', $request->user()->id)->findOrFail($id);

        return response()->json(['data' => $this->matchData($match)]);
    }

    public function createMatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'boy' => ['required', 'array'],
            'girl' => ['required', 'array'],
            'boy.use_profile' => ['sometimes', 'boolean'],
            'girl.use_profile' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $boyUsesProfile = (bool) data_get($validated, 'boy.use_profile');
        $girlUsesProfile = (bool) data_get($validated, 'girl.use_profile');

        if ($boyUsesProfile && $girlUsesProfile) {
            throw ValidationException::withMessages(['birth' => 'Use your saved profile for one partner and enter the other partner’s birth details.']);
        }

        $profile = ($boyUsesProfile || $girlUsesProfile) ? $this->astrology->profile($user, $this->chart($user)) : null;
        if (($boyUsesProfile || $girlUsesProfile) && $profile === null) {
            throw ValidationException::withMessages(['birth' => 'Complete your birth date, birth time and birthplace in your profile first.']);
        }

        $boy = $boyUsesProfile ? $profile : $this->validatedPartner($request->input('boy'), 'boy');
        $girl = $girlUsesProfile ? $profile : $this->validatedPartner($request->input('girl'), 'girl');
        $identity = [
            'user_id' => $user->id,
            'input_hash' => hash('sha256', json_encode([$boy, $girl, $boyUsesProfile, $girlUsesProfile], JSON_THROW_ON_ERROR)),
        ];

        $match = MarriageMatch::where($identity)->first() ?? Cache::lock('marriage-match:' . $user->id . ':' . $identity['input_hash'], 60)->get(
            fn () => MarriageMatch::where($identity)->first() ?? MarriageMatch::createOrFirst($identity, [
                'boy_user_id' => $boyUsesProfile ? $user->id : null,
                'girl_user_id' => $girlUsesProfile ? $user->id : null,
                'boy_birth' => $boy,
                'girl_birth' => $girl,
                'result' => $this->astrology->match($boy, $girl),
            ]),
        );
        abort_if($match === false, 409, 'This match is already being calculated. Please try again shortly.');

        return response()->json(['data' => $this->matchData($match)], $match->wasRecentlyCreated ? 201 : 200);
    }

    public function createGuestMatch(Request $request): JsonResponse
    {
        $request->validate(['boy' => ['required', 'array'], 'girl' => ['required', 'array']]);
        $boy = $this->validatedPartner($request->input('boy'), 'boy');
        $girl = $this->validatedPartner($request->input('girl'), 'girl');

        return response()->json(['data' => [
            'id' => null,
            'boy' => Arr::only($boy, ['name', 'date', 'time', 'place']),
            'girl' => Arr::only($girl, ['name', 'date', 'time', 'place']),
            'result' => $this->astrology->match($boy, $girl),
            'created_at' => now(),
        ]], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function reports(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = now('Asia/Kolkata');
        $history = UserReport::where('user_id', $user->id)->orderByDesc('year')->get(['id', 'year', 'created_at', 'forecast_stage', 'hindi_stage']);

        return response()->json([
            'history' => $history,
            'available_years' => [$now->year, $now->year + 1],
            'default_year' => $now->month === 12 ? $now->year + 1 : $now->year,
            'profile_ready' => $this->astrology->profile($user, $this->chart($user)) !== null,
        ]);
    }

    public function showReport(Request $request, int $id): JsonResponse
    {
        $options = $request->validate(['language' => ['sometimes', 'in:en,hi']]);
        $report = UserReport::where('user_id', $request->user()->id)->findOrFail($id);

        $data = $this->reportData($report, $options['language'] ?? 'en');
        if ($request->boolean('compact')) unset($data['content'], $data['transits'], $data['chart']);
        return response()->json(['data' => $data], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function createReport(Request $request): JsonResponse
    {
        $options = $request->validate(['year' => ['sometimes', 'integer', 'between:1800,2100'], 'language' => ['sometimes', 'in:en,hi']]);
        $user = $request->user();
        $currentYear = now('Asia/Kolkata')->year;
        $year = (int) ($options['year'] ?? $currentYear);
        $language = $options['language'] ?? 'en';
        $identity = ['user_id' => $user->id, 'year' => $year];

        $report = DB::transaction(function () use ($user, $currentYear, $year, $language, $identity) {
            $report = UserReport::where($identity)->lockForUpdate()->first();
            if (!$report) {
                if (!in_array($year, [$currentYear, $currentYear + 1], true)) {
                    throw ValidationException::withMessages(['year' => 'Choose the current year or next year.']);
                }

                $chart = $this->chart($user);
                $birth = $this->astrology->profile($user, $chart);
                if ($birth === null) {
                    throw ValidationException::withMessages(['birth' => 'Complete your birth date, birth time and birthplace in your profile first.']);
                }

                $report = UserReport::create($identity + [
                    'birth_snapshot' => $birth,
                    'chart_snapshot' => array_filter([
                        'ascendant' => $chart?->ascendant,
                        'moon_sign' => $chart?->moon_rashi,
                        'sun_sign' => $chart?->sun_sign,
                        'nakshatra' => $chart?->nakshatra_name,
                        'nakshatra_pada' => $chart?->nakshatra_pada,
                        'nakshatra_lord' => $chart?->nakshatra_lord,
                    ]),
                    'transit_snapshots' => [],
                    'content' => [],
                ]);
            }

            $startForecast = !$report->content && !in_array($report->forecast_stage, UserReport::ACTIVE_STAGES, true);
            $queueHindi = $language === 'hi' && !$report->content_hi && !in_array($report->hindi_stage, UserReport::ACTIVE_STAGES, true);
            if ($startForecast) {
                $report->forecast_stage = 'queued';
            }
            if ($queueHindi) {
                $report->hindi_stage = 'queued';
            }
            if ($report->isDirty()) {
                $report->save();
            }
            if ($startForecast || ($queueHindi && $report->content)) {
                Bus::dispatch(new GenerateYearlyForecast($report->id));
            }

            return $report;
        }, 3);
        $data = $this->reportData($report, $language);

        return response()->json(['data' => $data], $data['content'] ? 200 : 202, ['Cache-Control' => 'private, no-store']);
    }

    public function startReport(Request $request, int $id): JsonResponse
    {
        $queue = "yearly-forecast-$id";
        $start = DB::transaction(function () use ($request, $id, $queue) {
            $report = UserReport::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            $stage = $report->content ? 'hindi_stage' : 'forecast_stage';
            if (!in_array($report->$stage, UserReport::ACTIVE_STAGES, true)) {
                return false;
            }

            $connection = 'yearly-forecasts';
            $cutoff = now()->subSeconds(config('queue.connections.yearly-forecasts.retry_after'));
            if ($report->$stage !== 'queued' && $report->updated_at->gt($cutoff)) {
                return false;
            }

            // Match legacy shared jobs as well as a prior manual start for this report.
            $job = new GenerateYearlyForecast($id);
            $jobs = DB::table(config('queue.connections.yearly-forecasts.table'));
            $existing = (clone $jobs)->where(function ($query) use ($queue, $connection, $job) {
                $query->where('queue', $queue)->orWhere(function ($shared) use ($connection, $job) {
                    $shared->where('queue', $connection)->where('payload->data->command', serialize($job));
                });
            })->lockForUpdate()->first(['id', 'reserved_at']);
            if ($existing && $existing->reserved_at > $cutoff->timestamp) {
                return false;
            }
            if ($report->$stage !== 'queued') {
                $report->update([$stage => 'queued']);
            }
            if ($existing) {
                $jobs->where('id', $existing->id)->update(['queue' => $queue, 'reserved_at' => null, 'attempts' => 0]);
            } else {
                Queue::connection($connection)->pushOn($queue, $job);
            }
            return true;
        }, 3);

        if ($start) {
            app()->terminating(static function () use ($queue): void {
                ignore_user_abort(true);
                if (function_exists('set_time_limit')) {
                    set_time_limit(420);
                }
                app('queue.worker')->runNextJob('yearly-forecasts', $queue, new WorkerOptions(sleep: 0, timeout: 420));
            });
        }
        return response()->json(['data' => ['id' => $id]], $start ? 202 : 200, ['Cache-Control' => 'private, no-store']);
    }

    private function chart(User $user): ?UserAstrologyChart
    {
        return $user->astrologyChart()->first([
            'id', 'place', 'latitude', 'longitude', 'timezone', 'ascendant', 'moon_rashi',
            'sun_sign', 'nakshatra_name', 'nakshatra_pada', 'nakshatra_lord',
        ]);
    }

    private function validatedPartner(array $input, string $partner): array
    {
        $rules = [];
        foreach ($this->astrology->birthRules() as $field => $rule) {
            $rules["$partner.$field"] = $rule;
        }

        return $this->astrology->normalizeBirth(Validator::make([$partner => $input], $rules)->validate()[$partner]);
    }

    private function matchData(MarriageMatch $match): array
    {
        return [
            'id' => $match->id,
            'boy' => Arr::only($match->boy_birth, ['name', 'date', 'time', 'place']),
            'girl' => Arr::only($match->girl_birth, ['name', 'date', 'time', 'place']),
            'result' => $match->result,
            'created_at' => $match->created_at,
        ];
    }

    private function reportData(UserReport $report, string $language): array
    {
        $content = $language === 'hi' ? $report->content_hi : $report->content;
        $forecastStage = $report->content ? 'ready' : $report->forecast_stage;
        $stage = $language === 'hi' && $forecastStage === 'ready' ? $report->hindi_stage : $forecastStage;

        return [
            'id' => $report->id,
            'year' => $report->year,
            'birth' => Arr::only($report->birth_snapshot, ['name', 'date', 'time', 'place']),
            'chart' => $report->chart_snapshot,
            'content' => $content ?: null,
            'language' => $language,
            'stage' => $content ? 'ready' : ($stage ?? 'available'),
            'stage_updated_at' => $report->updated_at,
            'completed_months' => !$content && in_array($stage, ['writing', 'translating'], true)
                ? (int) Cache::get(GenerateYearlyForecast::progressKey($report->id, $stage), 0) : 0,
            'languages' => array_values(array_filter([$report->content ? 'en' : null, $report->content_hi ? 'hi' : null])),
            'transits' => $content ? $report->transit_snapshots : [],
            'created_at' => $report->created_at,
        ];
    }
}
