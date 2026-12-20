"use client";

import { useState } from "react";
import { CalendarDays, CheckCircle2, ChevronDown, FileText, MapPin, MoreHorizontal, Package, RotateCw, Search, Star, Truck } from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { OrderCenterLayout, OrderProductThumb, formatOrderDate, formatOrderTotal, repurchaseHref } from "@/components/orders/order-center-layout";
import styles from "@/components/orders/order-center.module.css";
import { useOrderListQuery } from "@/modules/order/order.service";
import type { Order, OrderDetail } from "@/modules/order/order.type";

const tabs = [
  { id: "all", label: "Tümü" },
  { id: "shipping", label: "Yoldakiler" },
  { id: "delivered", label: "Teslim Edilenler" },
  { id: "returns", label: "İade ve İptaller" },
] as const;

function OrderCard({ order, labels }: { order: Order; labels: Record<string, string> }) {
  const details = order.order_details ?? [];
  const delivered = order.status === "delivered";
  const shipping = order.status === "shipped" || order.status === "pickup";
  const detailPath = ROUTES.ORDER_DETAIL(String(order.order_id));
  const whenDelivered = formatOrderDate(order.delivery_completed_at);

  return (
    <article className={`${styles.card} overflow-hidden`}>
      <header className={`${styles.strip} flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6`}>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
          <Link href={detailPath} className="text-xl font-bold hover:underline">#{order.order_id}</Link>
          <span className="text-sm sm:border-l sm:border-[#c5d6cd] sm:pl-4">{formatOrderDate(order.order_date, true)}</span>
        </div>
        <span className="text-base font-bold sm:text-xl">{formatOrderTotal(order.order_amount, order.order_master?.currency_code)}</span>
      </header>
      <div className="px-4 pb-2 pt-3 sm:px-6">
        <h2 className="mb-3 flex items-center gap-2 font-semibold text-[#12603c]">
          {delivered ? <CheckCircle2 className="size-5" aria-hidden="true" /> : shipping ? <Truck className="size-5" aria-hidden="true" /> : <Package className="size-5" aria-hidden="true" />}
          {shipping ? "Yolda" : labels[`status_${order.status}`] ?? order.status}{delivered && whenDelivered ? ` · ${whenDelivered}` : ""}
        </h2>
        <ul className="divide-y divide-[#dce7e0]">
          {details.map((item) => {
            const repurchase = repurchaseHref(item);
            return (
              <li key={item.id} className={`${styles.product} py-3 first:pt-0`}>
                <OrderProductThumb item={item} />
                <div className="min-w-0">
                  {item.product_slug && item.product_available !== false ? (
                    <Link href={ROUTES.PRODUCT_DETAIL(item.product_slug)} className="break-words font-semibold hover:underline">{item.product_name}</Link>
                  ) : <p className="break-words font-semibold">{item.product_name || "Ürün"}</p>}
                  {item.variant_details && <p className="mt-1 text-sm text-muted-foreground">{Object.values(item.variant_details).join(" / ")}</p>}
                </div>
                <div className={styles.productActions}>
                  {delivered && item.review_status && <span className="text-sm text-[#12603c]">Değerlendirildi</span>}
                  {delivered && !item.review_status && item.product_available !== false && (
                    <Button asChild size="sm" variant="outline" className={styles.action}>
                      <Link href={`${detailPath}?degerlendir=${item.product_id}#degerlendirme`}>
                        <Star aria-hidden="true" /> Ürünü Değerlendir
                      </Link>
                    </Button>
                  )}
                  {repurchase && delivered && <Button asChild size="sm" variant="outline" className={styles.action}><Link href={repurchase}><RotateCw aria-hidden="true" /> Tekrar Satın Al</Link></Button>}
                  {shipping && <Button asChild size="sm" className={styles.primary}><Link href={`${detailPath}#kargo-takibi`}><Truck aria-hidden="true" /> Kargo Takibi</Link></Button>}
                </div>
              </li>
            );
          })}
        </ul>
        <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-[#dce7e0] py-1 text-sm">
          <Button asChild size="sm" variant="ghost" className="gap-2"><Link href={detailPath}><FileText aria-hidden="true" /> Sipariş Detayı</Link></Button>
          {!shipping && order.status !== "cancelled" && <Button asChild size="sm" variant="ghost" className="gap-2"><Link href={`${detailPath}#kargo-takibi`}><Truck aria-hidden="true" /> Kargo Takibi</Link></Button>}
          <DropdownMenu>
            <DropdownMenuTrigger asChild><Button size="sm" variant="ghost" className="gap-2"><MoreHorizontal aria-hidden="true" /> Diğer İşlemler <ChevronDown aria-hidden="true" /></Button></DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem asChild><Link href={`${detailPath}#siparis-islemleri`}>Sipariş İşlemleri</Link></DropdownMenuItem>
              <DropdownMenuItem asChild><Link href={{ pathname: ROUTES.SUPPORT, query: { siparis: String(order.order_id) } }}>Ürün Desteği Al</Link></DropdownMenuItem>
              {delivered && <DropdownMenuItem asChild><Link href={{ pathname: detailPath, query: { islem: "hediye" } }}>Hediye Makbuzu</Link></DropdownMenuItem>}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>
    </article>
  );
}

function RepurchaseRail({ items }: { items: OrderDetail[] }) {
  if (!items.length) return null;
  return (
    <aside className={`${styles.card} p-4 sm:p-5`}>
      <h2 className="mb-4 text-xl font-bold tracking-tight">Tekrar Satın Al</h2>
      <ul className="divide-y divide-[#dce7e0]">
        {items.map(item => {
          const href = repurchaseHref(item);
          if (!href) return null;
          return (
            <li key={item.id} className="grid grid-cols-[78px_minmax(0,1fr)] items-center gap-3 py-3 first:pt-0 last:pb-0">
              <OrderProductThumb item={item} />
              <div className="min-w-0">
                <p className="mb-2 break-words text-sm font-semibold">{item.product_name}</p>
                <Button asChild size="sm" variant="outline" className={styles.action}><Link href={href}><RotateCw aria-hidden="true" /> Tekrar Al</Link></Button>
              </div>
            </li>
          );
        })}
      </ul>
    </aside>
  );
}

export function OrdersClient({ translations: t }: { translations: Record<string, string> }) {
  const [page, setPage] = useState(1);
  const [tab, setTab] = useState<(typeof tabs)[number]["id"]>("all");
  const [period, setPeriod] = useState<"3m" | "12m" | "all">("3m");
  const [input, setInput] = useState("");
  const [search, setSearch] = useState("");
  const orders = useOrderListQuery({
    page, search, period,
    status: tab === "delivered" ? "delivered" : undefined,
    group: tab === "shipping" || tab === "returns" ? tab : undefined,
  });
  const delivered = useOrderListQuery({ status: "delivered", period: "all" });
  const seen = new Set<string>();
  const repurchase = (delivered.data?.orders ?? []).flatMap(order => order.order_details ?? []).filter(item => {
    const key = `${item.product_id}:${item.product_sku}`;
    if (seen.has(key) || !repurchaseHref(item)) return false;
    seen.add(key);
    return true;
  }).slice(0, 3);

  return (
    <OrderCenterLayout>
      <div className={styles.columns}>
        <div className="min-w-0">
          <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
            <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{t.my_orders}</h1>
            <Link href={ROUTES.ADDRESSES} className="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:underline lg:hidden">
              <MapPin className="size-4" aria-hidden="true" />
              {t.addresses}
            </Link>
          </div>
          <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(145px,26%)]">
            <form className="flex min-w-0 items-center rounded-[10px] border border-[#c6d6cc] bg-white" role="search" onSubmit={(event) => {
              event.preventDefault();
              setSearch(input.trim());
              setPage(1);
            }}>
              <Search className="ml-3 size-5 shrink-0 text-[#12603c]" aria-hidden="true" />
              <input value={input} onChange={(event) => { setInput(event.target.value); if (!event.target.value) { setSearch(""); setPage(1); } }} type="search" maxLength={100} aria-label="Sipariş no veya ürün ara" placeholder="Sipariş no veya ürün ara" className="h-11 min-w-0 flex-1 bg-transparent px-3 text-sm focus:outline-none" />
              <Button type="submit" variant="ghost" size="sm" className="mr-1">Ara</Button>
            </form>
            <label className="flex items-center rounded-[10px] border border-[#c6d6cc] bg-white px-3">
              <CalendarDays className="size-5 shrink-0 text-[#12603c]" aria-hidden="true" />
              <select aria-label="Sipariş tarihi" className="h-11 w-full bg-transparent px-2 text-sm" value={period} onChange={(event) => { setPeriod(event.target.value as typeof period); setPage(1); }}>
                <option value="3m">Son 3 ay</option><option value="12m">Son 12 ay</option><option value="all">Tüm tarihler</option>
              </select>
            </label>
          </div>
          <div className="mb-5 mt-3 flex gap-1 overflow-x-auto border-b border-[#c6d6cc]" aria-label="Sipariş durumları">
            {tabs.map(({ id, label }) => (
              <button key={id} type="button" aria-pressed={tab === id}
                onClick={() => { setTab(id); setPage(1); }}
                className={`min-h-11 shrink-0 border-b-[3px] px-3 text-sm sm:px-4 ${tab === id ? "border-[#12603c] font-semibold text-[#12603c]" : "border-transparent text-muted-foreground"}`}>
                {label}
              </button>
            ))}
          </div>
          <div className="grid gap-4" aria-busy={orders.isPending}>
            {orders.isPending ? <p role="status" className={`${styles.card} p-6`}>Siparişler yükleniyor…</p> :
              orders.isError ? <div role="alert" className={`${styles.card} space-y-3 p-6`}><p>Siparişler yüklenemedi.</p><Button variant="outline" onClick={() => void orders.refetch()}>Tekrar Dene</Button></div> :
              orders.data?.orders.length ? orders.data.orders.map(order => <OrderCard key={order.order_id} order={order} labels={t} />) :
              <div className={`${styles.card} space-y-3 p-6`}><p>Bu filtrelerle sipariş bulunamadı.</p>{period !== "all" && <Button variant="outline" onClick={() => { setPeriod("all"); setPage(1); }}>Tüm Tarihleri Göster</Button>}</div>}
          </div>
          {(orders.data?.meta.last_page ?? 1) > 1 && (
            <nav className="mt-5 flex flex-wrap items-center justify-between gap-2" aria-label="Sipariş sayfaları">
              <Button variant="outline" disabled={page === 1} onClick={() => setPage(current => current - 1)}>{t.previous}</Button>
              <span className="text-sm">{page} / {orders.data?.meta.last_page}</span>
              <Button variant="outline" disabled={page >= (orders.data?.meta.last_page ?? 1)} onClick={() => setPage(current => current + 1)}>{t.next}</Button>
            </nav>
          )}
        </div>
        <RepurchaseRail items={repurchase} />
      </div>
    </OrderCenterLayout>
  );
}
