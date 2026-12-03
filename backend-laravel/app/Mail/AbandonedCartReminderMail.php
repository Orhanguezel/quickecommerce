<?php

namespace App\Mail;

use App\Http\Controllers\Api\V1\AbandonedCartController;
use App\Models\AbandonedCart;
use App\Models\CouponLine;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Reminder email for a cart the user left without checking out.
 *
 * The final reminder can include a private recovery offer.
 */
class AbandonedCartReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public AbandonedCart $cart;
    public int $stage;
    public ?CouponLine $offer;
    public string $unsubscribeUrl;
    public string $cartUrl;

    public function __construct(
        AbandonedCart $cart,
        int $stage,
        string $siteUrl,
        ?CouponLine $offer = null
    ) {
        $this->cart = $cart;
        $this->stage = max(1, min(3, $stage));
        $this->offer = $this->stage === 3 ? $offer : null;

        $locale = $cart->locale ?: 'tr';
        $token = AbandonedCartController::unsubscribeToken($cart->id);
        $baseUrl = rtrim($siteUrl, '/');

        $variant = $cart->recovery_variant ?: 'message_a';
        $this->cartUrl = "{$baseUrl}/{$locale}/sepet?utm_source=recovery&utm_medium=email&utm_campaign=abandoned_cart_{$this->stage}&utm_content={$variant}";
        $this->unsubscribeUrl = "{$baseUrl}/{$locale}/sepet/unsubscribe?token=" . urlencode($token);
    }

    public function build()
    {
        $subject = match ($this->stage) {
            1 => __('Sepetinizde ürünler sizi bekliyor'),
            2 => __('Sepetinizdeki ürünlere tekrar göz atın'),
            3 => $this->offer
                ? __('Son hatırlatma: sepetinize %5 indirim')
                : __('Son hatırlatma: ürünleriniz hâlâ sepetinizde'),
            default => __('Sepetinizde ürünler sizi bekliyor'),
        };

        return $this->subject($subject)
            ->view('emails.abandoned-cart-reminder')
            ->with([
                'cart'                   => $this->cart,
                'items'                  => $this->cart->items_snapshot ?? [],
                'stage'                  => $this->stage,
                'offer'                  => $this->offer,
                'cartUrl'                => $this->cartUrl,
                'unsubscribeUrl'         => $this->unsubscribeUrl,
                'variant'               => $this->cart->recovery_variant ?: 'message_a',
            ]);
    }
}
