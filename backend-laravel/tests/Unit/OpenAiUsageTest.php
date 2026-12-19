<?php

namespace Tests\Unit;

use App\Services\OpenAI\OpenAiChatCompletions;
use App\Services\OpenAI\OpenAiUsage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class OpenAiUsageTest extends TestCase
{
    private string $usageStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usageStorage = sys_get_temp_dir() . '/sportoonline-openai-' . Str::uuid();
        $this->app->useStoragePath($this->usageStorage);
        Carbon::setTestNow(Carbon::parse('2026-12-01 21:15:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->usageStorage);
        parent::tearDown();
    }

    public function test_completion_is_reported_in_turkey_time_with_cached_token_pricing(): void
    {
        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-6-luna-2026-09-10',
                'usage' => [
                    'prompt_tokens' => 1000,
                    'prompt_tokens_details' => ['cached_tokens' => 400, 'cache_write_tokens' => 100],
                    'completion_tokens' => 80,
                ],
            ]),
        ]);

        app(OpenAiChatCompletions::class)->send('test-key', 'gpt-6-luna', [['role' => 'user', 'content' => 'Test']], 120, 0.7, 5);

        Http::assertSent(fn ($request) => $request['max_completion_tokens'] === 120
            && $request['reasoning_effort'] === 'none' && $request['store'] === false
            && $request['service_tier'] === 'default' && !isset($request['temperature']));

        $usage = app(OpenAiUsage::class);
        $december = $usage->month(Carbon::today(OpenAiUsage::TIMEZONE));
        self::assertSame('2026-12', $december['month']);
        self::assertCount(2, $december['days']);
        self::assertSame('2026-12-02', $december['tracking_since']);
        self::assertSame(0, $december['days'][0]['calls']);
        self::assertSame(1, $december['days'][1]['completed']);
        self::assertSame(1000, $december['total']['input_tokens']);
        self::assertSame(400, $december['total']['cached_input_tokens']);
        self::assertSame(80, $december['total']['output_tokens']);
        self::assertEqualsWithDelta(0.0001065, $december['total']['estimated_usd'], 0.000000001);
        self::assertSame(0, $usage->month(Carbon::today(OpenAiUsage::TIMEZONE)->subMonth())['total']['calls']);
    }

    public function test_rejected_unconfirmed_and_unpriced_calls_keep_distinct_totals(): void
    {
        $endpoint = 'api.openai.com/v1/chat/completions';
        Http::fake([$endpoint => Http::sequence()
            ->pushStatus(429)
            ->pushStatus(503)
            ->push(['usage' => ['prompt_tokens' => 200, 'completion_tokens' => 10]])
            ->push([])]);

        $client = app(OpenAiChatCompletions::class);
        foreach (['gpt-6-luna', 'gpt-6-luna', 'unpriced-model', 'gpt-6-luna'] as $model) {
            try {
                $client->send('test-key', $model, [], 120, 0.7, 5);
            } catch (RuntimeException $error) {
                self::assertStringContainsString('OpenAI request failed', $error->getMessage());
            }
        }

        $report = app(OpenAiUsage::class)->month(Carbon::today(OpenAiUsage::TIMEZONE));
        self::assertSame(4, $report['total']['calls']);
        self::assertSame(2, $report['total']['completed']);
        self::assertSame(2, $report['total']['unpriced']);
        self::assertSame(1, $report['total']['rejected']);
        self::assertSame(1, $report['total']['unconfirmed']);
        self::assertSame(200, $report['total']['input_tokens']);
        self::assertEquals(0, $report['total']['estimated_usd']);
    }
}
