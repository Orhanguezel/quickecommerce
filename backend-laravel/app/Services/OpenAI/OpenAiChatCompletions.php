<?php

namespace App\Services\OpenAI;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OpenAiChatCompletions
{
    public const DEFAULT_MODEL = 'gpt-6-luna';

    public function __construct(private OpenAiUsage $usage) {}

    public function send(string $key, string $model, array $messages, int $maxTokens, float $temperature, int $timeout): array
    {
        if ($key === '') {
            throw new RuntimeException('OpenAI API key is missing.');
        }

        $day = Carbon::today(OpenAiUsage::TIMEZONE)->toDateString();
        $payload = ['model' => $model, 'messages' => $messages, 'store' => false, 'service_tier' => 'default'];

        if (str_starts_with($model, self::DEFAULT_MODEL)) {
            $payload['max_completion_tokens'] = $maxTokens;
            $payload['reasoning_effort'] = 'none';
        } else {
            $payload['max_tokens'] = $maxTokens;
            $payload['temperature'] = $temperature;
        }

        $outcome = 'unconfirmed';
        $tokenUsage = null;

        try {
            $response = Http::timeout($timeout)->withToken($key)->post('https://api.openai.com/v1/chat/completions', $payload);
            if (!$response->successful()) {
                $status = $response->status();
                $outcome = $status >= 400 && $status < 500 && $status !== 408 ? 'rejected' : 'unconfirmed';
                throw new RuntimeException('OpenAI request failed (HTTP ' . $status . ').');
            }

            $data = $response->json();
            if (!is_array($data)) {
                throw new RuntimeException('Invalid OpenAI API response.');
            }

            $outcome = 'completed';
            $model = is_string($data['model'] ?? null) ? $data['model'] : $model;
            $tokenUsage = is_array($data['usage'] ?? null) ? $data['usage'] : null;

            return $data;
        } finally {
            $this->usage->record($day, $model, $outcome, $tokenUsage);
        }
    }
}
