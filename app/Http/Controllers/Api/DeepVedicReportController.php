<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeepVedicReport;
use App\Services\PersonalAstrologyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Services\ReportAiDiagnostics;

class DeepVedicReportController extends Controller
{
    private const TOPICS = [
        'career-mastery' => ['Career Mastery & Dasamsa Reading', ['d1_chart', 'd10_chart', 'chara_karakas', 'planet_strength', 'shadbala', 'bhava_bala', 'yogas']],
        'business-aptitude' => ['Business & Entrepreneurial Aptitude', ['d1_chart', 'd10_chart', 'd2_chart', 'chara_karakas', 'planet_strength', 'yogas']],
        'job-or-business' => ['Corporate Job vs Independent Business', ['d1_chart', 'd10_chart', 'bhava_bala', 'chara_karakas', 'planet_strength']],
        'government-career' => ['Civil Services & Government Career', ['d1_chart', 'd10_chart', 'planet_strength', 'shadbala', 'yogas']],
        'marriage-destiny' => ['Marriage & Navamsa Destiny', ['d1_chart', 'd9_chart', 'chara_karakas', 'doshas', 'yogas']],
        'romantic-blueprint' => ['Romantic Blueprint & Love Style', ['d1_chart', 'd9_chart', 'planet_strength', 'chara_karakas']],
        'ideal-partner' => ['Ideal Life Partner & Soulmate Karaka', ['d1_chart', 'd9_chart', 'chara_karakas', 'planet_strength']],
        'spousal-bond' => ['Spousal Bond & Mutual Growth', ['d1_chart', 'd9_chart', 'chara_karakas', 'yogas']],
        'wealth-creation' => ['Wealth Creation & Liquid Assets', ['d1_chart', 'd2_chart', 'bhava_bala', 'planet_strength', 'yogas']],
        'dhana-yogas' => ['Dhana Yogas & Prosperity Potential', ['d1_chart', 'd2_chart', 'yogas', 'planet_strength', 'bhava_bala']],
        'personal-growth' => ['Personality & Intellectual Growth', ['d1_chart', 'd9_chart', 'd24_chart', 'planet_strength', 'chara_karakas']],
    ];

