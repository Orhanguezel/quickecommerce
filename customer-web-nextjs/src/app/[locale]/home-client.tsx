"use client";

import type { Product, Slider } from "@/modules/product/product.type";
import type { Category } from "@/modules/site/site.type";
import type { FlashDeal } from "@/modules/flash-deal/flash-deal.type";
import type { Banner } from "@/modules/banner/banner.type";
import type { BlogPost } from "@/modules/blog/blog.type";
import { HeroSlider } from "@/components/home/hero-slider";
import { CategorySection } from "@/components/home/category-section";
import { ProductSection } from "@/components/home/product-section";
import { ProductCard } from "@/components/product/product-card";
import { SectionHeader } from "@/components/home/section-header";
import { NewsletterSection } from "@/components/home/newsletter-section";
import { TopStoresSection } from "@/components/home/top-stores-section";
import { CountdownTimer } from "@/components/home/countdown-timer";
import { InfiniteProductsSection } from "@/components/home/infinite-products-section";
import { RecentlyViewedSection } from "@/components/home/recently-viewed-section";
import { BannerSlot } from "@/components/home/banner-section";
import { PersonalAssistantSection } from "@/components/home/personal-assistant-section";
import { useThemeConfig } from "@/modules/theme/use-theme-config";
import { useBannerQuery, useBannerSlotsQuery } from "@/modules/banner/banner.action";
import { Link } from "@/i18n/routing";
import Image from "next/image";
import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import { Zap } from "lucide-react";
import { useAuthStore } from "@/stores/auth-store";
import { trackFunnelEvent } from "@/lib/funnel-tracker";
import {
  isBuyPayCampaignCategory,
  isDisplayableProductCategory,
  sortCategoriesForNavigation,
} from "@/modules/site/category-utils";

const SEEN_HOME_SECTIONS = new Set<string>();

function TrackedHomeSection({
  sectionKey,
  isMobile,
  children,
}: {
  sectionKey: string;
  isMobile: boolean;
  children: ReactNode;
}) {
  const ref = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    const el = ref.current;
    if (!el || typeof IntersectionObserver === "undefined") return;
    const dedupeKey = `${sectionKey}:${isMobile ? "mobile" : "desktop"}`;
    if (SEEN_HOME_SECTIONS.has(dedupeKey)) return;

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          if (!SEEN_HOME_SECTIONS.has(dedupeKey)) {
            SEEN_HOME_SECTIONS.add(dedupeKey);
            trackFunnelEvent({
              event: "home_section_view",
              block_type: sectionKey,
              meta: {
                section_key: sectionKey,
                viewport: isMobile ? "mobile" : "desktop",
              },
            });
          }
          observer.disconnect();
        }
      },
      { threshold: 0.25 }
    );

    observer.observe(el);
    return () => observer.disconnect();
  }, [sectionKey, isMobile]);

  return (
    <div ref={ref} data-home-section={sectionKey}>
      {children}
    </div>
  );
}

const DEFAULT_MOBILE_PRIORITY: HomeSectionKey[] = [
  "slider",
  "flash_sale_products",
  "flash_sale",
  "product_featured",
  "product_top_selling",
  "category",
  "banner_section",
  "product_latest",
  "popular_product_section",
  "top_stores_section",
  "recently_viewed_section",
  "blog_section",
  "all_products_section",
  "newsletters_section",
];

function FlashSaleProductsCarousel({ 
  products, 
  scrollRef 
}: { 
  products: Product[]; 
  scrollRef: React.RefObject<HTMLDivElement | null>;
}) {
  if (!products.length) return null;
  return (
    <div className="relative">
      <div 
        ref={scrollRef} 
        className="flex gap-2.5 overflow-x-auto pb-2 scrollbar-hide"
      >
        {products.map((product) => (
          <ProductCard key={product.id} product={product} />
        ))}
      </div>
    </div>
  );
}

interface HomeData {
  sliders: Slider[];
  categories: Category[];
  featured: Product[];
  newArrivals: Product[];
  bestSelling: Product[];
  trending: Product[];
  flashDeals: FlashDeal[];
  topDeals: Product[];
  popular: Product[];
  blogs: BlogPost[];
}

