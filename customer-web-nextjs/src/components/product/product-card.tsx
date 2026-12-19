"use client";

import { useState, useSyncExternalStore } from "react";

import type { Product } from "@/modules/product/product.type";
import { Link, useRouter } from "@/i18n/routing";
import { useCartStore, type CartItem } from "@/stores/cart-store";
import { useAuthStore } from "@/stores/auth-store";
import {
  useWishlistRemoveMutation,
  useWishlistToggleMutation,
} from "@/modules/wishlist/wishlist.service";
import Image from "next/image";
import { Star, Heart, Eye, Zap, Flame, Award, PackageX, Truck, Store, Layers } from "lucide-react";
import { useTranslations } from "next-intl";
import { usePrice } from "@/hooks/use-price";
import { useRef } from "react";
import { flyToCart } from "@/lib/cart-animation";
import { resolveProductPricing } from "@/lib/product-pricing";
import { trackFunnelEvent } from "@/lib/funnel-tracker";
import { trackSelectItem } from "@/lib/gtm";

interface ProductCardProps {
  product: Product;
  /** compact: fills parent (grid cell). default: fixed 250x316 (scroll). */
  compact?: boolean;
  /** variant: "grid" (vertical card) or "list" (horizontal card) */
  variant?: "grid" | "list";
  /** Recommendation block context, used to attribute add-to-cart events. */
  recommendationBlockType?: string;
  /** Optional page-level analytics callback (for example search attribution). */
  onProductClick?: (productId: number) => void;
  itemListName?: string;
  itemIndex?: number;
}

function StarRating({ rating, count }: { rating: number; count: number }) {
  return (
    <div className="flex items-center gap-1">
      <div className="flex items-center">
        {Array.from({ length: 5 }).map((_, i) => (
          <Star
            key={i}
            className={`h-3 w-3 ${
              i < Math.floor(rating)
                ? "fill-amber-400 text-amber-400"
                : "text-muted-foreground/30"
            }`}
          />
        ))}
      </div>
      <span className="text-xs text-muted-foreground">({count})</span>
    </div>
  );
}

