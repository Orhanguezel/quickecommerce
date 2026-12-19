"use client";

import { useRef, useState } from "react";
import { FileText, Gift, Headphones, MoreHorizontal, Printer, RotateCcw, RotateCw, Star, Truck } from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useOrderInvoiceQuery } from "@/modules/order/order.service";
import type { Order } from "@/modules/order/order.type";
import { formatOrderDate, formatOrderTotal, OrderProductThumb, repurchaseHref } from "./order-center-layout";
import { OrderReviewForm } from "./order-review-form";
import styles from "./order-center.module.css";

type OrderAction = "hediye" | "fatura" | "satici" | "tekrar" | "destek";

function DocumentPreview({ order, invoice }: { order: Order; invoice: boolean }) {
  const doc = useOrderInvoiceQuery(invoice ? order.order_id : null);
  const documentRef = useRef<HTMLDivElement>(null);
  const [previewBlocked, setPreviewBlocked] = useState(false);

  function openPrintPreview() {
    const source = documentRef.current;
    if (!source) return;
    const preview = window.open("", "_blank");
    if (!preview) {
      setPreviewBlocked(true);
      return;
    }

    setPreviewBlocked(false);
    preview.opener = null;
    const page = preview.document;
    page.title = invoice ? "Sportoonline Fatura" : "Sportoonline Hediye Makbuzu";
    page.documentElement.lang = "tr";
    const style = page.createElement("style");
    style.textContent = `
      body { max-width: 720px; margin: 40px auto; padding: 0 24px; color: #172d22; font: 16px/1.5 system-ui, sans-serif; }
      p { margin: 0 0 14px; } p:first-child { font-size: 26px; font-weight: 700; }
      ul { list-style: none; padding: 0; border-top: 1px solid #ccc; }
      li { display: flex; justify-content: space-between; gap: 20px; border-bottom: 1px solid #ccc; padding: 12px 0; break-inside: avoid; }
      button { font: inherit; margin-top: 12px; padding: 9px 16px; border: 0; border-radius: 6px; background: #12603c; color: #fff; cursor: pointer; }
      @media print { body { margin: 0; } button { display: none; } }
    `;
    page.head.append(style);
    const printButton = page.createElement("button");
    printButton.type = "button";
    printButton.textContent = "Yazdır / PDF Kaydet";
    printButton.addEventListener("click", () => preview.print());
    page.body.replaceChildren(page.importNode(source, true), printButton);
    preview.focus();
  }
  if (invoice && doc.isPending) return <p role="status">Fatura yükleniyor…</p>;
  if (invoice && (!doc.data || doc.isError)) {
    return <div className="grid gap-3"><p role="alert">Fatura yüklenemedi.</p><Button variant="outline" onClick={() => void doc.refetch()}>Tekrar Dene</Button></div>;
  }

  const data = invoice ? doc.data : undefined;
  const items = data?.items ?? (order.order_details ?? []).map(item => ({ id: item.id, name: item.product_name, quantity: item.quantity, amount: 0 }));
  return (
    <>
      <div ref={documentRef} className="grid gap-3 rounded-lg border p-4">
        <p className="text-lg font-bold">Sportoonline {invoice ? "Fatura" : "Hediye Makbuzu"}</p>
        <p className="text-sm">{data ? `Fatura ${data.invoice_number}` : `Sipariş #${order.order_id}`} · {data?.invoice_date || formatOrderDate(order.order_date, true)}</p>
        {data?.customer?.name && <p className="text-sm">{data.customer.name}</p>}
        <ul className="divide-y border-y">
          {items.map(item => (
            <li className="flex justify-between gap-3 py-2 text-sm" key={item.id}>
              <span>{item.name || "Ürün"} · {item.quantity} adet</span>
              {invoice && <span className="shrink-0">{formatOrderTotal(item.amount, order.order_master?.currency_code)}</span>}
            </li>
          ))}
        </ul>
        {data && <p className="text-right font-semibold">Toplam {formatOrderTotal(data.total_amount, order.order_master?.currency_code)}</p>}
      </div>
      <Button type="button" onClick={openPrintPreview} className={styles.primary}>
        <Printer aria-hidden="true" /> Yazdır / PDF Kaydet
      </Button>
      {previewBlocked && <p role="alert" className="text-sm text-destructive">Belgenin açılması için tarayıcınızda açılır pencereye izin verin.</p>}
    </>
  );
}

