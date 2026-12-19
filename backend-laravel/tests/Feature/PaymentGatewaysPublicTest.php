<?php

namespace Tests\Feature;

use Modules\PaymentGateways\app\Http\Controllers\Api\PaymentGatewaysController;
use Modules\PaymentGateways\app\Models\PaymentGateway;
use Tests\TestCase;

class PaymentGatewaysPublicTest extends TestCase
{
    public function test_production_public_gateways_exclude_test_mode_and_inactive_entries(): void
    {
        $originalEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';

            $controller = new PaymentGatewaysController();
            $response = $controller->paymentGateways();
            $payload = $response->getData(true);

            $slugs = collect($payload['paymentGateways'] ?? [])->pluck('slug')->all();

            $expected = PaymentGateway::where('status', 1)
                ->where(function ($q) {
                    $q->where('is_test_mode', 0)->orWhereNull('is_test_mode');
                })
                ->pluck('slug')
                ->all();

            $this->assertEqualsCanonicalizing($expected, $slugs);

            $testModeSlugs = PaymentGateway::where('status', 1)
                ->where('is_test_mode', 1)
                ->pluck('slug')
                ->all();

            foreach ($testModeSlugs as $testSlug) {
                $this->assertNotContains($testSlug, $slugs);
            }
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
