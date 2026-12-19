"use client";

import { useEffect, useRef, useState } from "react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import {
  useOrderDetailQuery,
  useCancelOrderMutation,
  useRefundReasonsQuery,
  useSubmitRefundMutation,
  useReturnCargoQuery,
  useOrderCargoQuery,
} from "@/modules/order/order.service";
import { Button } from "@/components/ui/button";
import { OrderCenterLayout, formatOrderDate } from "@/components/orders/order-center-layout";
import { OrderProducts } from "@/components/orders/order-products";
import { OrderActions } from "@/components/orders/order-actions";
import styles from "@/components/orders/order-center.module.css";
import {
  ArrowLeft,
  MoreHorizontal,
  MapPin,
  CreditCard,
  FileText,
  Loader2,
  CheckCircle,
  Circle,
  Clock,
  Download,
  Truck,
} from "lucide-react";

interface Props {
  orderId: number;
  reviewTarget: string | null;
  initialAction: string | null;
  translations: Record<string, string>;
}

export function OrderDetailClient({ orderId, reviewTarget, initialAction, translations: t }: Props) {
  const { data, isLoading, isError } = useOrderDetailQuery(orderId);
  const cancelMutation = useCancelOrderMutation();
  const [showCancelDialog, setShowCancelDialog] = useState(false);

  // Refund state
  const [showRefundDialog, setShowRefundDialog] = useState(false);
  const [refundReasonId, setRefundReasonId] = useState<string>("");
  const [refundNote, setRefundNote] = useState("");
  const refundFileRef = useRef<HTMLInputElement>(null);
  const { data: refundReasons } = useRefundReasonsQuery();
  const submitRefundMutation = useSubmitRefundMutation();
  const { data: returnCargo } = useReturnCargoQuery(orderId);
  const cargo = useOrderCargoQuery(orderId);
  const ready = !!data;
  useEffect(() => {
    if (!ready) return;
    const target = window.location.hash.slice(1) || (reviewTarget ? "degerlendirme" : "");
    const section = target ? document.getElementById(target) : null;
    if (!section) return;
    const { top } = section.getBoundingClientRect();
    if (top < 0 || top > window.innerHeight * 0.55) section.scrollIntoView();

  }, [ready, reviewTarget]);

  const handleRefundSubmit = () => {
    if (!refundReasonId) return;
    const formData = new FormData();
    formData.append("order_id", String(orderId));
    formData.append("order_refund_reason_id", refundReasonId);
    if (refundNote.trim()) formData.append("customer_note", refundNote);
    const file = refundFileRef.current?.files?.[0];
    if (file) formData.append("file", file);
    submitRefundMutation.mutate(formData, {
      onSuccess: () => {
        setShowRefundDialog(false);
        setRefundReasonId("");
        setRefundNote("");
        if (refundFileRef.current) refundFileRef.current.value = "";
      },
    });
  };

  const getStatusLabel = (status: string) => {
    const key = `status_${status}`;
    return t[key] || status;
  };

  const getTrackingDescription = (status: string, fallback?: string) => {
    const key = `tracking_desc_${status}`;
    return t[key] || fallback || "";
  };

  const getPaymentStatusLabel = (status: string) => {
    const key = `payment_${status}`;
    return t[key] || status;
  };

  const getPaymentStatusColor = (status: string) => {
    switch (status) {
      case "paid":
        return "bg-green-100 text-green-800";
      case "pending":
        return "bg-yellow-100 text-yellow-800";
      case "failed":
        return "bg-red-100 text-red-800";
      default:
        return "bg-gray-100 text-gray-800";
    }
  };

  const handleCancel = () => {
    cancelMutation.mutate(orderId, {
      onSettled: () => setShowCancelDialog(false),
    });
  };

  if (isLoading) {
    return (
      <div className="container mx-auto flex min-h-[40vh] items-center justify-center px-4 py-16">
        <Loader2 className="h-8 w-8 animate-spin text-primary" />
      </div>
    );
  }

  if (isError || !data) {
    return (
      <div className="container mx-auto px-4 py-16 text-center">
        <p role="status" className="mb-4 text-muted-foreground">Sipariş yüklenemedi. Siparişi verdiğiniz hesabı kontrol edin.</p>
        <Button asChild variant="outline"><Link href={ROUTES.ORDERS}>Siparişlerim</Link></Button>
      </div>
    );
  }

  const order = data.order_data;
  const summary = data.order_summary;
  const tracking = data.order_tracking ?? [];
  const master = order.order_master;

  const delivered = order.status === "delivered";
  const progress = delivered ? 2 : order.status === "shipped" || order.status === "pickup" ? 1 : 0;
  const completedOn = formatOrderDate(order.delivery_completed_at);

  return (
    <OrderCenterLayout>
      <nav className="mb-2 flex items-center gap-2 text-sm sm:mb-5" aria-label="Sipariş yolu">
        <Link href={ROUTES.ORDERS} className="inline-flex items-center gap-1 font-medium text-[#12603c] hover:underline">
          <ArrowLeft className="size-4 sm:hidden" aria-hidden="true" /> Siparişlerim
        </Link>
        <span className="hidden text-muted-foreground sm:inline">/ Sipariş #{order.order_id}</span>
      </nav>
      <h1 className="text-3xl font-bold tracking-tight sm:text-[44px]">Sipariş #{order.order_id}</h1>
      <div className="mt-2 flex flex-wrap items-center gap-3">
        <span className="inline-flex items-center gap-2 rounded-full bg-[#def1e5] px-3 py-1 text-sm font-semibold text-[#12603c] sm:bg-transparent sm:px-0 sm:text-base">
          {getStatusLabel(order.status)}{delivered && completedOn ? ` · ${completedOn}` : ""}
        </span>
        {order.store && <span className="hidden text-sm text-muted-foreground sm:inline">{order.store}</span>}
      </div>
      <div className="mb-3 mt-4 grid grid-cols-2 gap-2 xl:hidden">
        {order.status !== "cancelled" && <Button asChild className={styles.primary}><a href="#kargo-takibi"><Truck aria-hidden="true" /> Kargo Takibi</a></Button>}
        <Button asChild variant="outline" className={styles.action}><a href="#siparis-islemleri"><MoreHorizontal aria-hidden="true" /> Diğer İşlemler</a></Button>
      </div>
      <div className={`${styles.detailGrid} mt-3 sm:mt-5`}>
        <div className={`${styles.detailProducts} min-w-0 space-y-5`}>
          {order.status !== "cancelled" && (
            <ol className="mb-6 hidden grid-cols-3 text-center text-sm font-medium sm:grid" aria-label="Teslimat aşamaları">
              {["Hazırlanıyor", "Kargoda", "Teslim edildi"].map((stage, index) => (
                <li key={stage} className="relative grid justify-items-center gap-2" aria-current={index === progress ? "step" : undefined}>
                  {index > 0 && <span aria-hidden="true" className={`absolute left-[-50%] right-[50%] top-4 h-0.5 ${index <= progress ? "bg-[#12603c]" : "bg-[#cad8cf]"}`} />}
                  <span className={`relative grid size-8 place-items-center rounded-full ${index <= progress ? "bg-[#12603c] text-white" : "border border-[#cad8cf] bg-white text-muted-foreground"}`}>
                    {index <= progress ? <CheckCircle className="size-5" aria-hidden="true" /> : <Circle className="size-4" aria-hidden="true" />}
                  </span>
                  {stage}
                </li>
              ))}
            </ol>
          )}
          <OrderProducts order={order} reviewTarget={reviewTarget} />
        </div>
        <div className={styles.detailActions}>
          <OrderActions order={order} initialAction={initialAction} onRefund={() => setShowRefundDialog(true)} onCancel={() => setShowCancelDialog(true)} />
        </div>
        <div className={`${styles.detailLogistics} min-w-0 space-y-5`}>
          <section id="kargo-takibi" className={`${styles.card} scroll-mt-24 p-5`}>
            <h2 className="mb-3 flex items-center gap-2 text-lg font-bold"><Truck className="size-5 text-[#12603c]" aria-hidden="true" /> Kargo Takibi</h2>
            {cargo.isPending ? <p role="status" className="text-sm">Kargo bilgisi yükleniyor…</p> :
              cargo.isError ? <p role="status" className="text-sm text-muted-foreground">Kargo bilgisi alınamadı. Sipariş durumunu aşağıdan görebilirsiniz.</p> :
              cargo.data ? (
                <dl className="grid gap-2 text-sm sm:grid-cols-2">
                  <div><dt className="text-muted-foreground">Kargo firması</dt><dd className="font-medium">{cargo.data.carrier_name || "—"}</dd></div>
                  <div><dt className="text-muted-foreground">Takip numarası</dt><dd className="break-all font-mono font-medium">{cargo.data.tracking_number || cargo.data.barcode || "Henüz paylaşılmadı"}</dd></div>
                  {cargo.data.tracking_url && /^https:\/\//.test(cargo.data.tracking_url) && (
                    <div className="sm:col-span-2"><Button asChild size="sm" variant="outline"><a href={cargo.data.tracking_url} target="_blank" rel="noopener noreferrer">Kargo Sitesinde Takip Et</a></Button></div>
                  )}
                </dl>
              ) : <p className="text-sm text-muted-foreground">Bu sipariş için kargo takip bilgisi henüz paylaşılmadı.</p>}
          </section>
          {order.refund_status && (
            <section id="iade-durumu" className={`${styles.card} scroll-mt-24 p-5`}>
              <h2 className="mb-2 text-lg font-bold">İade Durumu</h2>
              <p>{t[`refund_status_${order.refund_status}`]}</p>
              {data.refund?.reason && <p className="text-sm text-muted-foreground">{data.refund.reason}</p>}
            </section>
          )}
          {/* Order Tracking */}
          {tracking.length > 0 && (
            <section className="rounded-lg border bg-card p-6">
              <h2 className="mb-4 flex items-center gap-2 text-lg font-bold">
                <Clock className="h-5 w-5" />
                {t.order_tracking}
              </h2>
              <div className="space-y-0">
                {tracking.map((step, idx) => {
                  const isCompleted = step.timestamp != null;
                  const isCurrent = step.is_current;
                  const stepLabel = getStatusLabel(step.status);
                  const stepDescription = getTrackingDescription(
                    step.status,
                    step.description
                  );
                  return (
                    <div key={idx} className="flex gap-3">
                      <div className="flex flex-col items-center">
                        {isCompleted ? (
                          <CheckCircle className="h-5 w-5 shrink-0 text-green-600" />
                        ) : isCurrent ? (
                          <div className="h-5 w-5 shrink-0 rounded-full border-2 border-primary bg-primary/20" />
                        ) : (
                          <Circle className="h-5 w-5 shrink-0 text-muted-foreground/30" />
                        )}
                        {idx < tracking.length - 1 && (
                          <div
                            className={`my-1 h-8 w-0.5 ${
                              isCompleted
                                ? "bg-green-600"
                                : "bg-muted-foreground/20"
                            }`}
                          />
                        )}
                      </div>
                      <div className="pb-4">
                        <p
                          className={`text-sm font-medium ${
                            isCompleted || isCurrent
                              ? "text-foreground"
                              : "text-muted-foreground"
                          }`}
                        >
                          {stepLabel}
                        </p>
                        {stepDescription && (
                          <p className="text-sm text-muted-foreground">
                            {stepDescription}
                          </p>
                        )}
                        {step.timestamp && (
                          <p className="text-xs text-muted-foreground">
                            {step.timestamp}
                          </p>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            </section>
          )}

          {/* Return Cargo Card */}
          {returnCargo && (
            <section className="rounded-lg border border-orange-200 bg-orange-50 p-6 dark:border-orange-900 dark:bg-orange-950/30">
              <h2 className="mb-4 flex items-center gap-2 text-lg font-bold">
                <Truck className="h-5 w-5 text-orange-600" />
                {t.return_cargo_title || "İade Kargonuz Hazır"}
              </h2>

              <div className="space-y-3">
                {returnCargo.carrier_name && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">
                      {t.return_cargo_carrier || "Kargo Firması"}
                    </span>
                    <span className="font-medium">{returnCargo.carrier_name}</span>
                  </div>
                )}
                {returnCargo.tracking_number && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">
                      {t.return_cargo_tracking || "Takip Numarası"}
                    </span>
                    <span className="font-mono font-medium">{returnCargo.tracking_number}</span>
                  </div>
                )}
                {returnCargo.barcode && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">
                      {t.return_cargo_barcode || "Barkod"}
                    </span>
                    <span className="font-mono font-medium">{returnCargo.barcode}</span>
                  </div>
                )}
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">
                    {t.return_cargo_status_label || "Durum"}
                  </span>
                  <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                    returnCargo.status === "label_created"
                      ? "bg-yellow-100 text-yellow-800"
                      : returnCargo.status === "in_transit"
                      ? "bg-blue-100 text-blue-800"
                      : returnCargo.status === "delivered"
                      ? "bg-green-100 text-green-800"
                      : "bg-gray-100 text-gray-800"
                  }`}>
                    {t[`return_status_${returnCargo.status}`] ||
                      (returnCargo.status === "label_created" ? "Etiket Oluşturuldu" :
                       returnCargo.status === "in_transit" ? "Yolda" :
                       returnCargo.status === "delivered" ? "Teslim Edildi" :
                       returnCargo.status)}
                  </span>
                </div>

                {returnCargo.label_url && (
                  <div className="pt-2">
                    <a
                      href={returnCargo.label_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                      <Download className="h-4 w-4" />
                      {t.return_cargo_download_label || "İade Etiketini İndir"}
                    </a>
                  </div>
                )}

                <p className="text-xs text-muted-foreground pt-2">
                  {t.return_cargo_info || "Ürünü orijinal ambalajında paketleyerek belirtilen kargo firmasının herhangi bir şubesine bu etiketle teslim edin."}
                </p>
              </div>
            </section>
          )}

        </div>

        <div className={`${styles.detailSummary} min-w-0 space-y-5`}>
          {/* Order Summary */}
          <section className="rounded-lg border bg-card p-6">
            <h2 className="mb-4 flex items-center gap-2 text-lg font-bold">
              <FileText className="h-5 w-5" />
              {t.order_summary}
            </h2>

            <div className="space-y-3">
              <div className="flex justify-between text-sm">
                <span className="text-muted-foreground">{t.subtotal}</span>
                <span>
                  {t.currency}
                  {Number(summary.subtotal).toFixed(2)}
                </span>
              </div>
              {summary.shipping_charge > 0 && (
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">
                    {t.shipping_charge}
                  </span>
                  <span>
                    {t.currency}
                    {Number(summary.shipping_charge).toFixed(2)}
                  </span>
                </div>
              )}
              {summary.coupon_discount > 0 && (
                <div className="flex justify-between text-sm text-green-600">
                  <span>{t.coupon_discount}</span>
                  <span>
                    -{t.currency}
                    {Number(summary.coupon_discount).toFixed(2)}
                  </span>
                </div>
              )}
              {!summary.tax_included_in_price && summary.total_tax_amount > 0 && (
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">{t.tax}</span>
                  <span>
                    {t.currency}
                    {Number(summary.total_tax_amount).toFixed(2)}
                  </span>
                </div>
              )}
              <hr />
              <div className="flex justify-between text-lg font-bold">
                <span>{t.total_amount}</span>
                <span>
                  {t.currency}
                  {Number(summary.total_amount).toFixed(2)}
                </span>
              </div>
            </div>
          </section>

          {/* Payment Info */}
          <section className="rounded-lg border bg-card p-6">
            <h2 className="mb-4 flex items-center gap-2 text-lg font-bold">
              <CreditCard className="h-5 w-5" />
              {t.payment_info}
            </h2>

            <div className="space-y-2 text-sm">
              <div className="flex justify-between">
                <span className="text-muted-foreground">
                  {t.payment_method}
                </span>
                <span className="capitalize">
                  {master?.payment_gateway?.replace(/_/g, " ") || "-"}
                </span>
              </div>
              <div className="flex justify-between">
                <span className="text-muted-foreground">
                  {t.payment_status}
                </span>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-medium ${getPaymentStatusColor(master?.payment_status ?? "pending")}`}
                >
                  {getPaymentStatusLabel(master?.payment_status ?? "pending")}
                </span>
              </div>
            </div>
          </section>

          {/* Shipping Address */}
          {master?.shipping_address && (
            <section className="rounded-lg border bg-card p-6">
              <h2 className="mb-4 flex items-center gap-2 text-lg font-bold">
                <MapPin className="h-5 w-5" />
                {t.shipping_address}
              </h2>

              <div className="space-y-1 text-sm">
                {master.shipping_address.address && (
                  <p>{master.shipping_address.address}</p>
                )}
                {master.shipping_address.road && (
                  <p className="text-muted-foreground">
                    {master.shipping_address.road}
                    {master.shipping_address.house &&
                      `, ${t.address_number}: ${master.shipping_address.house}`}
                    {master.shipping_address.floor &&
                      `, ${master.shipping_address.floor}`}
                  </p>
                )}
                {master.shipping_address.postal_code && (
                  <p className="text-muted-foreground">
                    {master.shipping_address.postal_code}
                  </p>
                )}
                {master.shipping_address.contact && (
                  <p className="text-muted-foreground">
                    {master.shipping_address.contact}
                  </p>
                )}
              </div>
            </section>
          )}

          {/* Order Notes */}
          {master?.order_notes && (
            <section className="rounded-lg border bg-card p-6">
              <h2 className="mb-2 text-sm font-bold">{t.order_notes}</h2>
              <p className="text-sm text-muted-foreground">
                {master.order_notes}
              </p>
            </section>
          )}
        </div>
      </div>

      {/* Refund Request Dialog */}
      {showRefundDialog && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
          <div className="mx-4 w-full max-w-md rounded-lg bg-card p-6 shadow-xl">
            <h3 className="mb-4 text-lg font-bold">{t.refund_request}</h3>

            <div className="mb-4">
              <label className="mb-1 block text-sm font-medium">
                {t.refund_reason} <span className="text-destructive">*</span>
              </label>
              <select
                className="w-full rounded-md border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                value={refundReasonId}
                onChange={(e) => setRefundReasonId(e.target.value)}
              >
                <option value="">{t.refund_select_reason}</option>
                {(refundReasons ?? []).map((r) => (
                  <option key={r.id} value={r.id}>
                    {r.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="mb-4">
              <label className="mb-1 block text-sm font-medium">
                {t.refund_note}
              </label>
              <textarea
                className="w-full rounded-md border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary"
                rows={3}
                value={refundNote}
                onChange={(e) => setRefundNote(e.target.value)}
                placeholder={t.refund_note_placeholder}
              />
            </div>

            <div className="mb-6">
              <label className="mb-1 block text-sm font-medium">
                {t.refund_file} <span className="text-xs text-muted-foreground">({t.refund_file_optional})</span>
              </label>
              <input
                ref={refundFileRef}
                type="file"
                accept=".jpg,.jpeg,.png,.webp,.pdf,.zip"
                className="w-full text-sm"
              />
            </div>

            <div className="flex justify-end gap-3">
              <Button
                variant="outline"
                size="sm"
                onClick={() => {
                  setShowRefundDialog(false);
                  setRefundReasonId("");
                  setRefundNote("");
                }}
              >
                {t.cancel_no}
              </Button>
              <Button
                size="sm"
                disabled={!refundReasonId || submitRefundMutation.isPending}
                onClick={handleRefundSubmit}
              >
                {submitRefundMutation.isPending ? (
                  <Loader2 className="mr-1 h-4 w-4 animate-spin" />
                ) : null}
                {t.refund_submit}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Cancel Confirmation Dialog */}
      {showCancelDialog && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
          <div className="mx-4 w-full max-w-sm rounded-lg bg-card p-6 shadow-xl">
            <h3 className="mb-2 text-lg font-bold">{t.cancel_confirm}</h3>
            <p className="mb-6 text-sm text-muted-foreground">
              {t.cancel_confirm_message}
            </p>
            <div className="flex justify-end gap-3">
              <Button
                variant="outline"
                size="sm"
                onClick={() => setShowCancelDialog(false)}
              >
                {t.cancel_no}
              </Button>
              <Button
                variant="destructive"
                size="sm"
                onClick={handleCancel}
                disabled={cancelMutation.isPending}
              >
                {cancelMutation.isPending ? (
                  <Loader2 className="mr-1 h-4 w-4 animate-spin" />
                ) : null}
                {t.cancel_yes}
              </Button>
            </div>
          </div>
        </div>
      )}
    </OrderCenterLayout>
  );
}
