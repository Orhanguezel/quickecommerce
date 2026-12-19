"use client";

import { useEffect, useRef } from "react";
import { Link } from "@/i18n/routing";
import { ArrowRight } from "lucide-react";
import Image from "next/image";
import { useBannerQuery, useBannerSlotsQuery } from "@/modules/banner/banner.action";
import type { Banner, BannerSlotItem, BannerSlotKey } from "@/modules/banner/banner.type";
import { trackFunnelEvent } from "@/lib/funnel-tracker";
import { useAuthStore } from "@/stores/auth-store";

const FALLBACK_IMAGE = "/images/banner-illustration.png";
const SEEN_IMPRESSIONS = new Set<string>();

function visibilityClass(device?: "all" | "desktop" | "mobile"): string {
  if (device === "desktop") return "hidden md:block";
  if (device === "mobile") return "block md:hidden";
  return "";
}

function BannerCard({
  banner,
  tall = false,
  slotKey,
  placementId,
}: {
  banner: Banner;
  tall?: boolean;
  slotKey: string;
  placementId?: number;
}) {
  const cardRef = useRef<HTMLDivElement | null>(null);
  const bgColor = banner.background_color || "#F6F9FE";
  const btnColor = banner.button_color || "#15803D";
  const btnTextColor = banner.button_text_color || "#FFFFFF";
  const btnHoverColor = banner.button_hover_color || btnColor;
  const titleColor = banner.title_color || "#1E293B";
  const descColor = banner.description_color || "#475569";
  const desktopImage = banner.thumbnail_image || FALLBACK_IMAGE;
  const mobileImage = banner.mobile_image || desktopImage;

  useEffect(() => {
    const el = cardRef.current;
    if (!el || typeof IntersectionObserver === "undefined") return;
    const dedupeKey = `${slotKey}:${banner.id}:${placementId ?? 0}`;
    if (SEEN_IMPRESSIONS.has(dedupeKey)) return;

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          if (!SEEN_IMPRESSIONS.has(dedupeKey)) {
            SEEN_IMPRESSIONS.add(dedupeKey);
            trackFunnelEvent({
              event: "banner_impression",
              block_type: slotKey,
              meta: {
                banner_id: banner.id,
                placement_id: placementId ?? null,
                slot_key: slotKey,
              },
            });
          }
          observer.disconnect();
        }
      },
      { threshold: 0.4 }
    );

    observer.observe(el);
    return () => observer.disconnect();
  }, [banner.id, placementId, slotKey]);

  const handleClick = () => {
    trackFunnelEvent({
      event: "banner_click",
      block_type: slotKey,
      meta: {
        banner_id: banner.id,
        placement_id: placementId ?? null,
        slot_key: slotKey,
        redirect_url: banner.redirect_url ?? null,
      },
    });
  };

  return (
    <div
      ref={cardRef}
      className="group overflow-hidden rounded-2xl border border-slate-200/70 shadow-sm transition-shadow hover:shadow-md"
      style={{ backgroundColor: bgColor }}
    >
      <div className={`flex flex-col sm:flex-row sm:items-center ${tall ? "min-h-[190px]" : "min-h-[160px]"}`}>
        {/* Text — left */}
        <div className="flex flex-1 flex-col justify-center px-5 py-5 md:px-7">
          <h3
            className={`mb-1 font-bold leading-tight ${tall ? "text-xl md:text-2xl" : "text-base md:text-lg"}`}
            style={{ color: titleColor }}
          >
            {banner.title}
          </h3>
          {banner.description && (
            <p
              className={`mb-4 line-clamp-2 ${tall ? "text-sm" : "text-xs md:text-sm"}`}
              style={{ color: descColor }}
            >
              {banner.description}
            </p>
          )}
          {banner.redirect_url && (
            <div>
              <Link
                href={banner.redirect_url}
                title={banner.button_text || banner.title}
                onClick={handleClick}
                className="group/btn inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold transition-opacity hover:opacity-90 md:px-5 md:text-sm"
                style={{ backgroundColor: btnColor, color: btnTextColor }}
                onMouseEnter={(e) => (e.currentTarget.style.backgroundColor = btnHoverColor)}
                onMouseLeave={(e) => (e.currentTarget.style.backgroundColor = btnColor)}
              >
                {banner.button_text || "İncele"}
                <ArrowRight className="h-4 w-4 transition-transform group-hover/btn:translate-x-1" />
              </Link>
            </div>
          )}
        </div>

        {/* Mobile image (visible on <sm) */}
        <div className="relative h-[130px] w-full shrink-0 sm:hidden">
          <Image
            src={mobileImage}
            alt={banner.title}
            fill
            className="object-contain object-center px-4 pb-3"
            sizes="100vw"
            unoptimized
          />
        </div>

        {/* Desktop/Tablet image */}
        <div
          className={`relative hidden shrink-0 sm:block ${
            tall ? "h-[190px] w-[260px]" : "h-[150px] w-[170px]"
          }`}
        >
          <Image
            src={desktopImage}
            alt={banner.title}
            fill
            className="object-contain object-right-bottom"
            sizes={tall ? "260px" : "170px"}
            unoptimized
          />
        </div>
      </div>
    </div>
  );
}