export function OrderActions({ order, initialAction, onRefund, onCancel }: {
  order: Order;
  initialAction: string | null;
  onRefund: () => void;
  onCancel: () => void;
}) {
  const delivered = order.status === "delivered";
  const items = order.order_details ?? [];
  const availableItems = items.filter(item => repurchaseHref(item));
  const [action, setAction] = useState<OrderAction | null>(
    initialAction === "hediye" && delivered ? "hediye" : initialAction === "fatura" ? "fatura" : null,
  );
  const [sellerReviewed, setSellerReviewed] = useState(false);
  const hasSeller = delivered && !!order.store_details?.id;
  const completedSellerReview = sellerReviewed || order.store_review_status;
  const canCancel = order.status !== "cancelled" && !delivered;
  const actionClass = "flex min-h-11 w-full items-center gap-3 px-1 py-4 text-left text-sm font-medium sm:text-base hover:text-[#12603c] disabled:cursor-default disabled:text-muted-foreground";
  const dialogTitle = { hediye: "Hediye Makbuzu", fatura: "Fatura", satici: "Satıcıyı Değerlendir", tekrar: "Tekrar Satın Al", destek: "Ürün Desteği Al" };

  return (
    <>
      <section id="siparis-islemleri" className={`${styles.card} scroll-mt-24 p-4 sm:p-5`}>
        <h2 className="mb-3 text-xl font-bold tracking-tight">Sipariş İşlemleri</h2>
        <div className={`${styles.actionRail} border-t border-[#dce7e0]`}>
          {!!availableItems.length && <button className={actionClass} onClick={() => setAction("tekrar")}><RotateCw className="size-5 shrink-0" aria-hidden="true" /> Tekrar Satın Al</button>}
          {items.length > 1 ? <button className={actionClass} onClick={() => setAction("destek")}><Headphones className="size-5 shrink-0" aria-hidden="true" /> Ürün Desteği Al</button> :
            <Link className={actionClass} href={{ pathname: ROUTES.SUPPORT, query: { siparis: String(order.order_id), urun: items[0]?.product_name ?? "" } }}><Headphones className="size-5 shrink-0" aria-hidden="true" /> Ürün Desteği Al</Link>}
          {order.status !== "cancelled" && <a className={actionClass} href="#kargo-takibi"><Truck className="size-5 shrink-0" aria-hidden="true" /> Kargo Takibi</a>}
          {delivered && !order.refund_status && <button className={actionClass} onClick={onRefund}><RotateCcw className="size-5 shrink-0" aria-hidden="true" /> İade Başlat</button>}
          {order.refund_status && <a className={actionClass} href="#iade-durumu"><RotateCcw className="size-5 shrink-0" aria-hidden="true" /> İade Durumunu Gör</a>}
          {delivered && <button className={actionClass} onClick={() => setAction("hediye")}><Gift className="size-5 shrink-0" aria-hidden="true" /> Hediye Makbuzu</button>}
          {hasSeller && <button className={actionClass} disabled={completedSellerReview} onClick={() => setAction("satici")}><Star className="size-5 shrink-0" aria-hidden="true" /> {completedSellerReview ? "Satıcı değerlendirildi" : "Satıcıyı Değerlendir"}</button>}
          <button className={actionClass} onClick={() => setAction("fatura")}><FileText className="size-5 shrink-0" aria-hidden="true" /> Faturayı Gör</button>
          {canCancel && <button className={actionClass} onClick={onCancel}><MoreHorizontal className="size-5 shrink-0" aria-hidden="true" /> Siparişi İptal Et</button>}
        </div>
      </section>
      <Dialog open={action !== null} onOpenChange={open => { if (!open) setAction(null); }}>
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
          {action && (
            <>
              <DialogHeader>
                <DialogTitle>{dialogTitle[action]}</DialogTitle>
                <DialogDescription>
                  {action === "hediye" ? "Fiyat ve ödeme bilgileri içermeyen ürün belgesi." :
                    action === "satici" ? order.store_details.name :
                    action === "tekrar" ? "Yeniden satın almak istediğiniz ürünü seçin." :
                    action === "destek" ? "Destek almak istediğiniz ürünü seçin." : `Sipariş #${order.order_id}`}
                </DialogDescription>
              </DialogHeader>
              {(action === "hediye" || action === "fatura") && <DocumentPreview order={order} invoice={action === "fatura"} />}
              {action === "satici" && <OrderReviewForm orderId={order.order_id} storeId={order.store_details.id} targetId={order.store_details.id} type="store"
                onSaved={() => { setSellerReviewed(true); setAction(null); }} />}
              {(action === "tekrar" || action === "destek") && (
                <ul className="divide-y">
                  {(action === "tekrar" ? availableItems : items).map(item => {
                    const href = action === "tekrar" ? repurchaseHref(item) :
                      { pathname: ROUTES.SUPPORT, query: { siparis: String(order.order_id), urun: item.product_name ?? "" } };
                    return href && <li className="grid grid-cols-[64px_minmax(0,1fr)] items-center gap-3 py-2" key={item.id}>
                      <OrderProductThumb item={item} />
                      <div><p className="mb-1 text-sm font-semibold">{item.product_name}</p><Button asChild size="sm" variant="outline"><Link href={href}>{action === "tekrar" ? "Tekrar Satın Al" : "Destek Talebi Oluştur"}</Link></Button></div>
                    </li>;
                  })}
                </ul>
              )}
            </>
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
