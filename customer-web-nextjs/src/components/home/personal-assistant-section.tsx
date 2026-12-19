"use client";

import { useState, useSyncExternalStore } from "react";
import { Link } from "@/i18n/routing";
import {
  Bot,
  Sparkles,
  Send,
  Package,
  ShoppingCart,
  Heart,
  Ticket,
  Award,
  Copy,
  Check,
  ArrowRight,
  LogIn,
} from "lucide-react";
import { useAuthStore } from "@/stores/auth-store";
import { useCartStore } from "@/stores/cart-store";
import { useChatWidgetStore } from "@/stores/chat-widget-store";
import { usePersonalHomeSummaryQuery } from "@/modules/home/personal-home.service";
import { ProductCard } from "@/components/product/product-card";
import { trackFunnelEvent } from "@/lib/funnel-tracker";

const FREE_SHIPPING_THRESHOLD = 499;

const GUEST_GOAL_PROMPTS: Array<{ label: string; prompt: string }> = [
  { label: "Kas & Protein", prompt: "Antrenman hedefime göre whey protein veya kreatin önerir misin?" },
  { label: "Koşu & Fitness", prompt: "Koşu ve fitness antrenmanları için temel ekipman önerir misin?" },
  { label: "Outdoor & Kamp", prompt: "Doğa yürüyüşü ve outdoor için dayanıklı ekipman önerir misin?" },
  { label: "Vitamin & Toparlanma", prompt: "Spor sonrası toparlanma için vitamin ve mineral takviyesi önerir misin?" },
];

const MEMBER_QUICK_PROMPTS: Array<{ label: string; prompt: string }> = [
  { label: "Son siparişim nerede?", prompt: "Son siparişimin güncel durumunu kontrol eder misin?" },
  { label: "Aktif kuponlarım", prompt: "Kullanabileceğim aktif kuponları ve koşullarını gösterir misin?" },
  { label: "Bana ürün öner", prompt: "Favorilerim ve ilgilendiğim kategorilere göre ürün önerir misin?" },
];