interface HomeTranslations {
  site_h1: string;
  featured_title: string;
  featured_subtitle: string;
  new_arrivals_title: string;
  new_arrivals_subtitle: string;
  best_selling_title: string;
  best_selling_subtitle: string;
  trending_title: string;
  trending_subtitle: string;
  top_deals_title: string;
  top_deals_subtitle: string;
  popular_title: string;
  popular_subtitle: string;
  categories_title: string;
  categories_subtitle: string;
  top_stores_title: string;
  newsletter_title: string;
  newsletter_subtitle: string;
  blog_title: string;
  blog_subtitle: string;
  recently_viewed_title: string;
  recently_viewed_subtitle: string;
}

interface HomePageClientProps {
  data: HomeData;
  translations: HomeTranslations;
}

type HomeSectionKey =
  | "slider"
  | "category"
  | "flash_sale"
  | "flash_sale_products"
  | "product_featured"
  | "banner_section"
  | "product_latest"
  | "product_top_selling"
  | "popular_product_section"
  | "blog_section"
  | "top_stores_section"
  | "newsletters_section"
  | "all_products_section"
  | "recently_viewed_section";

interface HomeLayoutBlock {
  id?: string;
  type: HomeSectionKey;
  instance?: number;
  enabled_disabled?: "on" | "off";
  device_visibility?: "all" | "desktop" | "mobile";
  target_audience?: "all" | "guest" | "authenticated";
  config?: {
    banner_span?: 4 | 6 | 12;
    flash_sale_span?: 4 | 6 | 12;
    blog_span?: 4 | 6 | 12;
    top_stores_span?: 4 | 6 | 12;
  };
}

function normalizeHeroCategoryOrder(blocks: HomeLayoutBlock[]): HomeLayoutBlock[] {
  const sliderIndex = blocks.findIndex(
    (block) => block.type === "slider" && block.enabled_disabled !== "off"
  );
  if (sliderIndex <= 0) return blocks;

  const categoryBlocksBeforeSlider = blocks
    .map((block, index) => ({ block, index }))
    .filter(
      ({ block, index }) =>
        index < sliderIndex && block.type === "category" && block.enabled_disabled !== "off"
    );

  if (!categoryBlocksBeforeSlider.length) return blocks;

  const movedIndexes = new Set(categoryBlocksBeforeSlider.map(({ index }) => index));
  const normalized = blocks.filter((_, index) => !movedIndexes.has(index));
  const normalizedSliderIndex = normalized.findIndex(
    (block) => block.type === "slider" && block.enabled_disabled !== "off"
  );

  normalized.splice(
    normalizedSliderIndex + 1,
    0,
    ...categoryBlocksBeforeSlider.map(({ block }) => block)
  );

  return normalized;
}

function normalizeRecentlyViewedAfterFlash(blocks: HomeLayoutBlock[]): HomeLayoutBlock[] {
  const flashSaleIndex = blocks.findIndex(
    (block) => block.type === "flash_sale_products" && block.enabled_disabled !== "off"
  );
  if (flashSaleIndex === -1) return blocks;

  const hasRecentlyViewedBlock = blocks.some((block) => block.type === "recently_viewed_section");
  const recentlyViewedBlocks = blocks
    .map((block, index) => ({ block, index }))
    .filter(
      ({ block, index }) =>
        index !== flashSaleIndex &&
        block.type === "recently_viewed_section" &&
        block.enabled_disabled !== "off"
    );

  if (!recentlyViewedBlocks.length) {
    if (hasRecentlyViewedBlock) return blocks;

    const normalized = [...blocks];
    normalized.splice(flashSaleIndex + 1, 0, {
      id: "recently_viewed_section__auto",
      type: "recently_viewed_section",
      instance: 1,
      enabled_disabled: "on",
    });
    return normalized;
  }

  const movedIndexes = new Set(recentlyViewedBlocks.map(({ index }) => index));
  const normalized = blocks.filter((_, index) => !movedIndexes.has(index));
  const normalizedFlashSaleIndex = normalized.findIndex(
    (block) => block.type === "flash_sale_products" && block.enabled_disabled !== "off"
  );

  normalized.splice(
    normalizedFlashSaleIndex + 1,
    0,
    ...recentlyViewedBlocks.map(({ block }) => block)
  );

  return normalized;
}

