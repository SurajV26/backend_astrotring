<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\PhpExecutableFinder;

final class PdfWorker
{
    public function run(array $input): string
    {
        $input['fonts'] = config('reports.fonts', ['en' => 'dejavusans', 'hi' => 'freeserif']);
        // One host-wide limit across guest and signed-in exports. Locks contain no report data.
        for ($slot = 0; $slot < config('reports.pdf_workers', 2); $slot++) {
            $lock = Cache::lock('reports:pdf:slot:'.$slot, 120);
            if (!$lock->get()) continue;
            try {
                $php = config('reports.php_cli');
                if ($php === null && function_exists('proc_open')) {
                    $php = (new PhpExecutableFinder())->find(false);
                }
                $pdf = $php && function_exists('proc_open') && function_exists('is_executable') && is_executable($php)
                    ? $this->child($php, $input)
                    : (new ReportRenderer)->render($input);
                if (!str_starts_with($pdf, '%PDF-') || !str_ends_with(rtrim($pdf), '%%EOF')) {
                    throw new \RuntimeException('Invalid PDF output');
                }
                return $pdf;
            } finally {
                $lock->release();
            }
        }
        abort(503, 'All report workers are busy. Please retry shortly.', ['Retry-After' => '3']);
    }

    private function child(string $php, array $input): string
    {
        // Anonymous pipes only. No file, queue payload or PDF cache to manage.
        $process = proc_open([$php, '-d', 'display_errors=stderr', '-d', 'max_execution_time=60',
            base_path('bootstrap/report-worker.php')],
            [['pipe','r'], ['pipe','w'], ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'a']],
            $pipes, base_path(), null, ['bypass_shell'=>true]);
        if (!is_resource($process)) return (new ReportRenderer)->render($input);
        try {
            $payload = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            for ($offset = 0; $offset < strlen($payload); $offset += $written) {
                $written = fwrite($pipes[0], substr($payload, $offset, 16384));
                if (!$written) throw new \RuntimeException('PDF input interrupted');
            }
            fclose($pipes[0]);
            $pdf = stream_get_contents($pipes[1]);
        } finally {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            $exit = proc_close($process);
        }
        if ($exit !== 0 || !$pdf) throw new \RuntimeException('PDF worker failed with exit code '.$exit);
        return $pdf;
    }
}
