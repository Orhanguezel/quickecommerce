"use client";

import { Heart, Search, ShoppingCart, UserRound } from "lucide-react";
import { Link, useRouter } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { useCartStore } from "@/stores/cart-store";

export function OrderAccountHeader() {
  const router = useRouter();
  const openCart = useCartStore(state => state.openDrawer);
  const control = "inline-flex min-h-11 items-center gap-2 rounded-md p-2 text-sm hover:bg-[#eff5f1]";
  return (
    <header className="sticky top-0 z-40 border-b border-[#dce7e0] bg-white text-[#102920]">
      <div className="mx-auto flex h-[60px] max-w-[1536px] items-center justify-between gap-2 px-4 sm:h-[76px] sm:gap-6 sm:px-7">
        <Link href={ROUTES.HOME} className="shrink-0 text-[23px] font-extrabold tracking-tight text-[#12603c] sm:text-[30px]">Sportoonline</Link>
        <form className="hidden max-w-[710px] flex-1 items-center rounded-xl border border-[#d0ddd5] bg-[#f7faf8] sm:flex" role="search"
          onSubmit={event => {
            event.preventDefault();
            const query = String(new FormData(event.currentTarget).get("q") ?? "").trim();
            if (query) router.push(`${ROUTES.SEARCH}?q=${encodeURIComponent(query)}`);
          }}>
          <button type="submit" className="grid size-11 shrink-0 place-items-center text-[#12603c]" aria-label="Mağazada ara"><Search className="size-5" /></button>
          <input type="search" name="q" maxLength={100} aria-label="Ürün, kategori veya marka ara" placeholder="Ürün, kategori veya marka ara"
            className="h-11 min-w-0 flex-1 rounded-r-xl bg-transparent pr-3 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[#12603c]" />
        </form>
        <nav className="flex items-center gap-0 sm:gap-2" aria-label="Hesap ve alışveriş">
          <Link className={control} href={ROUTES.PROFILE} aria-label="Hesabım"><UserRound className="size-[21px]" aria-hidden="true" /><span className="hidden min-[380px]:inline">Hesabım</span></Link>
          <Link className={control} href={ROUTES.WISHLIST} aria-label="Favorilerim"><Heart className="size-[21px]" aria-hidden="true" /><span className="hidden lg:inline">Favorilerim</span></Link>
          <button type="button" className={control} onClick={openCart} aria-label="Sepetim"><ShoppingCart className="size-[21px]" aria-hidden="true" /><span className="hidden lg:inline">Sepetim</span></button>
        </nav>
      </div>
    </header>
  );
}