export function ProductCard({
  product,
  compact = false,
  variant = "grid",
  recommendationBlockType,
  onProductClick,
  itemListName = "product_grid",
  itemIndex,
}: ProductCardProps) {
  const t = useTranslations("product");
  const { formatPrice } = usePrice();
  const { originalPrice: price, displayPrice, hasDiscount } =
    resolveProductPricing(product, product.default_variant_id);

  const addItem = useCartStore((s) => s.addItem);
  const openDrawer = useCartStore((s) => s.openDrawer);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const router = useRouter();
  const wishlistToggle = useWishlistToggleMutation();
  const wishlistRemove = useWishlistRemoveMutation();
  const [isWishlisted, setIsWishlisted] = useState(Boolean(product.wishlist));

  const mounted = useSyncExternalStore(
    () => () => undefined,
    () => true,
    () => false,
  );
  const [isAdding, setIsAdding] = useState(false);
  const [imageError, setImageError] = useState(false);
  const imageRef = useRef<HTMLDivElement>(null);
  const isInStock = product.stock === null || product.stock > 0;
  // Gercek (int) miktar veren kaynaklarda (provitanya/swan) dusuk stokta sayiyi
  // goster ("Stokta (3)" -> kitlik). Bool kaynaklarda stok sembolik (1) oldugu
  // icin sayi gizlenir. Yuksek stokta sayi sizdirmamak icin esik.
  const STOCK_COUNT_MAX = 20;
  const stockCount = typeof product.stock === "number" ? product.stock : null;
  const maxPurchasableQuantity = Math.max(
    1,
    Math.min(product.max_cart_qty || 99, stockCount && stockCount > 0 ? stockCount : 99)
  );
  const showStockCount =
    !!product.stock_is_exact &&
    stockCount !== null &&
    stockCount > 0 &&
    stockCount <= STOCK_COUNT_MAX;

  const handleAddToCart = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    if (!isInStock || displayPrice == null || displayPrice <= 0) return;
    const defaultVariant = product.singleVariant?.[0];
    const variantId = defaultVariant?.id ?? product.default_variant_id;
    const cartItem: CartItem = {
      id: product.id,
      product_id: product.id,
      variant_id: variantId,
      store_id: product.store_id ?? product.store?.id ?? undefined,
      name: product.name,
      slug: product.slug,
      image: product.image_url || "",
      price: displayPrice,
      original_price: price ?? undefined,
      quantity: 1,
      max_cart_qty: maxPurchasableQuantity,
      stock_is_exact: !!product.stock_is_exact,
      stock_quantity: stockCount ?? undefined,
    };
    addItem(cartItem);
    trackFunnelEvent({
      event: "add_to_cart",
      product_id: product.id,
      amount: displayPrice,
      meta: {
        source: "product_card",
        slug: product.slug,
        quantity: 1,
      },
    });

    if (recommendationBlockType) {
      trackFunnelEvent({
        event: "recommendation_add",
        block_type: recommendationBlockType,
        product_id: product.id,
        amount: displayPrice,
        meta: {
          slug: product.slug,
          quantity: 1,
        },
      });
    }
    
    // Fly to cart animation
    if (imageRef.current) {
      const img = imageRef.current.querySelector("img");
      const rect = imageRef.current.getBoundingClientRect();
      flyToCart(img, rect);
    }

    openDrawer();
    setIsAdding(true);
    setTimeout(() => setIsAdding(false), 600);
  };

  const handleWishlistToggle = (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    if (!isAuthenticated) {
      router.push("/giris");
      return;
    }

    const previous = isWishlisted;
    setIsWishlisted(!previous);

    const mutation = previous ? wishlistRemove : wishlistToggle;
    mutation.mutate(product.id, {
      onError: () => setIsWishlisted(previous),
    });
  };

  const ratingNum = Number(product.rating) || 0;
  const reviewCount = product.review_count || 0;

  /* ── Real metadata signals (strictly from real API fields — never fabricated) ── */
  const brandName = product.brand_name?.trim() || null;
  const sellerName = (product.store_name || product.store?.name || product.store?.store_name || "").trim() || null;
  const variantCount = typeof product.variant_count === "number" ? product.variant_count : (product.singleVariant?.length ?? 0);
  const hasMultipleVariants = variantCount > 1;
  const hasFreeShipping = Boolean(product.free_shipping);
  const deliveryTimeText = product.delivery_time_text?.trim() || null;

  /* ── Best seller check ── */
  const isBestSeller = (product.order_count ?? 0) >= 10;

  /* ── Featured badge (shared) — Premium Hybrid limited violet (<5% area) ── */
  const featuredBadge = product.is_featured ? (
    <span className="absolute left-2 top-2 z-10 flex items-center gap-1 rounded-md bg-promo-violet px-1.5 py-0.5 text-[10px] font-bold text-promo-violet-foreground shadow-sm">
      <Award className="h-2.5 w-2.5" />
      Sporcunun Seçimi
    </span>
  ) : null;

  /* ── Best seller badge (shared) — Forest green brand accent ── */
  const bestSellerBadge = isBestSeller ? (
    <span className={`absolute left-2 ${product.is_featured ? "top-7" : "top-2"} z-10 flex items-center gap-1 rounded-md bg-brand-forest px-1.5 py-0.5 text-[10px] font-bold text-brand-forest-foreground shadow-sm`}>
      <Flame className="h-2.5 w-2.5" />
      Çok Satan
    </span>
  ) : null;

  /* ── Flash sale computed discount % ── */
  const flashSaleDiscountPct =
    product.flash_sale && product.flash_sale.discount_type === "percentage" && product.flash_sale.discount_amount > 0
      ? Math.round(product.flash_sale.discount_amount)
      : null;
  const displayDiscountPct = flashSaleDiscountPct ?? Math.round(product.discount_percentage);
  const flashSaleFixedDiscountText =
    product.flash_sale &&
    product.flash_sale.discount_type === "amount" &&
    Number(product.flash_sale.discount_amount) > 0
      ? `${Number(product.flash_sale.discount_amount)} TL`
      : null;
  const discountText =
    flashSaleFixedDiscountText ??
    (displayDiscountPct > 0 ? `%${displayDiscountPct}` : null);

  /* ── Discount badge (shared) — Premium Hybrid high-contrast Orange CTA (#EA580C) ── */
  const discountBadge =
    isInStock && hasDiscount && discountText ? (
      <span className="absolute right-2 top-2 z-10 flex items-center gap-0.5 rounded-md bg-cta-orange px-1.5 py-0.5 text-[11px] font-extrabold text-cta-orange-foreground shadow-sm">
        {flashSaleDiscountPct != null && <Zap className="h-2.5 w-2.5 fill-white" />}
        {discountText}
      </span>
    ) : null;

  /* ── Flash sale strip (bottom of image, grid only) ── */
  const flashSaleStrip = isInStock && product.flash_sale ? (
    <div className="absolute bottom-0 left-0 right-0 z-10 flex items-center justify-center gap-1.5 bg-gradient-to-r from-[#EA580C] to-[#DC2626] py-1">
      <Zap className="h-3 w-3 fill-white text-white" />
      <span className="text-[10px] font-bold uppercase tracking-wider text-white">
        Flash Fırsat
      </span>
    </div>
  ) : null;

  /* ── Flash sale badge (list variant) ── */
  const flashSaleListBadge = isInStock && product.flash_sale ? (
    <div className="absolute bottom-0 left-0 right-0 z-10 flex items-center justify-center gap-1 bg-gradient-to-r from-[#EA580C] to-[#DC2626] py-1">
      <Zap className="h-2.5 w-2.5 fill-white text-white" />
      <span className="text-[10px] font-bold uppercase text-white">Flash</span>
    </div>
  ) : null;

  /* ── Product image ── */
  // Bazi 3.taraf kaynaklarin CORP/hotlink korumasi (ornegin Compex Cloudflare)
  // remote URL'i browser'a yukletmiyor. SSR'da bilinen domain'leri direkt
  // placeholder'a yonlendir; ayrica onError handler ile yedek koruma.
  const PLACEHOLDER = "/images/product-placeholder.svg";
  const BLOCKED_IMAGE_DOMAINS = ["compexturkiye.com"];
  const isBlockedRemoteSrc =
    !!product.image_url &&
    BLOCKED_IMAGE_DOMAINS.some((d) => product.image_url!.includes(d));
  const shouldShowPlaceholder =
    !product.image_url || imageError || isBlockedRemoteSrc;
  const productImage = !shouldShowPlaceholder ? (
    <Image
      src={product.image_url!}
      alt={product.name}
      width={variant === "list" ? 130 : 400}
      height={variant === "list" ? 130 : 400}
      sizes={
        variant === "list"
          ? "130px"
          : "(max-width: 640px) 50vw, (max-width: 1024px) 33vw, 25vw"
      }
      className="absolute inset-0 h-full w-full object-contain p-1.5 transition-transform duration-300 group-hover:scale-[1.03]"
      onError={() => setImageError(true)}
    />
  ) : (
    <div className="flex h-full w-full items-center justify-center bg-muted">
      <Image
        src={PLACEHOLDER}
        alt={product.name}
        width={400}
        height={400}
        className="absolute inset-0 h-full w-full object-contain"
      />
    </div>
  );

  /* ── Stock label ── */
  const stockLabel = isInStock ? (
    <span className="text-xs font-medium text-green-700 dark:text-green-300">
      {showStockCount ? `${t("in_stock")} (${stockCount})` : t("in_stock")}
    </span>
  ) : (
    <span className="text-xs font-medium text-red-500 dark:text-red-400">
      {t("out_of_stock")}
    </span>
  );

  const outOfStockOverlay = !isInStock ? (
    <div className="absolute inset-0 z-30 flex items-center justify-center bg-background/70 backdrop-blur-[1px]">
      <span className="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
        <PackageX className="h-3.5 w-3.5" />
        {t("out_of_stock")}
      </span>
    </div>
  ) : null;

  /* ── Price display ── */
  const priceDisplay = (
    <div className={`flex items-baseline gap-2 ${!isInStock ? "opacity-70" : ""}`}>
      {hasDiscount && price != null ? (
        <>
          <span className="text-sm font-bold text-primary">
            {mounted ? formatPrice(displayPrice!) : displayPrice!.toFixed(2)}
          </span>
          <span className="text-xs text-muted-foreground line-through">
            {mounted ? formatPrice(price) : price.toFixed(2)}
          </span>
        </>
      ) : (
        <span className="text-sm font-bold text-primary">
          {displayPrice != null ? (mounted ? formatPrice(displayPrice) : displayPrice.toFixed(2)) : ""}
        </span>
      )}
    </div>
  );

  const handleProductClick = () => {
    trackSelectItem({
      item_id: String(product.id),
      item_name: product.name,
      price: displayPrice ?? undefined,
      quantity: 1,
    }, itemListName, itemIndex);
    trackFunnelEvent({
      event: "product_click",
      product_id: product.id,
      amount: displayPrice ?? undefined,
      meta: {
        slug: product.slug,
        source: "product_card",
        variant,
        item_list_name: itemListName,
        item_index: itemIndex,
      },
    });
    if (recommendationBlockType) {
      trackFunnelEvent({
        event: "recommendation_click",
        block_type: recommendationBlockType,
        product_id: product.id,
        amount: displayPrice ?? undefined,
        meta: { slug: product.slug, item_list_name: itemListName, item_index: itemIndex },
      });
    }
    onProductClick?.(product.id);
  };

  /* ── Cart button icon (using cart.png) ── */
  const cartIconButton = isInStock && displayPrice != null && displayPrice > 0 ? (
    <div className="relative">
      {isAdding && (
        <span className="animate-cart-pop pointer-events-none absolute -top-1 left-1/2 -translate-x-1/2 z-20 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-white leading-none">
          +1
        </span>
      )}
      <button
        onClick={handleAddToCart}
        title={t("add_to_cart")}
        aria-label={t("add_to_cart")}
        className={`flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-md border bg-card transition-all hover:border-primary hover:bg-primary/5 ${isAdding ? "scale-90" : "scale-100"}`}
      >
        <Image
          src="/assets/icons/cart.png"
          alt="Cart"
          width={18}
          height={18}
        />
      </button>
    </div>
  ) : null;

  /* ════════════════════════════════════
     LIST VARIANT — horizontal card
     ════════════════════════════════════ */
  if (variant === "list") {
    return (
      <Link
      href={`/urun/${product.slug}`}
      title={product.name}
      onClick={handleProductClick}
      className="group flex items-stretch overflow-hidden rounded-lg border bg-card transition-all hover:border-primary/50 hover:shadow-md"
      >
        {/* Image */}
        <div className="relative h-[140px] w-[140px] shrink-0 overflow-hidden bg-muted" ref={imageRef}>
          {productImage}
          {featuredBadge}
          {bestSellerBadge}
          {discountBadge}
          {flashSaleListBadge}
          {outOfStockOverlay}
        </div>

        {/* Info */}
        <div className="flex flex-1 flex-col justify-between p-3.5">
          <div className="space-y-1">
            {brandName && (
              <p className="truncate text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                {brandName}
              </p>
            )}
            <h3 className="line-clamp-1 text-sm font-semibold text-foreground">
              {product.name}
            </h3>
            <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
              <StarRating rating={ratingNum} count={reviewCount} />
              {sellerName && (
                <span className="inline-flex items-center gap-1 truncate text-[11px] text-muted-foreground">
                  <Store className="h-3 w-3 shrink-0" />
                  {sellerName}
                </span>
              )}
            </div>
            <div className="flex flex-wrap items-center gap-2 pt-0.5">
              {stockLabel}
              {hasFreeShipping && (
                <span className="inline-flex items-center gap-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                  <Truck className="h-2.5 w-2.5" />
                  Ücretsiz Kargo
                </span>
              )}
              {!hasFreeShipping && deliveryTimeText && (
                <span className="inline-flex items-center gap-1 text-[10px] text-muted-foreground">
                  <Truck className="h-2.5 w-2.5" />
                  {deliveryTimeText}
                </span>
              )}
              {hasMultipleVariants && (
                <span className="inline-flex items-center gap-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                  <Layers className="h-2.5 w-2.5" />
                  {variantCount} Seçenek
                </span>
              )}
            </div>
          </div>

          <div className="flex items-end justify-between">
            {priceDisplay}
            {cartIconButton}
          </div>
        </div>
      </Link>
    );
  }

  /* ════════════════════════════════════
     GRID VARIANT — vertical card (Premium Hybrid)
     ════════════════════════════════════ */
  return (
    <Link
      href={`/urun/${product.slug}`}
      title={product.name}
      onClick={handleProductClick}
      className={`group relative flex flex-col overflow-hidden rounded-xl border border-border/90 bg-card transition-all duration-200 hover:border-primary/50 hover:shadow-lg ${
        compact ? "h-full w-full" : "w-[172px] shrink-0 sm:w-[224px] lg:w-[244px]"
      }`}
    >
      {/* Image Area — consistent 1:1 ratio on airy white surface */}
      <div
        ref={imageRef}
        className="relative aspect-square w-full overflow-hidden bg-white dark:bg-slate-900/60"
      >
        {productImage}
        {featuredBadge}
        {bestSellerBadge}
        {discountBadge}
        {flashSaleStrip}
        {outOfStockOverlay}

        {/* Touch-friendly Wishlist button (always visible on mobile, subtle on desktop) */}
        <button
          onClick={handleWishlistToggle}
          type="button"
          aria-label={isWishlisted ? t("remove_from_wishlist") : t("add_to_wishlist")}
          title={isWishlisted ? t("remove_from_wishlist") : t("add_to_wishlist")}
          disabled={wishlistToggle.isPending || wishlistRemove.isPending}
          className={`absolute bottom-2 right-2 z-20 flex h-8 w-8 items-center justify-center rounded-full border border-border/80 bg-card/95 shadow-sm transition-all sm:opacity-0 sm:group-hover:opacity-100 ${
            isWishlisted ? "!opacity-100 border-red-200" : ""
          } ${isInStock && product.flash_sale ? "bottom-7" : "bottom-2"}`}
        >
          <Heart
            className={`h-3.5 w-3.5 ${
              isWishlisted
                ? "fill-red-500 text-red-500"
                : "text-muted-foreground"
            }`}
          />
        </button>

        {/* Desktop quick-view hint */}
        <div className="pointer-events-none absolute bottom-2 left-2 z-20 hidden items-center opacity-0 transition-opacity duration-200 sm:flex sm:group-hover:opacity-100">
          <span className="flex h-7 w-7 items-center justify-center rounded-full border bg-card/95 shadow-sm">
            <Eye className="h-3.5 w-3.5 text-muted-foreground" />
          </span>
        </div>
      </div>

      {/* Info Section */}
      <div className="flex flex-1 flex-col justify-between gap-1.5 p-2.5 sm:p-3">
        <div className="space-y-1">
          {brandName && (
            <p className="truncate text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
              {brandName}
            </p>
          )}

          <h3 className="line-clamp-2 min-h-[2rem] text-xs font-semibold leading-snug text-foreground sm:min-h-[2.25rem] sm:text-[13px]">
            {product.name}
          </h3>

          <StarRating rating={ratingNum} count={reviewCount} />

          {sellerName && (
            <p className="flex items-center gap-1 truncate text-[11px] text-muted-foreground">
              <Store className="h-3 w-3 shrink-0 text-primary/70" />
              <span className="truncate">{sellerName}</span>
            </p>
          )}

          <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
            {stockLabel}
            {hasFreeShipping && (
              <span className="inline-flex items-center gap-0.5 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                <Truck className="h-2.5 w-2.5" />
                Ücretsiz Kargo
              </span>
            )}
            {!hasFreeShipping && deliveryTimeText && (
              <span className="inline-flex items-center gap-0.5 truncate text-[10px] text-muted-foreground">
                <Truck className="h-2.5 w-2.5 shrink-0" />
                <span className="truncate">{deliveryTimeText}</span>
              </span>
            )}
            {hasMultipleVariants && (
              <span className="inline-flex items-center gap-0.5 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <Layers className="h-2.5 w-2.5" />
                {variantCount} Seçenek
              </span>
            )}
          </div>
        </div>

        <div className="flex items-end justify-between gap-1.5 border-t border-border/50 pt-2">
          {priceDisplay}
          {cartIconButton}
        </div>
      </div>
    </Link>
  );
}