    public function index(Request $request): JsonResponse
    {
        $reports = DeepVedicReport::where('user_id', $request->user()->id)
            ->get(['id', 'slug', 'title', 'status', 'hindi_status', 'created_at', 'updated_at']);
        return $this->json(['reports' => $reports]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $columns = $request->boolean('compact')
            ? ['id', 'slug', 'title', 'status', 'hindi_status', 'error', 'updated_at']
            : ['*'];
        $report = DeepVedicReport::where('user_id', $request->user()->id)->findOrFail($id, $columns);
        return $this->json(['data' => $report]);
    }

    public function create(Request $request, PersonalAstrologyService $astrology): JsonResponse
    {
        $slug = $request->validate(['slug' => ['required', 'string', 'in:' . implode(',', array_keys(self::TOPICS))]])['slug'];
        $user = $request->user();
        $existing = DeepVedicReport::where('user_id', $user->id)->where('slug', $slug)->first();
        if ($existing && $existing->status === 'ready') return $this->json(['data' => $existing]);

        $report = DB::transaction(function () use ($user, $slug, $existing, $astrology) {
            $current = DeepVedicReport::where('user_id', $user->id)->where('slug', $slug)->lockForUpdate()->first();
            if ($current && $current->status === 'processing' && $current->updated_at->gt(now()->subMinutes(8))) return $current;

            $chart = $user->astrologyChart()->first();
            $birth = $astrology->profile($user, $chart);
            if (!$birth || !$chart) {
                throw ValidationException::withMessages(['birth' => 'Complete your birth details and generate your birth chart first.']);
            }
            $snapshot = [
                'ascendant' => $chart->ascendant, 'sun_sign' => $chart->sun_sign,
                'moon_sign' => $chart->moon_rashi, 'nakshatra' => $chart->nakshatra_name,
                'nakshatra_pada' => $chart->nakshatra_pada, 'nakshatra_lord' => $chart->nakshatra_lord,
            ];
            foreach (self::TOPICS[$slug][1] as $field) {
                $value = $chart->$field;
                if (is_array($value)) $snapshot[$field] = array_slice($value, 0, 12, true);
            }
            // The saved raw response is large. Only the birth block is needed here;
            // the relevant interpreted chart fields above already came from that response.
            if ($current) {
                $current->update(['birth_snapshot' => $birth, 'chart_snapshot' => $snapshot,
                    'status' => 'processing', 'error' => null, 'content' => null]);
                return $current;
            }
            return DeepVedicReport::create(['user_id' => $user->id, 'slug' => $slug,
                'title' => self::TOPICS[$slug][0], 'birth_snapshot' => $birth,
                'chart_snapshot' => $snapshot, 'status' => 'processing']);
        }, 3);

        if ($report->status === 'processing' && (!$existing || $existing->status !== 'processing' || $existing->updated_at->lt(now()->subMinutes(8)))) {
            $id = $report->id;
            app()->terminating(function () use ($id): void {
                ignore_user_abort(true);
                if (function_exists('set_time_limit')) set_time_limit(300);
                $this->generate($id);
            });
        }
        return $this->json(['data' => $report], 202);
    }

    public function translate(Request $request, int $id): JsonResponse
    {
        $report = DB::transaction(function () use ($request, $id) {
            $report = DeepVedicReport::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            if ($report->status !== 'ready') {
                throw ValidationException::withMessages(['report' => 'Please wait until your report is ready.']);
            }
            if ($report->content_hi || ($report->hindi_status === 'processing' && $report->updated_at->gt(now()->subMinutes(8)))) {
                return [$report, false];
            }
            $report->update(['hindi_status' => 'processing']);
            return [$report, true];
        }, 3);
        [$item, $start] = $report;
        if ($start) {
            app()->terminating(function () use ($id): void {
                ignore_user_abort(true);
                if (function_exists('set_time_limit')) set_time_limit(300);
                $this->translateReport($id);
            });
        }
        return $this->json(['data' => $item], $item->content_hi ? 200 : 202);
    }

    private function translateReport(int $id): void
    {
        $report = DeepVedicReport::find($id);
        if (!$report || $report->hindi_status !== 'processing' || !$report->content || $report->content_hi) return;
        $stage = 'request';
        try {
            $response = ReportAiDiagnostics::chat('deep_hi', $id)->create([
                'model' => 'gpt-4.1-mini',
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Translate this Vedic astrology report to clear, natural Hindi in Devanagari. Return only JSON with exactly the same chapters array, order and keys: title, evidence, reading, guidance. Translate every sentence faithfully, including cautions and uncertainty. Do not add or remove predictions, chart facts or remedies. Preserve names and numbers.'],
                    ['role' => 'user', 'content' => json_encode($report->content, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
                ],
            ]);
            $stage = 'validate';
            $content = json_decode($response->choices[0]->message->content ?? '', true);
            if (!is_array($content) || count($content['chapters'] ?? []) !== 10) {
                throw new \RuntimeException('Incomplete Hindi translation');
            }
            foreach ($content['chapters'] as $chapter) {
                if (empty($chapter['title']) || empty($chapter['reading']) || !is_array($chapter['evidence'] ?? null) || !is_array($chapter['guidance'] ?? null)) {
                    throw new \RuntimeException('Incomplete translated chapter');
                }
            }
            $stage = 'save';
            $report->update(['content_hi' => $content, 'hindi_status' => 'ready']);
        } catch (\Throwable $error) {
            Log::error('Deep Vedic Hindi translation failed', ['report_id' => $id, 'stage' => $stage] + ReportAiDiagnostics::failure($error));
            $report->update(['hindi_status' => 'failed']);
        }
    }

    private function generate(int $id): void
    {
        $report = DeepVedicReport::find($id);
        if (!$report || $report->status !== 'processing') return;
        try {
            $stage = 'request';
            $chart = $report->chart_snapshot;
            $chapters = [
                'Chart foundations', 'Relevant houses and their lords', 'Key planets and strength',
                'Divisional chart insights', 'Yogas and supporting factors', 'Strengths to build on',
                'Challenges and cautions', 'Practical choices', 'Relationships and wellbeing',
                'Personalized Vedic remedies',
            ];
            $messages = [
                ['role' => 'system', 'content' => 'You are a careful Vedic astrology writer. Return only valid JSON with a chapters array of exactly 10 objects, in the specified order. Each object has title, evidence (array of 2-4 concise strings grounded in supplied data), reading (two substantial plain-English paragraphs, about 140-170 words total), and guidance (2-3 concrete, gentle suggestions). Explain jargon simply. State when a specific placement or strength is unavailable. Do not invent planetary positions, dashas, dates, remedies that require missing calculations, wealth guarantees, medical claims, or a spouse\'s chart. Treat this as reflective guidance, not certainty.'],
                ['role' => 'user', 'content' => json_encode([
                    'topic' => $report->title, 'chapters' => $chapters,
                    'birth' => $report->birth_snapshot,
                    'chart' => $chart,
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
            ];
            $response = ReportAiDiagnostics::chat('deep_en', $id)->create([
                'model' => 'gpt-4.1-mini', 'messages' => $messages,
                'response_format' => ['type' => 'json_object'],
            ]);
            $stage = 'validate';
            $raw = $response->choices[0]->message->content ?? '';
            $content = json_decode($raw, true);
            if (!is_array($content) || count($content['chapters'] ?? []) !== 10) {
                throw new \RuntimeException('Incomplete report response');
            }
            foreach ($content['chapters'] as $chapter) {
                if (empty($chapter['title']) || empty($chapter['reading']) || !is_array($chapter['evidence'] ?? null) || !is_array($chapter['guidance'] ?? null)) {
                    throw new \RuntimeException('Incomplete report chapter');
                }
            }
            $stage = 'save';
            $report->update(['content' => $content, 'status' => 'ready', 'error' => null]);
        } catch (\Throwable $error) {
            Log::error('Deep Vedic report generation failed', ['report_id' => $id, 'stage' => $stage] + ReportAiDiagnostics::failure($error));
            $report->update(['status' => 'failed', 'error' => 'Report preparation was interrupted. Please try again.']);
        }
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