export function PersonalAssistantSection() {
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const cartTotalItems = useCartStore((s) => s.totalItems());
  const cartTotalPrice = useCartStore((s) => s.totalPrice());
  const openCartDrawer = useCartStore((s) => s.openDrawer);
  const openWithPrompt = useChatWidgetStore((s) => s.openWithPrompt);

  const mounted = useSyncExternalStore(
    () => () => undefined,
    () => true,
    () => false
  );

  const [queryText, setQueryText] = useState("");
  const [copiedCode, setCopiedCode] = useState<string | null>(null);

  const shouldLoadPersonal = mounted && isAuthenticated;
  const { data: summary, isPending } = usePersonalHomeSummaryQuery(shouldLoadPersonal);

  const triggerAssistant = (prompt: string, source: "chip" | "input") => {
    const cleaned = prompt.trim();
    if (!cleaned) return;
    trackFunnelEvent({
      event: "assistant_query",
      block_type: "home_personal_assistant",
      meta: {
        source,
        audience: shouldLoadPersonal ? "authenticated" : "guest",
      },
    });
    openWithPrompt(cleaned);
    setQueryText("");
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    triggerAssistant(queryText, "input");
  };

  const handleCopyCoupon = (code: string) => {
    if (typeof navigator !== "undefined" && navigator.clipboard) {
      void navigator.clipboard.writeText(code);
      setCopiedCode(code);
      setTimeout(() => setCopiedCode((curr) => (curr === code ? null : curr)), 1800);
    }
  };

  /* ══════════════════════════════════════════════════
     GUEST VARIANT (also rendered during SSR/ISR — zero PII)
     ══════════════════════════════════════════════════ */
  if (!shouldLoadPersonal) {
    return (
      <section
        data-personal-assistant="guest"
        aria-label="Sportoonline Alışveriş Asistanı"
        className="overflow-hidden rounded-2xl border border-emerald-900/15 bg-gradient-to-br from-emerald-50/80 via-white to-orange-50/40 p-4 shadow-sm dark:border-border dark:from-emerald-950/30 dark:via-card dark:to-card sm:p-5"
      >
        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
          <div className="min-w-0 flex-1 space-y-2.5">
            <div className="flex flex-wrap items-center gap-2">
              <span className="inline-flex items-center gap-1.5 rounded-full bg-brand-forest px-2.5 py-1 text-[11px] font-bold text-brand-forest-foreground">
                <Bot className="h-3.5 w-3.5" />
                Akıllı Alışveriş Asistanı
              </span>
              <span className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground">
                <Sparkles className="h-3.5 w-3.5 text-cta-orange" />
                Spor hedefine uygun ürünü saniyeler içinde bul
              </span>
            </div>

            <div className="flex snap-x snap-mandatory gap-2 overflow-x-auto pb-0.5 scrollbar-hide sm:flex-wrap sm:overflow-visible">
              {GUEST_GOAL_PROMPTS.map((chip) => (
                <button
                  key={chip.label}
                  type="button"
                  onClick={() => triggerAssistant(chip.prompt, "chip")}
                  className="shrink-0 snap-start rounded-full border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground shadow-sm transition-colors hover:border-primary hover:text-primary"
                >
                  {chip.label}
                </button>
              ))}
            </div>
          </div>

          <div className="flex w-full flex-col gap-2 lg:w-[420px] lg:shrink-0">
            <form onSubmit={handleSubmit} className="flex items-center gap-2">
              <input
                type="text"
                value={queryText}
                onChange={(e) => setQueryText(e.target.value)}
                placeholder="Ne arıyorsun? Örn: Başlangıç için whey protein..."
                aria-label="Alışveriş asistanına sor"
                className="h-10 min-w-0 flex-1 rounded-full border border-border bg-card px-4 text-xs text-foreground shadow-sm outline-none focus:border-primary sm:text-sm"
              />
              <button
                type="submit"
                className="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full bg-cta-orange px-4 text-xs font-bold text-cta-orange-foreground shadow-sm transition-colors hover:bg-cta-orange-hover sm:text-sm"
              >
                <Send className="h-3.5 w-3.5" />
                <span>Sor</span>
              </button>
            </form>
            <div className="flex items-center justify-between px-1 text-[11px] text-muted-foreground">
              <span>Sipariş, favori ve kişisel kuponlarını görmek için:</span>
              <Link
                href="/giris"
                className="inline-flex items-center gap-1 font-bold text-primary hover:underline"
              >
                <LogIn className="h-3 w-3" />
                Giriş Yap
              </Link>
            </div>
          </div>
        </div>
      </section>
    );
  }

  /* ══════════════════════════════════════════════════
     AUTHENTICATED MEMBER VARIANT (client-hydrated only)
     ══════════════════════════════════════════════════ */
  const greetingName = summary?.greeting_name || "Sporcu";
  const remainingForFreeShipping = Math.max(0, FREE_SHIPPING_THRESHOLD - cartTotalPrice);
  const topCoupons = summary?.coupons ?? [];
  const recommendedProducts = summary?.recommended_products ?? [];

  return (
    <section
      data-personal-assistant="authenticated"
      aria-label="Kişisel Alışveriş Merkezin ve Asistanın"
      className="space-y-4"
    >
      <div className="overflow-hidden rounded-2xl border border-emerald-900/15 bg-gradient-to-br from-emerald-50/80 via-white to-slate-50/70 p-4 shadow-sm dark:border-border dark:from-emerald-950/30 dark:via-card dark:to-card sm:p-5">
        {/* Top Greeting + Inline Ask Bar */}
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
          <div className="min-w-0 space-y-1">
            <div className="flex flex-wrap items-center gap-2">
              <span className="inline-flex items-center gap-1.5 rounded-full bg-brand-forest px-2.5 py-0.5 text-[11px] font-bold text-brand-forest-foreground">
                <Sparkles className="h-3 w-3" />
                Kişisel Alışveriş Merkezin
              </span>
              {summary?.loyalty && (summary.loyalty.available_points > 0 || summary.loyalty.enabled) && (
                <Link
                  href="/puan-programi"
                  className="inline-flex items-center gap-1 rounded-full bg-promo-violet/10 px-2.5 py-0.5 text-[11px] font-bold text-promo-violet hover:bg-promo-violet/15"
                >
                  <Award className="h-3 w-3" />
                  {summary.loyalty.available_points.toLocaleString("tr-TR")} Puan
                </Link>
              )}
            </div>
            <h2 className="text-lg font-extrabold tracking-tight text-foreground sm:text-xl">
              Merhaba, {greetingName}
            </h2>
          </div>

          <form onSubmit={handleSubmit} className="flex w-full items-center gap-2 lg:w-[420px]">
            <input
              type="text"
              value={queryText}
              onChange={(e) => setQueryText(e.target.value)}
              placeholder="Asistana sor: siparişim, kuponlarım veya ürün önerisi..."
              aria-label="Kişisel alışveriş asistanına sor"
              className="h-10 min-w-0 flex-1 rounded-full border border-border bg-card px-4 text-xs text-foreground shadow-sm outline-none focus:border-primary sm:text-sm"
            />
            <button
              type="submit"
              className="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full bg-cta-orange px-4 text-xs font-bold text-cta-orange-foreground shadow-sm transition-colors hover:bg-cta-orange-hover sm:text-sm"
            >
              <Bot className="h-3.5 w-3.5" />
              <span>Sor</span>
            </button>
          </form>
        </div>

        {/* 4 Live Personal Summary Tiles */}
        <div className="mt-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
          {/* 1. Latest Order */}
          <Link
            href="/siparislerim"
            className="flex flex-col justify-between rounded-xl border border-border/80 bg-card p-3 transition-all hover:border-primary/50 hover:shadow-sm"
          >
            <div className="flex items-center justify-between text-xs font-semibold text-muted-foreground">
              <span>Siparişlerim</span>
              <Package className="h-4 w-4 text-primary" />
            </div>
            {isPending ? (
              <div className="mt-2 h-4 w-24 animate-pulse rounded bg-muted" />
            ) : summary?.latest_order ? (
              <div className="mt-1.5">
                <p className="truncate text-xs font-bold text-foreground">
                  {summary.latest_order.status_label}
                </p>
                <p className="truncate text-[11px] text-muted-foreground">
                  #{summary.latest_order.invoice_number}
                </p>
              </div>
            ) : (
              <p className="mt-1.5 text-xs font-medium text-muted-foreground">
                Henüz aktif siparişin yok
              </p>
            )}
          </Link>

          {/* 2. Live Cart & Free Shipping Progress */}
          <button
            type="button"
            onClick={openCartDrawer}
            className="flex flex-col justify-between rounded-xl border border-border/80 bg-card p-3 text-left transition-all hover:border-primary/50 hover:shadow-sm"
          >
            <div className="flex items-center justify-between text-xs font-semibold text-muted-foreground">
              <span>Sepetim</span>
              <ShoppingCart className="h-4 w-4 text-cta-orange" />
            </div>
            <div className="mt-1.5">
              <p className="text-xs font-bold text-foreground">
                {cartTotalItems > 0 ? `${cartTotalItems} ürün sepette` : "Sepetin boş"}
              </p>
              <p className="truncate text-[11px] text-muted-foreground">
                {cartTotalPrice >= FREE_SHIPPING_THRESHOLD
                  ? "Ücretsiz kargo kazandın!"
                  : cartTotalItems > 0
                    ? `Ücretsiz kargoya ${Math.ceil(remainingForFreeShipping)} TL kaldı`
                    : "499 TL üzeri kargo bedava"}
              </p>
            </div>
          </button>

          {/* 3. Wishlist */}
          <Link
            href="/favorilerim"
            className="flex flex-col justify-between rounded-xl border border-border/80 bg-card p-3 transition-all hover:border-primary/50 hover:shadow-sm"
          >
            <div className="flex items-center justify-between text-xs font-semibold text-muted-foreground">
              <span>Favorilerim</span>
              <Heart className="h-4 w-4 text-red-500" />
            </div>
            {isPending ? (
              <div className="mt-2 h-4 w-20 animate-pulse rounded bg-muted" />
            ) : (
              <div className="mt-1.5">
                <p className="text-xs font-bold text-foreground">
                  {summary?.wishlist_count ?? 0} ürün kayıtlı
                </p>
                <p className="truncate text-[11px] text-muted-foreground">
                  Fiyat değişimlerini takip et
                </p>
              </div>
            )}
          </Link>

          {/* 4. Coupons & Loyalty */}
          <Link
            href="/kuponlar"
            className="flex flex-col justify-between rounded-xl border border-border/80 bg-card p-3 transition-all hover:border-primary/50 hover:shadow-sm"
          >
            <div className="flex items-center justify-between text-xs font-semibold text-muted-foreground">
              <span>Kuponlar & Puan</span>
              <Ticket className="h-4 w-4 text-promo-violet" />
            </div>
            {isPending ? (
              <div className="mt-2 h-4 w-24 animate-pulse rounded bg-muted" />
            ) : (
              <div className="mt-1.5">
                <p className="text-xs font-bold text-foreground">
                  {topCoupons.length} aktif kupon
                </p>
                <p className="truncate text-[11px] text-muted-foreground">
                  {(summary?.loyalty?.available_points ?? 0) > 0
                    ? `${summary!.loyalty.available_points.toLocaleString("tr-TR")} kullanılabilir puan`
                    : "Kuponları hemen incele"}
                </p>
              </div>
            )}
          </Link>
        </div>

        {/* Quick Assistant Prompt Chips + Copyable Active Coupons */}
        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 pt-1">
          <div className="flex snap-x snap-mandatory gap-1.5 overflow-x-auto pb-0.5 scrollbar-hide sm:flex-wrap sm:overflow-visible">
            {MEMBER_QUICK_PROMPTS.map((chip) => (
              <button
                key={chip.label}
                type="button"
                onClick={() => triggerAssistant(chip.prompt, "chip")}
                className="shrink-0 snap-start rounded-full border border-primary/25 bg-card px-3 py-1 text-[11px] font-semibold text-primary transition-colors hover:bg-primary hover:text-primary-foreground"
              >
                {chip.label}
              </button>
            ))}
          </div>

          {topCoupons.length > 0 && (
            <div className="flex flex-wrap items-center gap-1.5">
              {topCoupons.slice(0, 2).map((coupon) => {
                const isCopied = copiedCode === coupon.code;
                const badgeVal =
                  coupon.discount_type === "percentage"
                    ? `%${Math.round(coupon.discount)}`
                    : `${Math.round(coupon.discount)} TL`;
                return (
                  <button
                    key={coupon.id}
                    type="button"
                    onClick={() => handleCopyCoupon(coupon.code)}
                    title="Kupon kodunu kopyala"
                    className="inline-flex items-center gap-1.5 rounded-full border border-dashed border-cta-orange/60 bg-orange-50/80 px-2.5 py-1 text-[11px] font-bold text-cta-orange transition-colors hover:bg-orange-100 dark:bg-orange-950/30"
                  >
                    <span>
                      {coupon.code} · {badgeVal}
                    </span>
                    {isCopied ? <Check className="h-3 w-3" /> : <Copy className="h-3 w-3" />}
                  </button>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Personalized Real-Data Product Recommendations */}
      {recommendedProducts.length > 0 && (
        <div className="space-y-2.5">
          <div className="flex items-center justify-between">
            <div>
              <h3 className="text-base font-extrabold tracking-tight text-foreground sm:text-lg">
                Senin İçin Seçtiklerimiz
              </h3>
              {summary?.interest_categories && summary.interest_categories.length > 0 && (
                <p className="text-xs text-muted-foreground">
                  İlgilendiğin kategorilere göre:{" "}
                  {summary.interest_categories.map((c) => c.name).join(" · ")}
                </p>
              )}
            </div>
            <Link
              href="/urunler"
              className="inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline"
            >
              Tümünü Gör
              <ArrowRight className="h-3.5 w-3.5" />
            </Link>
          </div>
          <div className="flex snap-x snap-mandatory gap-2.5 overflow-x-auto pb-2 scrollbar-hide sm:gap-3.5">
            {recommendedProducts.map((product, index) => (
              <ProductCard
                key={product.id}
                product={product}
                itemListName="Senin İçin Seçtiklerimiz"
                itemIndex={index}
                recommendationBlockType="home_personal_recs"
              />
            ))}
          </div>
        </div>
      )}
    </section>
  );
}
