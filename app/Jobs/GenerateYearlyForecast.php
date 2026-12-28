<?php

namespace App\Jobs;

use App\Models\UserReport;
use App\Services\PersonalAstrologyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateYearlyForecast implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 420;
    public bool $failOnTimeout = true;

    public function __construct(public int $reportId)
    {
        $this->onConnection('yearly-forecasts')->onQueue('yearly-forecasts');
    }

    public function handle(PersonalAstrologyService $astrology): void
    {
        $report = UserReport::find($this->reportId);
        if (!$report) {
            return;
        }

        Log::info('Yearly forecast job started', ['report_id' => $report->id, 'pid' => getmypid(),
            'year' => $report->year, 'stage' => $report->forecast_stage, 'hindi_stage' => $report->hindi_stage]);
        if (!$report->content && UserReport::whereKey($report->id)->where('forecast_stage', 'queued')->update(['forecast_stage' => 'transits'])) {
            $progress = $this->trackMonths('writing');
            if (count($report->transit_snapshots) === 12) {
                $report->update(['forecast_stage' => 'writing']);
                $content = $astrology->writeForecast($report->year, $report->chart_snapshot, $report->transit_snapshots, $progress);
            } else {
                $forecast = $astrology->yearly($report->birth_snapshot, $report->chart_snapshot, $report->year, function (array $chart, array $transits) use ($report): void {
                    $report->update(['chart_snapshot' => $chart, 'transit_snapshots' => $transits, 'forecast_stage' => 'writing']);
                }, $progress);
                $content = $forecast['content'];
            }

            $report->update(['content' => $content, 'forecast_stage' => 'ready']);
        }

        $report = UserReport::find($this->reportId);
        if ($report && $report->content && !$report->content_hi
            && UserReport::whereKey($report->id)->where('hindi_stage', 'queued')->update(['hindi_stage' => 'translating'])) {
            $report->update(['content_hi' => $astrology->translateForecast($report->content, $this->trackMonths('translating')), 'hindi_stage' => 'ready']);
        }
    }

    public static function progressKey(int $id, string $stage): string
    {
        return "yearly-forecast:$id:$stage:months";
    }

    private function trackMonths(string $stage): callable
    {
        $key = self::progressKey($this->reportId, $stage);
        Cache::forget($key);
        return static fn (int $months) => Cache::put($key, $months, now()->addMinutes(15));
    }

    public function failed(?Throwable $exception): void
    {
        $report = UserReport::find($this->reportId);
        if (!$report) {
            return;
        }

        $stage = $report->content ? $report->hindi_stage : $report->forecast_stage;
        if (!$report->content && in_array($report->forecast_stage, UserReport::ACTIVE_STAGES, true)) {
            $report->forecast_stage = 'failed';
        }
        if (!$report->content_hi && in_array($report->hindi_stage, UserReport::ACTIVE_STAGES, true)) {
            $report->hindi_stage = 'failed';
        }
        $report->save();
        Log::warning('Yearly forecast job failed', ['report_id' => $report->id, 'stage' => $stage]
            + ($exception ? \App\Services\ReportAiDiagnostics::failure($exception) : []));
    }
}
