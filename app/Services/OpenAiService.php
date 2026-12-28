<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;

class OpenAiService
{
    public function streamForecast(array $messages, callable $progress): string
    {
        $stream = ReportAiDiagnostics::chat(isset($messages[0]['content']) && str_starts_with($messages[0]['content'], 'Translate') ? 'yearly_hi' : 'yearly_en')->createStreamed([
            'model' => 'gpt-4.1-mini',
            'messages' => $messages,
            'response_format' => ['type' => 'json_object'],
        ]);
        $text = '';
        $months = [];
        $objectStart = null;
        $quoted = false;
        $escaped = false;
        foreach ($stream as $chunk) {
            $part = $chunk->choices[0]->delta->content ?? '';
            $offset = strlen($text);
            $text .= $part;
            for ($i = 0, $length = strlen($part); $i < $length; $i++) {
                $char = $part[$i];
                if ($quoted) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($char === '\\') {
                        $escaped = true;
                    } elseif ($char === '"') {
                        $quoted = false;
                    }
                } elseif ($char === '"') {
                    $quoted = true;
                } elseif ($char === '{') {
                    $objectStart = $offset + $i;
                } elseif ($char === '}' && $objectStart !== null) {
                    $object = json_decode(substr($text, $objectStart, $offset + $i + 1 - $objectStart), true);
                    $objectStart = null;
                    $month = $object['month'] ?? null;
                    if (is_int($month) && $month >= 1 && $month <= 12 && !empty($object['text']) && !isset($months[$month])) {
                        $months[$month] = true;
                        $progress(count($months));
                    }
                }
            }
        }
        return $text;
    }

    public function chat(array $messages): string
    {
        Log::info('OPENAI REQUEST', [
            'model' => 'gpt-4.1-mini',
            'messages_count' => count($messages),
            'system_prompt_chars' => strlen($messages[0]['content'] ?? ''),
            'total_request_chars' => strlen(json_encode($messages)),
            'approx_tokens' => ceil(strlen(json_encode($messages)) / 4),
        ]);
    
        $response = OpenAI::chat()->create([
            'model' => 'gpt-4.1-mini',
            'messages' => $messages,
            'temperature' => 1,
        ]);
    
        return trim($response->choices[0]->message->content ?? '');
    }
}
