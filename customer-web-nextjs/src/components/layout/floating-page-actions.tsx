"use client";

import { ChevronsUp } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";

export function FloatingPageActions({ whatsappBusinessPhone }: { whatsappBusinessPhone?: string | null }) {
  const [canScrollUp, setCanScrollUp] = useState(false);
  const locale = useLocale();
  const pathname = usePathname();
  const t = useTranslations("floating_actions");
  const isHome = pathname === `/${locale}` || pathname === `/${locale}/`;
  const whatsappUrl = isHome && whatsappBusinessPhone && /^\+[1-9]\d{7,14}$/.test(whatsappBusinessPhone)
    ? `https://wa.me/${whatsappBusinessPhone.slice(1)}`
    : null;

  useEffect(() => {
    const onScroll = () => setCanScrollUp(window.scrollY > 300);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  if (!canScrollUp && !whatsappUrl) return null;

  return (
    <div className="fixed right-6 bottom-[max(1.5rem,calc(env(safe-area-inset-bottom,0px)_+_0.75rem),var(--cookie-banner-clearance,0px),var(--theme-popup-bottom-clearance,0px))] z-40 flex flex-col items-center gap-2.5">
      {canScrollUp && (
        <button
          type="button"
          aria-label={t("scroll_top")}
          onClick={() => window.scrollTo({ top: 0, behavior: "smooth" })}
          className="flex size-11 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-lg transition-opacity hover:opacity-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        >
          <ChevronsUp className="size-5" aria-hidden="true" />
        </button>
      )}

      {whatsappUrl && (
        <a
          href={whatsappUrl}
          target="_blank"
          rel="noopener noreferrer"
          aria-label={t("whatsapp")}
          title={t("whatsapp")}
          className="flex size-14 items-center justify-center rounded-full bg-[#128c4b] text-white shadow-lg transition-colors hover:bg-[#0f7540] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#128c4b]"
        >
          <svg aria-hidden="true" className="size-7 fill-current" viewBox="0 0 24 24">
            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.463 1.065 2.876 1.213 3.074.149.199 2.095 3.2 5.076 4.487.709.306 1.262.489 1.693.625.712.227 1.36.195 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347M12.05 21.785h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.249c.002-5.448 4.435-9.881 9.888-9.881a9.82 9.82 0 0 1 6.988 2.898 9.825 9.825 0 0 1 2.893 6.991c-.002 5.448-4.436 9.881-9.885 9.881m8.413-18.29A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.893c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.682 1.447h.006c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z" />
          </svg>
        </a>
      )}
    </div>
  );
}
