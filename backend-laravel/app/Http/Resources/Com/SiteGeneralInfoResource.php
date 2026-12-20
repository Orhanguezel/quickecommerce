<?php

namespace App\Http\Resources\Com;

use App\Actions\ImageModifier;
use App\Models\WhatsappConnection;
use App\Services\Whatsapp\WhatsappPhone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

class SiteGeneralInfoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
       $active_theme = config('themes.active_theme') ?? config('themes.default_theme');

        return [
            'com_site_title' => com_option_get('com_site_title'),
            'com_site_subtitle' => com_option_get('com_site_subtitle'),
            'com_site_favicon' => ImageModifier::generateImageUrl(com_option_get('com_site_favicon')),
            'com_site_logo' => ImageModifier::generateImageUrl(com_option_get('com_site_logo')),
            'com_site_white_logo' => ImageModifier::generateImageUrl(com_option_get('com_site_white_logo')),
            'com_site_footer_copyright' => com_option_get('com_site_footer_copyright'),
            'com_site_email' => com_option_get('com_site_email'),
            'com_site_website_url' => com_option_get('com_site_website_url'),
            'com_site_contact_number' => com_option_get('com_site_contact_number'),
            'whatsapp_business_phone' => $this->whatsappBusinessPhone(),
            'com_site_full_address' => com_option_get('com_site_full_address'),
            'com_maintenance_mode' => com_option_get('com_maintenance_mode'),
            'com_user_login_otp' => com_option_get('com_user_login_otp'),
            'com_user_email_verification' => com_option_get('com_user_email_verification'),
            'com_google_recaptcha_v3_site_key' => com_option_get('com_google_recaptcha_v3_site_key'),
            'com_google_recaptcha_enable_disable' => com_option_get('com_google_recaptcha_enable_disable'),
            'otp_login_enabled_disable' => com_option_get('otp_login_enabled_disable'),
            'com_google_login_enabled' => com_option_get('com_google_login_enabled'),
            'com_google_app_id' => com_option_get('com_google_app_id'),
            'com_facebook_login_enabled' => com_option_get('com_facebook_login_enabled'),
            'active_theme' => $active_theme,
            'com_openai_enable_disable' => com_option_get('com_openai_enable_disable'),
            'com_claude_enable_disable' => com_option_get('com_claude_enable_disable'),
            'com_ai_chat_enabled' => com_option_get('com_ai_chat_enabled'),
            'com_meta_title' => com_option_get('com_meta_title'),
            'com_meta_description' => com_option_get('com_meta_description'),
            'com_meta_tags' => com_option_get('com_meta_tags'),
            'com_og_title' => com_option_get('com_og_title'),
            'com_og_description' => com_option_get('com_og_description'),
            'com_canonical_url' => com_option_get('com_canonical_url'),
            'com_og_image' => ImageModifier::generateImageUrl(com_option_get('com_og_image')),
            'com_meta_author' => com_option_get('com_meta_author'),
            'com_meta_robots' => com_option_get('com_meta_robots'),
            'com_meta_publisher' => com_option_get('com_meta_publisher'),
            'com_google_analytics_id' => com_option_get('com_google_analytics_id'),
            'com_google_tag_manager_id' => com_option_get('com_google_tag_manager_id'),
            'com_google_ads_conversion_id' => com_option_get('com_google_ads_conversion_id'),
            'com_google_ads_purchase_label' => com_option_get('com_google_ads_purchase_label'),
        ];
    }
    private function whatsappBusinessPhone(): ?string
    {
        // Linking to the verified line does not authorize outbound API messages.
        $showLink = config('whatsapp.storefront_enabled') ?? config('whatsapp.enabled');
        if ($showLink !== true) {
            return null;
        }

        try {
            $connection = WhatsappConnection::current();
            if (! $connection?->enabled || ! $connection->subscribed
                || ! ($connection->health['connected'] ?? false)
                || ($connection->health['messaging_status'] ?? null) !== 'AVAILABLE'
                || ! $connection->checked_at?->gte(now()->subMinutes(config('whatsapp.health_ttl_minutes')))) {
                return null;
            }

            $number = $connection->health['display_phone_number'] ?? null;

            return is_string($number) ? WhatsappPhone::normalize($number) : null;
        } catch (QueryException | ValidationException) {
            return null;
        }
    }

}