export function BannerSlot({
  slotKey,
  className = "",
  layout = "default",
}: {
  slotKey: BannerSlotKey;
  className?: string;
  layout?: "default" | "hero-side";
}) {
  const { placements, isPending } = useBannerSlotsQuery();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  if (isPending) return null;

  const rawItems: BannerSlotItem[] = placements[slotKey] ?? [];
  const items = rawItems.filter((item) => {
    if (item.target_audience === "guest" && isAuthenticated) return false;
    if (item.target_audience === "authenticated" && !isAuthenticated) return false;
    return true;
  });

  if (items.length === 0) return null;

  if (layout === "hero-side") {
    return (
      <section
        data-banner-slot={slotKey}
        aria-label={`Hero yan kampanya kartları (${slotKey})`}
        className={`grid grid-cols-2 gap-2.5 lg:grid-cols-1 lg:gap-3 ${className}`.trim()}
      >
        {items.slice(0, 2).map((item) => (
          <div key={item.placement_id} className={visibilityClass(item.device_visibility)}>
            <BannerCard
              banner={item}
              tall={false}
              slotKey={slotKey}
              placementId={item.placement_id}
            />
          </div>
        ))}
      </section>
    );
  }

  const maxCols = Math.min(3, Math.max(1, items[0]?.columns ?? items.length));
  const useMobileSnap = items.length > 1;
  const gridClass =
    items.length === 1 || maxCols === 1
      ? "grid grid-cols-1"
      : maxCols === 2 || items.length === 2
        ? useMobileSnap
          ? "flex snap-x snap-mandatory gap-3 overflow-x-auto pb-1 scrollbar-hide md:grid md:grid-cols-2 md:gap-4 md:overflow-visible md:pb-0"
          : "grid grid-cols-1 md:grid-cols-2"
        : useMobileSnap
          ? "flex snap-x snap-mandatory gap-3 overflow-x-auto pb-1 scrollbar-hide md:grid md:grid-cols-2 lg:grid-cols-3 md:gap-4 md:overflow-visible md:pb-0"
          : "grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3";

  return (
    <section
      data-banner-slot={slotKey}
      aria-label={`Kampanya bannerları (${slotKey})`}
      className={`${gridClass} gap-4 ${className}`.trim()}
    >
      {items.map((item) => (
        <div
          key={item.placement_id}
          className={`${useMobileSnap ? "w-[84vw] max-w-[330px] shrink-0 snap-start md:w-auto md:max-w-none md:shrink" : ""} ${visibilityClass(item.device_visibility)}`.trim()}
        >
          <BannerCard
            banner={item}
            tall={items.length === 1 || maxCols === 1}
            slotKey={slotKey}
            placementId={item.placement_id}
          />
        </div>
      ))}
    </section>
  );
}

interface BannerSectionProps {
  rows?: number[];
}

export function BannerSection({ rows }: BannerSectionProps = {}) {
  const { banners, isPending: isLoading } = useBannerQuery();

  if (!isLoading && banners.length === 0) return null;

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-[200px] animate-pulse rounded-2xl bg-muted" />
        <div className="grid gap-4 md:grid-cols-3">
          {[1, 2, 3].map((i) => (
            <div key={i} className="h-[170px] animate-pulse rounded-2xl bg-muted" />
          ))}
        </div>
      </div>
    );
  }

  const rowsMap = new Map<number, Banner[]>();
  const filteredBanners =
    rows && rows.length > 0
      ? banners.filter((banner) => rows.includes(banner.desktop_row ?? 1))
      : banners;

  if (!isLoading && filteredBanners.length === 0) return null;

  filteredBanners.forEach((banner) => {
    const row = banner.desktop_row ?? 1;
    const list = rowsMap.get(row) ?? [];
    list.push(banner);
    rowsMap.set(row, list);
  });

  const sortedRows = Array.from(rowsMap.entries()).sort((a, b) => a[0] - b[0]);

  return (
    <div className="space-y-4">
      {sortedRows.map(([rowNum, rowBanners]) => {
        const cols = Math.min(3, Math.max(1, rowBanners[0]?.desktop_columns ?? rowBanners.length));
        const gridClass =
          cols === 1
            ? "grid-cols-1"
            : cols === 2
              ? "grid-cols-1 md:grid-cols-2"
              : "grid-cols-1 md:grid-cols-2 lg:grid-cols-3";
        return (
          <div key={rowNum} className={`grid gap-4 ${gridClass}`}>
            {rowBanners.map((banner) => (
              <BannerCard
                key={banner.id}
                banner={banner}
                tall={cols === 1}
                slotKey={`legacy_row_${rowNum}`}
              />
            ))}
          </div>
        );
      })}
    </div>
  );
}
