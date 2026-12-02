import type { ReactNode } from "react";
import Image from "next/image";
import { Heart, Headphones, MapPin, Package } from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import type { OrderDetail } from "@/modules/order/order.type";
import styles from "./order-center.module.css";

const accountLinks = [
  { href: ROUTES.ORDERS, label: "Siparişlerim", icon: Package },
  { href: ROUTES.ADDRESSES, label: "Adreslerim", icon: MapPin },
  { href: ROUTES.WISHLIST, label: "Favorilerim", icon: Heart },
  { href: ROUTES.SUPPORT, label: "Destek", icon: Headphones },
];

export function OrderCenterLayout({ children }: { children: ReactNode }) {
  return (
    <div className={styles.workspace}>
      <div className={styles.frame}>
        <nav className={styles.navigation} aria-label="Hesabım menüsü">
          <Link href={ROUTES.PROFILE} className="mb-4 text-2xl font-bold tracking-tight">Hesabım</Link>
          <div className="grid gap-1">
            {accountLinks.map(({ href, label, icon: Icon }) => (
              <Link key={href} href={href} aria-current={href === ROUTES.ORDERS ? "page" : undefined} className="hover:bg-white/70">
                <Icon className="size-5 shrink-0" aria-hidden="true" />
                {label}
              </Link>
            ))}
          </div>
        </nav>
        <div className={styles.content}>{children}</div>
      </div>
    </div>
  );
}

export function OrderProductThumb({ item }: { item: OrderDetail }) {
  return (
    <div className={styles.thumb}>
      {item.product_image_url ? (
        <Image src={item.product_image_url} alt="" fill sizes="(max-width: 720px) 80px, 170px" unoptimized className="object-contain p-1" />
      ) : <Package className="size-7 opacity-60" aria-hidden="true" />}
    </div>
  );
}

export function repurchaseHref(item: OrderDetail) {
  if (!item.product_slug || item.product_available === false) return null;
  const path = ROUTES.PRODUCT_DETAIL(item.product_slug);
  return item.product_sku ? { pathname: path, query: { yeniden: item.product_sku } } : path;
}

export function formatOrderDate(value: string | null | undefined, full = false) {
  if (!value) return "";
  const date = new Date(value.replace(/^(\d{4}-\d{2}-\d{2}) /, "$1T"));
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat("tr-TR", {
    timeZone: "Europe/Istanbul",
    day: "numeric",
    month: "long",
    ...(full ? { year: "numeric" } : {}),
  }).format(date);
}

export function formatOrderTotal(amount: number, currency = "TRY") {
  return new Intl.NumberFormat("tr-TR", { style: "currency", currency: /^[A-Z]{3}$/.test(currency) ? currency : "TRY" })
    .format(Number(amount));
}
