"use client";

import { Heart, Package, ShoppingCart, UserRound } from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { SearchBar } from "@/components/layout/search-bar";
import { useCartStore } from "@/stores/cart-store";

export function OrderAccountHeader() {
  const openCart = useCartStore(state => state.openDrawer);
  const control = "inline-flex min-h-11 items-center gap-2 rounded-md p-2 text-sm hover:bg-[#eff5f1]";
  return (
    <header className="sticky top-0 z-40 border-b border-[#dce7e0] bg-white text-[#102920]">
      <div className="mx-auto flex h-[60px] max-w-[1536px] items-center justify-between gap-2 px-4 sm:h-[76px] sm:gap-6 sm:px-7">
        <Link href={ROUTES.HOME} className="shrink-0 text-[23px] font-extrabold tracking-tight text-[#12603c] sm:text-[30px]">Sportoonline</Link>
        <SearchBar compact />
        <nav className="flex items-center gap-0 sm:gap-2" aria-label="Hesap ve alışveriş">
          <Link className={control} href={ROUTES.PROFILE} aria-label="Hesabım"><UserRound className="size-[21px]" aria-hidden="true" /><span className="hidden min-[380px]:inline">Hesabım</span></Link>
          <Link className={control} href={ROUTES.ORDERS} aria-label="Siparişlerim" title="Siparişlerim"><Package className="size-[21px]" aria-hidden="true" /><span className="hidden lg:inline">Siparişlerim</span></Link>
          <Link className={control} href={ROUTES.WISHLIST} aria-label="Favorilerim"><Heart className="size-[21px]" aria-hidden="true" /><span className="hidden lg:inline">Favorilerim</span></Link>
          <button type="button" className={control} onClick={openCart} aria-label="Sepetim"><ShoppingCart className="size-[21px]" aria-hidden="true" /><span className="hidden lg:inline">Sepetim</span></button>
        </nav>
      </div>
    </header>
  );
}
