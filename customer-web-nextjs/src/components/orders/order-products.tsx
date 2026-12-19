"use client";

import { useState } from "react";
import { ChevronDown, ChevronUp, Star } from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { Button } from "@/components/ui/button";
import { ReviewRewardBanner } from "@/components/product/review-reward-banner";
import type { Order } from "@/modules/order/order.type";
import { OrderProductThumb } from "./order-center-layout";
import { OrderReviewForm } from "./order-review-form";
import styles from "./order-center.module.css";

export function OrderProducts({ order, reviewTarget }: { order: Order; reviewTarget: string | null }) {
  const delivered = order.status === "delivered";
  const items = order.order_details ?? [];
  const firstReviewable = items.find(item => !item.review_status && item.product_available !== false && !!item.product_id);
  const target = items.find(item => String(item.product_id) === reviewTarget && !item.review_status && item.product_available !== false);
  const [open, setOpen] = useState<number | null>(reviewTarget && delivered ? (target ?? firstReviewable)?.id ?? null : null);
  const [posted, setPosted] = useState<number[]>([]);
  return (
    <section id="degerlendirme" className={`${styles.card} scroll-mt-24 p-3 sm:p-5`}>
      <h2 className="mb-4 rounded-lg bg-[#edf6f1] px-3 py-2 text-xl font-bold tracking-tight sm:bg-transparent sm:px-0 sm:py-0 sm:text-2xl">
        {delivered ? "Ürünleri Değerlendir" : "Siparişteki Ürünler"}
      </h2>
      <div className="grid gap-3">
        {items.map(item => {
          const reviewed = item.review_status || posted.includes(item.product_id);
          const canReview = delivered && !reviewed && item.product_available !== false && !!item.product_id && !!item.store_id;
          const expanded = canReview && item.id === open;
          return (
            <article key={item.id} className={`relative rounded-xl border p-3 sm:p-4 ${expanded ? styles.focusProduct : "border-[#dce7e0]"}`}>
              <div className={styles.product}>
                <OrderProductThumb item={item} />
                <div className={expanded ? "min-w-0 pr-8 sm:pr-0" : "min-w-0"}>
                  {item.product_slug && item.product_available !== false ? (
                    <Link href={ROUTES.PRODUCT_DETAIL(item.product_slug)} className="break-words font-bold hover:underline sm:text-lg">{item.product_name}</Link>
                  ) : <p className="break-words font-bold">{item.product_name || "Ürün"}</p>}
                  {item.variant_details && <p className="mt-1 text-sm text-muted-foreground">{Object.entries(item.variant_details).map(([label, value]) => `${label}: ${value}`).join(" / ")}</p>}
                  {item.quantity > 1 && <p className="text-sm text-muted-foreground">{item.quantity} adet</p>}
                  {reviewed && <p role="status" className="mt-1 text-sm font-medium text-[#12603c]">{posted.includes(item.product_id) ? "Değerlendirmeniz kaydedildi." : "Değerlendirildi"}</p>}
                </div>
                {canReview && (
                  <div className={`${styles.productActions} ${expanded ? "absolute right-2 top-2 sm:static" : ""}`}>
                    <Button type="button" size="sm" variant={expanded ? "ghost" : "outline"} className={expanded ? "min-h-11" : styles.action}
                      aria-expanded={expanded} aria-controls={`urun-yorum-${item.id}`} onClick={() => setOpen(expanded ? null : item.id)}>
                      {expanded ? <><ChevronUp aria-hidden="true" /><span className="sr-only">Yorum formunu kapat</span></> : <><Star aria-hidden="true" /> Ürünü Değerlendir <ChevronDown aria-hidden="true" /></>}
                    </Button>
                  </div>
                )}
              </div>
              {expanded && (
                <div id={`urun-yorum-${item.id}`} className="mt-3 border-t border-[#bad6c7] pt-3">
                  <OrderReviewForm orderId={order.order_id} storeId={item.store_id} targetId={item.product_id} type="product"
                    onSaved={() => { setPosted(current => [...current, item.product_id]); setOpen(null); }} />
                </div>
              )}
            </article>
          );
        })}
        {items.length === 0 && <p className="text-sm text-muted-foreground">Bu siparişin ürün bilgileri bulunamadı.</p>}
      </div>
      {delivered && <ReviewRewardBanner variant="compact" className="mt-4" />}
    </section>
  );
}
