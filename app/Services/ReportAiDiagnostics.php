<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\TransferStats;
use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;

final class ReportAiDiagnostics
{
    // Capture metadata before the SDK parses the response. Never read the stream here.
    public static function chat(string $operation, ?int $reportId = null)
    {
        $client = OpenAI::getFacadeRoot();
        if (!$client instanceof \OpenAI\Client) {
            return $client->chat();
        }

        $context = ['operation' => $operation, 'report_id' => $reportId, 'pid' => getmypid()];
        $http = new Client([
            'timeout' => config('openai.request_timeout', 120),
            'on_stats' => static function (TransferStats $stats) use ($context) {
                $response = $stats->getResponse();
                $type = strtolower(trim(explode(';', $response?->getHeaderLine('Content-Type') ?? '')[0]));
                $id = $response?->getHeaderLine('x-request-id') ?? '';
                $status = $response?->getStatusCode();
                $expected = str_starts_with($context['operation'], 'yearly') ? 'text/event-stream' : 'application/json';
                $level = $status === 200 && $type === $expected ? 'info' : 'warning';
                Log::log($level, 'REPORT_AI_HTTP', $context + [
                    'status' => $status,
                    'content_type' => preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D', $type) ? $type : 'unknown',
                    'request_id' => preg_match('/^req_[a-zA-Z0-9_-]{1,100}$/D', $id) ? $id : null,
                    'transfer_ms' => round($stats->getTransferTime() * 1000),
                    'curl_errno' => is_int($stats->getHandlerErrorData()) ? $stats->getHandlerErrorData() : null,
                ]);
            },
        ]);

        return \OpenAI::factory()
            ->withApiKey(config('openai.api_key'))
            ->withOrganization(config('openai.organization'))
            ->withHttpHeader('OpenAI-Beta', 'assistants=v2')
            ->withHttpClient($http)->make()->chat();
    }

    public static function failure(\Throwable $error): array
    {
        $data = ['pid' => getmypid(), 'error_type' => get_class($error),
            'source' => basename($error->getFile()).':'.$error->getLine()];
        for ($cause = $error; $cause; $cause = $cause->getPrevious()) {
            $data['cause'] = get_class($cause);
            if ($cause instanceof \GuzzleHttp\Exception\RequestException && $cause->hasResponse()) {
                $data['status'] = $cause->getResponse()->getStatusCode();
            }
            if ($cause instanceof \OpenAI\Exceptions\ErrorException) {
                $data['status'] = $cause->getStatusCode();
                try {
                    $code = $cause->getErrorCode();
                } catch (\Throwable) {
                    $code = null;
                }
                $data['api_code'] = in_array($code, ['invalid_api_key','insufficient_quota','rate_limit_exceeded',
                    'model_not_found','context_length_exceeded','server_error','unsupported_country_region_territory',
                    'invalid_request_error','billing_hard_limit_reached','account_deactivated'], true) ? $code : 'other';
            }
            if ($cause instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $data['app_status'] = $cause->getStatusCode();
            }
            if (preg_match('/cURL error (\d{1,3})\b/i', $cause->getMessage(), $match)) {
                $data['curl_errno'] = (int) $match[1];
                $data['reason'] = function_exists('curl_strerror') ? curl_strerror((int) $match[1]) : 'curl';
            } elseif (preg_match('/timed out|timeout|connection refused|connection reset|certificate verify failed|could not resolve host|failed to open stream|array, string given|unable to read from stream/i', $cause->getMessage(), $match)) {
                $data['reason'] = strtolower($match[0]);
            }
        }
        return $data;
    }
}