function normalizeHomeBlockOrder(blocks: HomeLayoutBlock[]): HomeLayoutBlock[] {
  return normalizeRecentlyViewedAfterFlash(normalizeHeroCategoryOrder(blocks));
}

function getFlashDealProductsHref(deal: FlashDeal): string {
  const fallback = `/urunler?flash_sale_id=${deal.id}`;
  const rawUrl = deal.button_url?.trim();

  if (!rawUrl) return fallback;

  const appendFlashSaleId = (pathWithQuery: string) => {
    const [path, query = ""] = pathWithQuery.split("?");
    const normalizedPath = path.replace(/^\/(tr|en)(?=\/)/, "") || "/urunler";

    if (normalizedPath !== "/urunler") {
      return pathWithQuery;
    }

    const params = new URLSearchParams(query);
    params.set("flash_sale_id", String(deal.id));
    return `${normalizedPath}?${params.toString()}`;
  };

  if (/^https?:\/\//i.test(rawUrl)) {
    try {
      const url = new URL(rawUrl);
      if (url.hostname === "sportoonline.com" || url.hostname === "www.sportoonline.com") {
        return appendFlashSaleId(`${url.pathname}${url.search}`);
      }
    } catch {
      return fallback;
    }
    return rawUrl;
  }

  return appendFlashSaleId(rawUrl);
}

