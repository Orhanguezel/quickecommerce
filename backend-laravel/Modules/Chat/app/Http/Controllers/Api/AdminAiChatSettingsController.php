<?php

namespace Modules\Chat\app\Http\Controllers\Api;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\SettingOption;
use App\Models\Translation;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\WhatsappAiSupportAlert;
use App\Services\OpenAI\OpenAiCredentials;
use Illuminate\Http\Request;
use Modules\Chat\app\Models\AiChatConversation;
use Modules\Chat\app\Models\AiChatMessage;

class AdminAiChatSettingsController extends Controller
{
    /**
     * GET/POST AI Chat Settings.
     */
    public function settings(Request $request, WhatsappAiSupportAlert $alert)
    {
        if ($request->isMethod('POST')) {
            $request->validate([
                'com_ai_chat_enabled' => 'nullable|string',
                'com_ai_chat_active_provider' => 'nullable|string|in:groq,openai,anthropic,gemini',
                'com_ai_chat_api_key' => 'nullable|string',
                'com_ai_chat_model' => 'nullable|string',
                'com_ai_chat_max_tokens' => 'nullable|integer|min:100|max:4096',
                'com_ai_chat_temperature' => 'nullable|numeric|min:0|max:2',
                'com_ai_chat_system_prompt' => 'nullable|string',
                'com_ai_chat_guest_enabled' => 'nullable|string',
                'translations' => 'nullable|array',
                'translations.*' => 'nullable|string',
            ]);

            $fields = [
                'com_ai_chat_enabled',
                'com_ai_chat_active_provider',
                'com_ai_chat_api_key',
                'com_ai_chat_model',
                'com_ai_chat_max_tokens',
                'com_ai_chat_temperature',
                'com_ai_chat_system_prompt',
                'com_ai_chat_guest_enabled',
            ];

            $provider = $request->input('com_ai_chat_active_provider', com_option_get('com_ai_chat_active_provider'));
            $usesSharedKey = $provider === 'openai' && app(OpenAiCredentials::class)->sharedOpenAiKey() !== '';

            foreach ($fields as $field) {
                if ($field === 'com_ai_chat_api_key' && ($usesSharedKey || !$request->filled($field))) {
                    continue;
                }
                if ($request->has($field)) {
                    com_option_update($field, $request->input($field, ''));
                }
            }

            // Handle system prompt translations
            if ($request->has('translations')) {
                $settingOption = SettingOption::where('option_name', 'com_ai_chat_system_prompt')->first();
                if ($settingOption) {
                    foreach ((array) $request->input('translations', []) as $lang => $value) {
                        $normalizedValue = is_string($value) ? trim($value) : '';
                        $where = [
                            'translatable_type' => SettingOption::class,
                            'translatable_id' => $settingOption->id,
                            'language' => $lang,
                            'key' => 'com_ai_chat_system_prompt',
                        ];

                        // Avoid inserting NULL into translations.value (NOT NULL column).
                        if ($normalizedValue === '') {
                            Translation::where($where)->delete();
                            continue;
                        }

                        Translation::updateOrCreate(
                            $where,
                            ['value' => $normalizedValue]
                        );
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'AI Chat settings updated successfully.',
            ]);
        }

        // GET - return current settings
        $settings = [];
        $fields = [
            'com_ai_chat_enabled',
            'com_ai_chat_active_provider',
            'com_ai_chat_model',
            'com_ai_chat_max_tokens',
            'com_ai_chat_temperature',
            'com_ai_chat_system_prompt',
            'com_ai_chat_guest_enabled',
        ];

        foreach ($fields as $field) {
            $settings[$field] = com_option_get($field);
        }

        $settings['openai_shared_key_configured'] = app(OpenAiCredentials::class)->sharedOpenAiKey() !== '';
        $settings['provider_key_configured'] = filled(com_option_get('com_ai_chat_api_key'));
        $settings['whatsapp_support'] = $alert->status();

        // Include saved translations for system prompt so admin can edit existing texts.
        $translations = [];
        $settingOption = SettingOption::where('option_name', 'com_ai_chat_system_prompt')->first();
        if ($settingOption) {
            $rows = Translation::where('translatable_type', SettingOption::class)
                ->where('translatable_id', $settingOption->id)
                ->where('key', 'com_ai_chat_system_prompt')
                ->get(['language', 'value']);

            foreach ($rows as $row) {
                $translations[$row->language] = $row->value;
            }
        }
        $settings['translations'] = $translations;
        if (empty($settings['com_ai_chat_system_prompt'])) {
            $fallback = collect($translations)->first(function ($v) {
                return is_string($v) && trim($v) !== '';
            });
            if (!empty($fallback)) {
                $settings['com_ai_chat_system_prompt'] = $fallback;
            }
        }

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    /**
     * GET AI Chat conversations (admin monitoring).
     */
    public function conversations(Request $request)
    {
        $filters = $request->validate([
            'per_page' => 'nullable|integer|between:1,50',
            'search' => 'nullable|string|max:100',
            'filter' => 'nullable|in:support,guest,account',
        ]);
        $query = AiChatConversation::query()
            ->with([
                'customer:id,first_name,last_name,email',
                'latestMessage' => fn ($message) => $message->select($message->qualifyColumns(['id', 'conversation_id', 'role', 'content', 'created_at'])),
            ])
            ->withMax('messages', 'created_at')
            ->withCasts(['messages_max_created_at' => 'datetime'])
            ->withCount('messages');
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($matches) use ($search, $like) {
                if (ctype_digit(ltrim($search, '#'))) {
                    $matches->where('id', (int) ltrim($search, '#'));
                }
                $matches->orWhereHas('customer', fn ($customer) => $customer->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('messages', fn ($message) => $message->where('content', 'like', $like));
            });
        }

        match ($filters['filter'] ?? null) {
            'support' => $query->whereNotNull('support_notified_at'),
            'guest' => $query->whereNull('customer_id'),
            'account' => $query->whereNotNull('customer_id'),
            default => null,
        };
        $conversations = $query->orderByDesc('messages_max_created_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)->withQueryString();

        $keys = $conversations->getCollection()->mapWithKeys(fn (AiChatConversation $row) => [$row->id => WhatsappAiSupportAlert::eventKey($row->id)]);
        $statuses = WhatsappMessage::query()->whereIn('event_key', $keys->values())->pluck('status', 'event_key');
        $conversations->through(function (AiChatConversation $row) use ($keys, $statuses) {
            $row->setAttribute('whatsapp_status', $statuses->get($keys->get($row->id)));
            return $row;
        });

        return response()->json([
            'success' => true,
            'data' => $conversations,
        ]);
    }

    /**
     * GET conversation messages (admin monitoring).
     */
    public function conversationMessages(Request $request, int $conversationId)
    {
        $perPage = $request->validate(['per_page' => 'nullable|integer|between:1,100'])['per_page'] ?? 30;

        $conversation = AiChatConversation::with(['customer:id,first_name,last_name,email'])
            ->findOrFail($conversationId);

        $messages = AiChatMessage::where('conversation_id', $conversationId)
            ->orderBy('created_at', 'asc')->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'conversation' => $conversation,
            'data' => $messages,
        ]);
    }
}
