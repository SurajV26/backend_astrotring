<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAstrologyChart;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PersonalAstrologyService
{
    public const BIRTH_FIELDS = ['date', 'time', 'latitude', 'longitude', 'timezone', 'elevation'];

    public function profile(User $user, ?UserAstrologyChart $chart): ?array
    {
        $place = is_array($user->birth_place) ? $user->birth_place : [];
        $birth = [
            'name' => $user->name,
            'date' => $user->dob?->format('Y-m-d'),
            'time' => $user->birth_time,
            'place' => $place['displayName'] ?? $place['place'] ?? $chart?->place,
            'latitude' => $place['latitude'] ?? $chart?->latitude,
            'longitude' => $place['longitude'] ?? $chart?->longitude,
            'timezone' => $place['timezone'] ?? $chart?->timezone,
            'elevation' => $place['elevation'] ?? null,
        ];

        if ($chart && in_array(null, Arr::only($birth, ['date', 'time', 'place', 'latitude', 'longitude', 'timezone']), true)) {
            $raw = $chart->newQuery()->whereKey($chart->id)->first(['raw_data'])?->raw_data;
            foreach (['date', 'time', 'place', 'latitude', 'longitude', 'timezone', 'elevation'] as $field) {
                $birth[$field] ??= data_get($raw, "birth_details.$field");
            }
        }

        $validator = Validator::make($birth, $this->birthRules());

        return $validator->fails() ? null : $this->normalizeBirth($validator->validated());
    }

    public function birthRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1800-01-01', 'before_or_equal:today'],
            'time' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/'],
            'place' => ['required', 'string', 'max:250'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'numeric', 'between:-12,14'],
            'elevation' => ['nullable', 'numeric', 'between:-500,9000'],
        ];
    }

    public function normalizeBirth(array $birth): array
    {
        return [
            'name' => trim($birth['name']),
            'date' => $birth['date'],
            'time' => strlen($birth['time']) === 5 ? $birth['time'] . ':00' : $birth['time'],
            'place' => trim($birth['place']),
            'latitude' => (float) $birth['latitude'],
            'longitude' => (float) $birth['longitude'],
            'timezone' => (float) $birth['timezone'],
            'elevation' => (float) ($birth['elevation'] ?? 0),
        ];
    }

    public function locations(string $query): array
    {
        $response = $this->request('GET', '/location/autocomplete', ['q' => $query, 'limit' => 8]);

        return $response['results'] ?? [];
    }

    public function match(array $boy, array $girl): array
    {
        $result = $this->request('POST', '/marriage-match', [
            'boy_birth_details' => Arr::only($boy, self::BIRTH_FIELDS),
            'girl_birth_details' => Arr::only($girl, self::BIRTH_FIELDS),
        ]);

        abort_unless(is_numeric(data_get($result, 'north_indian.overall_compatibility.total_score')), 502, 'The matching service returned an incomplete result.');

        return Arr::only($result, ['boy', 'girl', 'north_indian', 'south_indian', 'boy_dosha_data', 'girl_dosha_data', 'beeja_rasi', 'kshetra_rasi', 'engine_revision']);
    }

    public function yearly(array $birth, array $chart, int $year, callable $startWriting, callable $progress): array
    {
        $birthInput = Arr::only($birth, self::BIRTH_FIELDS);
        $baseUrl = $this->baseUrl();

        $dates = [];
        $end = new \DateTimeImmutable("$year-12-31");
        for ($start = new \DateTimeImmutable("$year-01-01"); $start <= $end; $start = $start->modify('+60 days')) {
            $dates[] = ['from_date' => $start->format('Y-m-d'), 'to_date' => min($end, $start->modify('+59 days'))->format('Y-m-d')];
        }
        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (array $range) => $pool->acceptJson()->connectTimeout(6)->timeout(45)
                    ->post($baseUrl . '/gochara/range', $birthInput + $range),
                $dates,
            ));
        } catch (ConnectionException) {
            abort(503, 'The transit service is temporarily unavailable. Please try again.');
        }

        $snapshots = [];
        $previous = [];
        $expected = new \DateTimeImmutable("$year-01-01");
        foreach ($responses as $response) {
            abort_unless($response instanceof Response, 503, 'The transit service is temporarily unavailable.');
            $range = $this->responseData($response)['gochara_range'] ?? [];
            $natal = $range['natal_ref'] ?? $natal ?? [];
            foreach ($range['days'] ?? [] as $day) {
                abort_unless(($day['date'] ?? null) === $expected->format('Y-m-d') && !empty($day['planets']), 502, 'Incomplete daily transit coverage.');
                $month = (int) $expected->format('n');
                $snapshots[$month] ??= ['month' => $month, 'events' => [], 'moon_windows' => []];
                $planets = [];
                foreach ($day['planets'] as $planet) {
                    $name = $planet['planet'];
                    if ($name === 'Moon') {
                        if (($planet['house_from_moon'] ?? null) == 8) {
                            $snapshots[$month]['moon_windows'][] = $day['date'];
                        }
                        continue;
                    }
                    if (!in_array($name, ['Sun','Mars','Mercury','Jupiter','Venus','Saturn','Rahu','Ketu'], true)) {
                        continue;
                    }
                    $current = Arr::only($planet, ['planet','sign','house_from_moon','house_from_lagna','retrograde']);
                    $current['effective_favourable'] = data_get($planet, 'gochara.effective_favourable');
                    $planets[] = $current;
                    $prior = $previous[$name] ?? null;
                    if ($prior && ($prior['sign'] !== $current['sign'] || ($prior['retrograde'] ?? false) !== ($current['retrograde'] ?? false))) {
                        $snapshots[$month]['events'][] = ['date' => $day['date'], 'from' => $prior['sign']] + $current;
                    }
                    $previous[$name] = $current;
                }
                abort_if(!$planets, 502, 'Missing transit planets.');
                if ($expected->format('d') === '15') {
                    $snapshots[$month] += ['date' => $day['date'], 'planets' => $planets,
                        'panchanga' => Arr::only($day['panchanga'] ?? [], ['vara','paksha','tithi','nakshatra','yoga'])];
                }
                $expected = $expected->modify('+1 day');
            }
        }
        abort_unless($expected == $end->modify('+1 day'), 502, 'Incomplete annual transit coverage.');
        $snapshots = array_values($snapshots);

        $chartSnapshot = $chart + array_filter([
            'ascendant' => $natal['lagna_sign'] ?? null,
            'moon_sign' => $natal['moon_sign'] ?? null,
            'nakshatra' => $natal['moon_nakshatra'] ?? null,
        ]);

        $startWriting($chartSnapshot, $snapshots);

        return [
            'birth_snapshot' => $birth,
            'chart_snapshot' => $chartSnapshot,
            'transit_snapshots' => $snapshots,
            'content' => $this->writeForecast($year, $chartSnapshot, $snapshots, $progress),
        ];
    }

    public function writeForecast(int $year, array $chart, array $snapshots, callable $progress): array
    {
        $system = <<<'PROMPT'
        Write a personalized Vedic yearly forecast in plain English as JSON only. Use only the supplied natal chart and transits. Distinguish traditional interpretations from facts. No guarantees, invented scores, dashas, diagnostic claims, financial instructions or paid rituals. Each monthly date is a mid-month snapshot. Events are first observed daily sign or direction changes, not exact times. moon_windows are dates the Moon was observed eighth from natal Moon. Never invent dates or promise auspicious outcomes.
        Return overview (130 words explaining the natal pattern and arc of the year), themes (career, relationships, finances, wellbeing, each 140 words comparing specific periods), months (12 objects in order), remedies (four objects with title, practice and chart-specific reason). Each month must contain integer month, short title, text (35 words connecting two named planets and natal houses), career, business, finances, relationships, wellbeing, opportunity, caution (each a distinct 18–26 word sentence with a practical example), action (one low-risk traditional remedy with its reason). Tie opportunities and cautions to supplied dates when present. Avoid repeated generic advice. All values except month are strings within each month.
        PROMPT;

        return $this->forecastJson($system, ['year' => $year, 'chart' => $chart, 'transits' => $snapshots], true, true, $progress);
    }

    public function translateForecast(array $source, callable $progress): array
    {
        $system = <<<'PROMPT'
Translate the values of this saved English Vedic forecast into natural Hindi written in Devanagari. Preserve every existing fact, nuance, remedy, number, month identifier and section. Keep all keys and arrays exactly the same. Do not add, remove, summarize or recalculate anything. Translate all prose and titles into Hindi. Return only valid JSON, without Markdown.
PROMPT;

        $content = $this->forecastJson($system, $source, isset($source['months'][0]['title']), isset($source['remedies']), $progress);
        $strings = [];
        array_walk_recursive($content, static function ($value, $key) use (&$strings) {
            if ($key !== 'month' && is_string($value)) {
                $strings[] = $value;
            }
        });
        foreach ($strings as $value) {
            abort_unless(preg_match('/\p{Devanagari}/u', $value) === 1, 502, 'The Hindi translation was incomplete. Please try again.');
        }

        return $content;
    }

    private function forecastJson(string $system, array $input, bool $detailed, bool $remedies, callable $progress): array
    {
        try {
            $result = app(OpenAiService::class)->streamForecast([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            ], $progress);
        } catch (\Throwable $exception) {
            Log::warning('Yearly forecast text generation failed', ReportAiDiagnostics::failure($exception));
            abort(503, 'Forecast writing is temporarily unavailable. Please try again.');
        }

        $result = preg_replace('/\A```(?:json)?\s*|\s*```\z/i', '', trim($result));
        $data = json_decode($result, true);
        $sectionSize = $detailed ? 'max:1800' : 'max:6500';
        $monthSize = $detailed ? 'max:2100' : 'max:5500';
        $rules = [
            'overview' => ['required', 'string', $sectionSize],
            'themes' => ['required', 'array:career,relationships,finances,wellbeing'],
            'themes.*' => ['required', 'string', $sectionSize],
            'themes.career' => ['required'],
            'themes.relationships' => ['required'],
            'themes.finances' => ['required'],
            'themes.wellbeing' => ['required'],
            'months' => ['required', 'array', 'size:12'],
            'months.*' => ['required', $detailed ? 'array:month,title,text,action,career,business,finances,relationships,wellbeing,opportunity,caution' : 'array:month,text'],
            'months.*.month' => ['required', 'integer', 'between:1,12', 'distinct'],
            'months.*.text' => ['required', 'string', $monthSize],
        ];
        if ($detailed) {
            $rules['months.*.title'] = ['required', 'string', 'max:100'];
            $rules['months.*.action'] = ['required', 'string', 'max:300'];
        }
        if ($remedies) {
            $rules['remedies'] = ['required', 'array', 'size:4'];
            $rules['remedies.*'] = ['required', 'array:title,practice,reason'];
            $rules['remedies.*.title'] = ['required', 'string', 'max:100'];
            $rules['remedies.*.practice'] = ['required', 'string', 'max:550'];
            $rules['remedies.*.reason'] = ['required', 'string', 'max:450'];
        }
        if (isset($input['transits'][0]['events']) || isset($input['months'][0]['career'])) {
            foreach (['career', 'business', 'finances', 'relationships', 'wellbeing', 'opportunity', 'caution'] as $section) {
                $rules["months.*.$section"] = ['required', 'string', 'max:480'];
            }
        }
        $validator = Validator::make(is_array($data) ? $data : [], $rules);
        if ($validator->fails()) {
            Log::warning('Yearly forecast validation failed', ['pid' => getmypid(), 'bytes' => strlen($result),
                'months' => is_array($data['months'] ?? null) ? count($data['months']) : null,
                'invalid_fields' => count($validator->failed())]);
        }
        abort_if($validator->fails(), 502, 'The forecast was incomplete and was not saved. Please try again.');

        $content = $validator->validated();
        $content['months'] = collect($content['months'])->sortBy('month')->values()->all();

        return $content;
    }

    private function request(string $method, string $path, array $input): array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(20)->send($method, $this->baseUrl() . $path, [
                $method === 'GET' ? 'query' : 'json' => $input,
            ]);
        } catch (ConnectionException) {
            abort(503, 'The astrology service is temporarily unavailable. Please try again.');
        }

        return $this->responseData($response);
    }

    private function responseData(Response $response): array
    {
        if (in_array($response->status(), [400, 422], true)) {
            throw ValidationException::withMessages(['birth' => 'The astrology service could not calculate these birth details. Check the date, time and birthplace.']);
        }

        abort_if($response->status() === 429, 503, 'The astrology service is busy. Please try again shortly.');
        abort_unless($response->successful() && is_array($response->json()), 502, 'The astrology service returned an invalid response.');

        return $response->json();
    }

    private function baseUrl(): string
    {
        return rtrim(config('services.jhora.base_url'), '/');
    }
}
