<?php

namespace Tests\Feature;

use App\Http\Requests\AdminBannerRequest;
use App\Support\BannerSlotRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Modules\Chat\app\Models\AiChatConversation;
use Modules\Chat\app\Services\AiChatService;
use Tests\TestCase;

class AiChatIsolationAndBannerSlotsTest extends TestCase
{
    public function test_banner_slot_registry_contains_canonical_keys_and_rejects_unknown_slots(): void
    {
        $keys = BannerSlotRegistry::keys();
        $this->assertContains('hero_side_cards', $keys);
        $this->assertContains('below_categories', $keys);
        $this->assertContains('promo_showcase', $keys);
        $this->assertContains('between_product_groups', $keys);
        $this->assertTrue(BannerSlotRegistry::isValid('below_categories'));
        $this->assertFalse(BannerSlotRegistry::isValid('invalid_random_slot'));

        $request = new AdminBannerRequest();
        $validator = Validator::make([
            'theme_name' => 'theme_one',
            'title' => 'Test Banner',
            'placements' => [
                ['slot_key' => 'non_existent_slot', 'sort_order' => 0],
            ],
        ], $request->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('placements.0.slot_key', $validator->errors()->toArray());
    }

    public function test_ai_chat_send_message_rejects_foreign_customer_session_id(): void
    {
        $sessionId = 'isolation-test-' . uniqid('', true);
        $conversation = AiChatConversation::create([
            'session_id' => $sessionId,
            'customer_id' => 999991,
            'status' => 'active',
        ]);

        try {
            $service = app(AiChatService::class);
            $this->expectException(AuthorizationException::class);
            $service->sendMessage('Merhaba', $sessionId, 999992, 'tr');
        } finally {
            $conversation->delete();
        }
    }
}
