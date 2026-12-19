<?php

namespace App\Services\OpenAI;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class OpenAiUsage
{
    public const TIMEZONE = 'Europe/Istanbul';

    // Standard API USD per million tokens, expressed as nano-USD per token.
    // Order: input, cached input, output, cache write (when separately priced).
    private const RATES = [
        'gpt-6-luna' => [100, 10, 500, 125],
        'gpt-5.4-mini' => [750, 75, 4500],
        'gpt-4o-mini' => [150, 75, 600],
        'gpt-4o' => [2500, 1250, 10000],
    ];

    private const EMPTY_DAY = [
        'calls' => 0,
        'completed' => 0,
        'rejected' => 0,
        'unconfirmed' => 0,
        'input_tokens' => 0,
        'cached_input_tokens' => 0,
        'output_tokens' => 0,
        'unpriced' => 0,
        'cost_nano_usd' => 0,
    ];

    public function record(string $day, string $model, string $outcome, ?array $usage): void
    {
        $input = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $output = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $cached = min($input, max(0, (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0)));
        $baseModel = preg_replace('/-\d{4}-\d{2}-\d{2}$/', '', $model);
        $rate = self::RATES[$baseModel] ?? null;
        if ($baseModel === 'gpt-6-luna' && $input > 272_000) {
            $rate = [200, 20, 750, 250];
        }
        $cacheWrites = isset($rate[3])
            ? min($input - $cached, max(0, (int) ($usage['prompt_tokens_details']['cache_write_tokens'] ?? 0)))
            : 0;
        $hasTokenCounts = isset($usage['prompt_tokens'], $usage['completion_tokens']);
        $cost = $rate && $hasTokenCounts
            ? ($input - $cached - $cacheWrites) * $rate[0] + $cached * $rate[1]
                + $output * $rate[2] + $cacheWrites * ($rate[3] ?? 0)
            : 0;

        try {
            $directory = $this->directory();
            File::ensureDirectoryExists($directory, 0700, true);
            $path = $directory . '/' . $day . '.json';
            $lock = fopen($directory . '/.lock', 'c');
            if ($lock === false) {
                throw new RuntimeException('Cannot open OpenAI usage lock.');
            }

            try {
                if (!flock($lock, LOCK_EX)) {
                    throw new RuntimeException('Cannot acquire OpenAI usage lock.');
                }

                $totals = $this->readDay($path);
                $totals['calls']++;
                $totals[$outcome]++;
                $totals['input_tokens'] += $input;
                $totals['cached_input_tokens'] += $cached;
                $totals['output_tokens'] += $output;
                $totals['cost_nano_usd'] += $cost;
                $totals['unpriced'] += (int) ($outcome === 'completed' && (!$rate || !$hasTokenCounts));
                File::replace($path, json_encode($totals, JSON_THROW_ON_ERROR), 0600);
            } finally {
                fclose($lock);
            }
        } catch (Throwable $e) {
            Log::warning('OpenAI usage could not be recorded.', ['exception_type' => $e::class]);
        }
    }

    public function month(Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $today = Carbon::today(self::TIMEZONE);
        $end = $month->copy()->endOfMonth()->startOfDay()->min($today);
        $total = self::EMPTY_DAY;
        $days = [];

        for ($date = $month->copy(); $date->lte($end); $date->addDay()) {
            $day = $date->toDateString();
            $daily = $this->readDay($this->directory() . '/' . $day . '.json');
            foreach ($daily as $name => $amount) {
                $total[$name] += $amount;
            }
            $days[] = ['date' => $day, ...$this->toReport($daily)];
        }

        $files = File::glob($this->directory() . '/????-??-??.json') ?: [];
        sort($files, SORT_STRING);

        return [
            'month' => $month->format('Y-m'),
            'current_month' => $today->format('Y-m'),
            'timezone' => self::TIMEZONE,
            'tracking_since' => $files ? basename($files[0], '.json') : null,
            'total' => $this->toReport($total),
            'days' => $days,
        ];
    }

    private function readDay(string $path): array
    {
        if (!is_file($path)) {
            return self::EMPTY_DAY;
        }

        $saved = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return array_replace(self::EMPTY_DAY, array_intersect_key($saved, self::EMPTY_DAY));
    }

    private function toReport(array $totals): array
    {
        $totals['estimated_usd'] = $totals['cost_nano_usd'] / 1_000_000_000;
        unset($totals['cost_nano_usd']);

        return $totals;
    }

    private function directory(): string
    {
        return storage_path('app/private/openai-usage');
    }
}