export function HomePageClient({ data, translations: t }: HomePageClientProps) {
  const { homeConfig } = useThemeConfig();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const { banners, isPending: isBannerLoading } = useBannerQuery();
  const { placements: slotPlacements } = useBannerSlotsQuery();
  const [isMobileViewport, setIsMobileViewport] = useState(false);

  useEffect(() => {
    const mq = window.matchMedia("(max-width: 767px)");
    const update = () => setIsMobileViewport(mq.matches);
    update();
    mq.addEventListener("change", update);
    return () => mq.removeEventListener("change", update);
  }, []);

  const hasExplicitSlotPlacements = Object.values(slotPlacements).some(
    (items) => Array.isArray(items) && items.length > 0
  );
  const hasHeroSideCards = (slotPlacements.hero_side_cards?.length ?? 0) > 0;

  const mobileQuickCategories = useMemo(() => {
    return data.categories
      .filter((cat) => cat.parent_id === null)
      .filter((cat) => !isBuyPayCampaignCategory(cat))
      .filter(isDisplayableProductCategory)
      .sort(sortCategoriesForNavigation)
      .slice(0, 12);
  }, [data.categories]);

  const flashSaleProductsScrollRef = useRef<HTMLDivElement>(null);

  const scrollFlashSaleProducts = (direction: "left" | "right") => {
    if (!flashSaleProductsScrollRef.current) return;
    const amount = 260;
    flashSaleProductsScrollRef.current.scrollBy({
      left: direction === "left" ? -amount : amount,
      behavior: "smooth",
    });
  };
  const orderedFlashDeals = [...data.flashDeals].sort((a, b) => a.id - b.id);
  const orderedBlogs = [...data.blogs].sort((a, b) => {
    const featuredA = Number(
      (a as BlogPost & { is_featured?: number | boolean; featured?: number | boolean })
        .is_featured ||
        (a as BlogPost & { featured?: number | boolean }).featured ||
        0
    );
    const featuredB = Number(
      (b as BlogPost & { is_featured?: number | boolean; featured?: number | boolean })
        .is_featured ||
        (b as BlogPost & { featured?: number | boolean }).featured ||
        0
    );
    if (featuredA !== featuredB) return featuredB - featuredA;
    const dateA = Date.parse(a.created_at || "");
    const dateB = Date.parse(b.created_at || "");
    return (Number.isFinite(dateB) ? dateB : 0) - (Number.isFinite(dateA) ? dateA : 0);
  });
  const baseDesktopBlocks: HomeLayoutBlock[] =
    (homeConfig.layoutBlocks as HomeLayoutBlock[])?.length
      ? (homeConfig.layoutBlocks as HomeLayoutBlock[])
      : ((homeConfig.sectionOrder as HomeSectionKey[]) || []).map((type, idx) => ({
          id: `${type}__fallback_${idx}`,
          type,
          instance: 1,
        }));

  const customMobileBlocks = (homeConfig.mobileLayoutBlocks as HomeLayoutBlock[]) || [];

  const orderedBlocks = useMemo(() => {
    const sourceBlocks = isMobileViewport
      ? customMobileBlocks.length > 0
        ? customMobileBlocks
        : [...baseDesktopBlocks].sort((a, b) => {
            const idxA = DEFAULT_MOBILE_PRIORITY.indexOf(a.type);
            const idxB = DEFAULT_MOBILE_PRIORITY.indexOf(b.type);
            return (idxA === -1 ? 99 : idxA) - (idxB === -1 ? 99 : idxB);
          })
      : normalizeHomeBlockOrder(baseDesktopBlocks);

    return sourceBlocks.filter((block) => {
      if (block.device_visibility === "desktop" && isMobileViewport) return false;
      if (block.device_visibility === "mobile" && !isMobileViewport) return false;
      if (block.target_audience === "guest" && isAuthenticated) return false;
      if (block.target_audience === "authenticated" && !isAuthenticated) return false;
      return true;
    });
  }, [baseDesktopBlocks, customMobileBlocks, isMobileViewport, isAuthenticated]);

  const repeatableTypes: HomeSectionKey[] = ["flash_sale", "banner_section", "blog_section"];

  const resolveByInstance = <T,>(list: T[], instance?: number): T | null => {
    const index = Math.max(1, Number(instance || 1)) - 1;
    return list[index] ?? null;
  };

  const resolveBannerSpan = (block: HomeLayoutBlock): 4 | 6 | 12 => {
    const raw = Number(block.config?.banner_span);
    if (raw === 6) return 6;
    if (raw === 12) return 12;
    return 4;
  };

  const resolveFlashSaleSpan = (block: HomeLayoutBlock): 4 | 6 | 12 => {
    const raw = Number(block.config?.flash_sale_span);
    if (raw === 4) return 4;
    if (raw === 12) return 12;
    return 6;
  };

  const resolveBlogSpan = (block: HomeLayoutBlock): 4 | 6 | 12 => {
    const raw = Number(block.config?.blog_span);
    if (raw === 4) return 4;
    if (raw === 6) return 6;
    return 12;
  };

  const resolveTopStoresSpan = (block: HomeLayoutBlock): 4 | 6 | 12 => {
    const raw = Number(block.config?.top_stores_span);
    if (raw === 4) return 4;
    if (raw === 6) return 6;
    return 12;
  };

  const spanClassMap: Record<4 | 6 | 12, string> = {
    4: "md:col-span-4",
    6: "md:col-span-6",
    12: "md:col-span-12",
  };

  const BannerGridItem = ({ banner }: { banner: Banner }) => (
    <div
      className="group overflow-hidden rounded-2xl"
      style={{ backgroundColor: banner.background_color || "#F6F9FE" }}
    >
      <div className="flex min-h-[170px] items-center">
        <div className="flex flex-1 flex-col justify-center px-6 py-6 md:px-8">
          <h3
            className="mb-1 text-lg font-bold leading-tight text-slate-950 md:text-xl"
          >
            {banner.title}
          </h3>
          {banner.description && (
            <p
              className="mb-4 line-clamp-2 text-xs text-slate-800 md:text-sm"
            >
              {banner.description}
            </p>
          )}
          {banner.redirect_url && (
            <div>
              <Link
                href={banner.redirect_url}
                className="inline-flex items-center rounded-full bg-blue-800 px-5 py-2 text-sm font-semibold text-white transition-opacity hover:opacity-90"
              >
                {banner.button_text || "Shop Now"}
              </Link>
            </div>
          )}
        </div>
        <div className="relative hidden h-[150px] w-[180px] shrink-0 md:block">
          <Image
            src={banner.thumbnail_image || "/images/banner-illustration.png"}
            alt={banner.title}
            width={180}
            height={150}
            className="absolute inset-0 h-full w-full object-contain object-right-bottom"
            sizes="180px"
          />
        </div>
      </div>
    </div>
  );

  const getFlashDealDiscountLabel = (deal: FlashDeal): string => {
    const amount = Number(deal.discount_amount ?? 0);
    if (!amount) return "";
    if (deal.discount_type === "percentage") return `%${Math.round(amount)} INDIRIM`;
    return `${Number.isInteger(amount) ? amount : amount.toFixed(2)} TL INDIRIM`;
  };

  const FlashSaleGridItem = ({ deal }: { deal: FlashDeal }) => {
    const discountLabel = getFlashDealDiscountLabel(deal);
    return (
      <div
        className="group relative overflow-hidden rounded-xl min-h-[200px] sm:min-h-[240px]"
        style={{ backgroundColor: deal.background_color || "#ffffff" }}
      >
        {/* Cover image with gradient overlay */}
        {deal.cover_image_url ? (
          <div className="absolute inset-0">
            <Image
              src={deal.cover_image_url}
              alt={deal.title}
              width={640}
              height={320}
              className="absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
            />
            <div
              className="absolute inset-0"
              style={{
                background: `linear-gradient(135deg, ${deal.background_color || "#1a1a2e"}ee 0%, ${deal.background_color || "#1a1a2e"}99 50%, ${deal.background_color || "#1a1a2e"}55 100%)`,
              }}
            />
          </div>
        ) : (
          <div
            className="absolute inset-0"
            style={{
              background: `linear-gradient(135deg, ${deal.background_color || "#1a1a2e"} 0%, ${deal.background_color || "#1a1a2e"}cc 60%, ${deal.background_color || "#1a1a2e"}88 100%)`,
            }}
          />
        )}

        {/* Discount badge */}
        {discountLabel && (
          <div className="pointer-events-none absolute right-2.5 top-2.5 z-20 sm:right-3 sm:top-3">
            <div className="rounded-full bg-[radial-gradient(circle_at_30%_20%,#fff7b1_0%,#f59e0b_40%,#dc2626_100%)] px-2.5 py-1 text-center text-[10px] font-black tracking-[0.06em] text-white shadow-[0_10px_24px_rgba(220,38,38,0.45)] ring-2 ring-white/90 sm:px-4 sm:py-2 sm:text-sm">
              {discountLabel}
            </div>
          </div>
        )}

        {/* Content */}
        <div className="relative z-[1] flex h-full min-h-[200px] flex-col items-center gap-3 p-4 sm:min-h-[240px] sm:flex-row sm:items-center sm:p-5">
          {/* Product image */}
          {deal.image_url && (
            <div className="relative h-[120px] w-[120px] shrink-0 drop-shadow-lg sm:h-[170px] sm:w-[140px]">
              <Image
                src={deal.image_url}
                alt={deal.title}
                width={140}
                height={170}
                className="absolute inset-0 h-full w-full object-contain transition-transform duration-300 group-hover:scale-110"
              />
            </div>
          )}

          {/* Info column */}
          <div className="flex min-w-0 flex-1 flex-col items-center gap-2.5 text-center sm:items-start sm:text-left">
            <h3
              className="line-clamp-2 text-lg font-bold tracking-wide sm:text-xl"
              style={{ color: deal.title_color || "#ffffff" }}
            >
              {deal.title}
            </h3>

            <CountdownTimer
              endTime={deal.end_time}
              bgColor={deal.timer_bg_color}
              textColor={deal.timer_text_color}
              labelColor={deal.title_color}
            />

            {deal.button_text && (
              <Link href={getFlashDealProductsHref(deal)}>
                <span
                  className="mt-1 inline-block rounded-lg px-4 py-2.5 text-sm font-semibold tracking-wide shadow-lg transition-all duration-200 hover:shadow-xl hover:brightness-110 sm:px-5 sm:py-2.5"
                  style={{
                    backgroundColor: deal.button_bg_color || "#1A73E8",
                    color: deal.button_text_color || "#ffffff",
                  }}
                >
                  {deal.button_text}
                </span>
              </Link>
            )}
          </div>
        </div>
      </div>
    );
  };

  const BlogGridItem = ({ post }: { post: BlogPost }) => (
    <Link
      href={`/blog/${post.slug}`}
      className="group flex flex-col overflow-hidden rounded-lg border bg-card transition-shadow hover:shadow-md"
    >
      <div className="relative h-[145px] w-full overflow-hidden bg-muted">
        {post.image_url ? (
          <Image
            src={post.image_url}
            alt={post.title}
            width={384}
            height={145}
            sizes="(max-width: 768px) calc(100vw - 32px), 384px"
            className="absolute inset-0 h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
          />
        ) : null}
      </div>
      <div className="p-3">
        <h3 className="line-clamp-2 text-sm font-semibold leading-snug group-hover:text-primary">
          {post.title}
        </h3>
        <p className="mt-1 text-xs text-muted-foreground">{post.created_at}</p>
      </div>
    </Link>
  );

  const renderSingleSection = (block: HomeLayoutBlock) => {
    switch (block.type) {
      case "slider":
        return (
          <>
            {homeConfig.isSliderEnabled ? (
              hasHeroSideCards ? (
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-12 lg:gap-4">
                  <div className="lg:col-span-8">
                    <HeroSlider sliders={data.sliders} />
                  </div>
                  <div className="lg:col-span-4">
                    <BannerSlot slotKey="hero_side_cards" layout="hero-side" />
                  </div>
                </div>
              ) : (
                <HeroSlider sliders={data.sliders} />
              )
            ) : (
              <BannerSlot slotKey="hero_side_cards" layout="hero-side" />
            )}
            <BannerSlot slotKey="above_categories" />
            {isMobileViewport && (
              <>
                <PersonalAssistantSection />
                <BannerSlot slotKey="below_assistant" />
              </>
            )}
          </>
        );
      case "category":
        return (
          <>
            {homeConfig.isCategoriesEnabled && data.categories.length > 0 ? (
              <section className="rounded-lg border bg-card p-4">
                <SectionHeader
                  title={homeConfig.categoriesTitle || t.categories_title}
                  subtitle={homeConfig.categoriesSubtitle || t.categories_subtitle}
                />
                <CategorySection categories={data.categories} />
              </section>
            ) : null}
            <BannerSlot slotKey="below_categories" />
            {!isMobileViewport && (
              <>
                <PersonalAssistantSection />
                <BannerSlot slotKey="below_assistant" />
              </>
            )}
          </>
        );
      case "flash_sale":
        return null;
      case "flash_sale_products":
        return (
          <>
            <BannerSlot slotKey="promo_showcase" />
            {homeConfig.isFlashSaleProductsEnabled && data.topDeals.length > 0 ? (
              <section>
                <SectionHeader
                  title={homeConfig.flashSaleProductsTitle || t.top_deals_title}
                  subtitle={homeConfig.flashSaleProductsSubtitle}
                  onPrev={() => scrollFlashSaleProducts("left")}
                  onNext={() => scrollFlashSaleProducts("right")}
                />
                <FlashSaleProductsCarousel
                  products={data.topDeals}
                  scrollRef={flashSaleProductsScrollRef}
                />
              </section>
            ) : null}
          </>
        );
      case "product_featured":
        return (
          <>
            <BannerSlot slotKey="above_personal_recs" />
            {homeConfig.isFeaturedEnabled ? (
              <ProductSection
                title={homeConfig.featuredTitle || t.featured_title}
                subtitle={homeConfig.featuredSubtitle || t.featured_subtitle}
                products={data.featured}
                analyticsBlockType="homepage_featured"
              />
            ) : null}
          </>
        );
      case "banner_section":
        return null;
      case "product_latest":
        return homeConfig.isLatestEnabled ? (
          <ProductSection
            title={homeConfig.latestTitle || t.new_arrivals_title}
            subtitle={homeConfig.latestSubtitle || t.new_arrivals_subtitle}
            products={data.newArrivals}
          />
        ) : null;
      case "product_top_selling":
        return (
          <>
            <BannerSlot slotKey="between_product_groups" />
            {homeConfig.isTopSellingEnabled ? (
              <ProductSection
                title={homeConfig.topSellingTitle || t.best_selling_title}
                subtitle={homeConfig.topSellingSubtitle || t.best_selling_subtitle}
                products={data.bestSelling}
              />
            ) : null}
          </>
        );
      case "popular_product_section":
        return homeConfig.isPopularEnabled ? (
          <ProductSection
            title={homeConfig.popularTitle || t.popular_title}
            subtitle={homeConfig.popularSubtitle || t.popular_subtitle}
            products={data.popular}
          />
        ) : null;
      case "top_stores_section":
        return (
          <>
            <BannerSlot slotKey="before_brands_stores" />
            {homeConfig.isTopStoresEnabled ? (
              <section className="grid grid-cols-1 gap-4 md:grid-cols-12">
                <div className={spanClassMap[resolveTopStoresSpan(block)]}>
                  <TopStoresSection title={homeConfig.topStoresTitle || t.top_stores_title} />
                </div>
              </section>
            ) : null}
            <BannerSlot slotKey="after_brands_stores" />
          </>
        );
      case "blog_section":
        return null;
      case "newsletters_section":
        return homeConfig.isNewsletterEnabled ? (
          <NewsletterSection
            title={homeConfig.newsletterTitle || t.newsletter_title}
            subtitle={homeConfig.newsletterSubtitle || t.newsletter_subtitle}
          />
        ) : null;
      case "all_products_section":
        return homeConfig.isAllProductsEnabled ? (
          <InfiniteProductsSection
            title={homeConfig.allProductsTitle}
            categories={data.categories}
          />
        ) : null;
      case "recently_viewed_section":
        return (
          <RecentlyViewedSection
            title={homeConfig.recentlyViewedTitle || t.recently_viewed_title}
            subtitle={homeConfig.recentlyViewedSubtitle || t.recently_viewed_subtitle}
            maxItems={8}
          />
        );
      default:
        return null;
    }
  };

  const renderRepeatableGroup = (
    type: "flash_sale" | "banner_section" | "blog_section",
    blocks: HomeLayoutBlock[],
    key: string
  ) => {
    const activeBlocks = blocks.filter((block) => block.enabled_disabled !== "off");
    if (!activeBlocks.length) return null;

    if (type === "flash_sale") {
      if (!homeConfig.isFlashSaleEnabled || orderedFlashDeals.length === 0) return null;
      const deals = activeBlocks
        .map((block) => {
          const deal = resolveByInstance(orderedFlashDeals, block.instance);
          if (!deal) return null;
          return {
            deal,
            span: resolveFlashSaleSpan(block),
            key: block.id || `flash_${block.instance || 1}`,
          };
        })
        .filter(
          (item): item is { deal: FlashDeal; span: 4 | 6 | 12; key: string } =>
            Boolean(item)
        );
      if (!deals.length) return null;

      const sectionTitle = homeConfig.flashSaleTitle || t.top_deals_title;
      const sectionSubtitle = homeConfig.flashSaleSubtitle || t.top_deals_subtitle;

      return (
        <section key={key} className="space-y-4">
          <div className="mb-6 flex items-end justify-between">
            <div className="flex items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-red-600 to-orange-500 shadow-sm">
                <Zap className="h-5 w-5 fill-white text-white" />
              </span>
              <div>
                <h2 className="text-xl font-semibold tracking-tight">{sectionTitle}</h2>
                {sectionSubtitle && (
                  <p className="mt-1 text-sm text-muted-foreground">{sectionSubtitle}</p>
                )}
              </div>
            </div>
          </div>
          <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
            {deals.map((item) => (
              <div key={`flash_${item.key}_${item.deal.id}`} className={spanClassMap[item.span]}>
                <FlashSaleGridItem deal={item.deal} />
              </div>
            ))}
          </div>
        </section>
      );
    }

    if (type === "blog_section") {
      if (!homeConfig.isBlogEnabled || orderedBlogs.length === 0) return null;
      const blogItems = activeBlocks
        .map((block) => {
          const blog = resolveByInstance(orderedBlogs, block.instance);
          if (!blog) return null;
          return {
            blog,
            span: resolveBlogSpan(block),
            key: block.id || `blog_${block.instance || 1}`,
          };
        })
        .filter(
          (item): item is { blog: BlogPost; span: 4 | 6 | 12; key: string } => Boolean(item)
        );
      if (!blogItems.length) return null;

      return (
        <section key={key} className="space-y-4">
          <SectionHeader
            title={homeConfig.blogTitle || t.blog_title}
            subtitle={homeConfig.blogSubtitle || t.blog_subtitle}
          />
          <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
            {blogItems.map((item) => (
              <div key={`blog_${item.key}_${item.blog.id}`} className={spanClassMap[item.span]}>
                <BlogGridItem post={item.blog} />
              </div>
            ))}
          </div>
        </section>
      );
    }

    if (!homeConfig.isBannerEnabled) return null;
    const bannerItems = activeBlocks
      .map((block) => {
        const banner = resolveByInstance(banners, block.instance);
        if (!banner) return null;
        return {
          banner,
          span: resolveBannerSpan(block),
          key: block.id || `banner_${block.instance || 1}`,
        };
      })
      .filter(
        (item): item is { banner: Banner; span: 4 | 6 | 12; key: string } =>
          Boolean(item)
      );

    if (type === "banner_section" && hasExplicitSlotPlacements) {
      return null;
    }

    if (isBannerLoading && bannerItems.length === 0) {
      return (
        <section key={key}>
          <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
            {activeBlocks.map((block, idx) => (
              <div
                key={`banner_skeleton_${block.id || idx}`}
                className={`h-[170px] animate-pulse rounded-2xl bg-muted ${spanClassMap[resolveBannerSpan(block)]}`}
              />
            ))}
          </div>
        </section>
      );
    }

    if (!bannerItems.length) return null;

    return (
      <section key={key}>
        <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
          {bannerItems.map((item) => (
            <div key={`banner_${item.key}_${item.banner.id}`} className={spanClassMap[item.span]}>
              <BannerGridItem banner={item.banner} />
            </div>
          ))}
        </div>
      </section>
    );
  };

  const renderedBlocks: ReactNode[] = [];
  for (let i = 0; i < orderedBlocks.length; i += 1) {
    const current = orderedBlocks[i];
    if (current?.enabled_disabled === "off") {
      continue;
    }
    if (current && repeatableTypes.includes(current.type)) {
      const group: HomeLayoutBlock[] = [current];
      while (
        i + 1 < orderedBlocks.length &&
        orderedBlocks[i + 1] &&
        orderedBlocks[i + 1].type === current.type
      ) {
        group.push(orderedBlocks[i + 1]);
        i += 1;
      }
      renderedBlocks.push(
        <TrackedHomeSection
          key={`${current.type}_${group[0]?.id || i}`}
          sectionKey={current.type}
          isMobile={isMobileViewport}
        >
          {renderRepeatableGroup(
            current.type as "flash_sale" | "banner_section" | "blog_section",
            group,
            `${current.type}_${group[0]?.id || i}`
          )}
        </TrackedHomeSection>
      );
      continue;
    }
    renderedBlocks.push(
      <TrackedHomeSection
        key={current.id || `${current.type}_${current.instance || 1}_${i}`}
        sectionKey={current.type}
        isMobile={isMobileViewport}
      >
        {renderSingleSection(current)}
      </TrackedHomeSection>
    );
  }

  return (
    <div className="bg-surface-page/70 dark:bg-background">
      <div className="container space-y-4 py-3 sm:space-y-5 sm:py-4">
        <h1 className="sr-only">{t.site_h1}</h1>
        {mobileQuickCategories.length > 0 && (
          <nav
            aria-label="Hızlı kategori erişimi"
            className="flex snap-x snap-mandatory gap-2 overflow-x-auto pb-1 scrollbar-hide md:hidden"
          >
            <Link
              href="/urunler"
              className="shrink-0 snap-start rounded-full bg-brand-forest px-3.5 py-1.5 text-xs font-bold text-brand-forest-foreground shadow-sm"
            >
              Tümü
            </Link>
            {mobileQuickCategories.map((cat) => (
              <Link
                key={cat.id}
                href={`/kategori/${cat.category_slug}`}
                className="shrink-0 snap-start rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-semibold text-foreground shadow-sm transition-colors active:border-primary active:text-primary"
              >
                {cat.category_name}
              </Link>
            ))}
          </nav>
        )}
        {renderedBlocks}
        <BannerSlot slotKey="page_bottom" />
      </div>
    </div>
  );
}
