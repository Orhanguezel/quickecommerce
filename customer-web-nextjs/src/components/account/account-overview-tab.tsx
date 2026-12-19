"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Image from "next/image";
import {
  AlertCircle,
  ArrowRight,
  Award,
  CheckCircle2,
  Clock,
  ExternalLink,
  Headphones,
  Heart,
  Loader2,
  Package,
  ShieldCheck,
  Sparkles,
  Store,
  Tag,
  Wallet,
} from "lucide-react";
import { Link } from "@/i18n/routing";
import { ROUTES } from "@/config/routes";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { useBaseService } from "@/lib/base-service";
import { useRecentlyViewedStore } from "@/stores/recently-viewed-store";
import { Button } from "@/components/ui/button";

export type AccountHubNavTab =
  | "overview"
  | "profile"
  | "orders"
  | "wishlist"
  | "recently_viewed"
  | "reviews"
  | "support"
  | "addresses"
  | "password"
  | "wallet"
  | "loyalty";

interface RecentOrderSummary {
  id: number;
  invoice_number: string;
  status: string;
  status_label: string;
  payment_status: string;
  order_amount: number;
  store_name: string | null;
  created_at: string | null;
}

interface HubCouponItem {
  id: number;
  code: string;
  title: string;
  discount_type: string;
  discount: number;
  min_order_value: number;
  end_date: string | null;
  is_personal: boolean;
}

interface HubRecommendationItem {
  id: number;
  name: string;
  slug: string;
  image_url?: string | null;
  price?: number | string | null;
  special_price?: number | string | null;
}

interface SellerBridgePayload {
  state: "none" | "application_in_progress" | "approved_no_store" | "active_seller";
  can_access_seller_panel: boolean;
  seller_panel_url: string | null;
  application: {
    tracking_code: string | null;
    status: number;
    status_key: string;
    status_label: string;
    company_name: string | null;
    admin_note: string | null;
    missing_docs_list: string[];
    can_resubmit: boolean;
    masked_iban: string | null;
  } | null;
  stores: Array<{
    id: number;
    name: string;
    slug: string;
  }>;
}

interface AccountHubResponse {
  status: boolean;
  customer: {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    email_verified: boolean;
  };
  preferences: {
    personalization_enabled: boolean;
    marketing_consent: boolean;
    updated_at: string | null;
  };
  orders_summary: {
    total: number;
    active: number;
    delivered: number;
    pending_refunds: number;
    recent: RecentOrderSummary[];
  };
  support_summary: {
    open_tickets: number;
  };
  financial_assets: {
    wallet: {
      kind: string;
      label: string;
      balance: number;
      earnings: number;
      withdrawn: number;
      currency: string;
    };
    loyalty: {
      kind: string;
      label: string;
      available_points: number;
      pending_points: number;
      estimated_try_value: number;
    };
    coupons: {
      kind: string;
      count: number;
      items: HubCouponItem[];
    };
  };
  wishlist_count: number;
  recommendations: HubRecommendationItem[];
  recommendation_reason: string | null;
  seller_bridge: SellerBridgePayload;
}

interface AccountOverviewTabProps {
  onSelectTab: (tab: AccountHubNavTab) => void;
  fallbackFirstName?: string;
}

function formatTry(value: number): string {
  return (
    new Intl.NumberFormat("tr-TR", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(value) + " ₺"
  );
}

export function AccountOverviewTab({
  onSelectTab,
  fallbackFirstName = "",
}: AccountOverviewTabProps) {
  const queryClient = useQueryClient();
  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.ACCOUNT_HUB);
  const recentViewedItems = useRecentlyViewedStore((state) => state.items);

  const hubQuery = useQuery<AccountHubResponse>({
    queryKey: ["customer-account-hub"],
    staleTime: 60 * 1000,
    retry: 1,
    queryFn: async () => {
      const api = getAxiosInstance();
      const response = await api.get<AccountHubResponse>(API_ENDPOINTS.ACCOUNT_HUB);
      return response.data;
    },
  });

  const preferenceMutation = useMutation({
    mutationFn: async (patch: {
      personalization_enabled?: boolean;
      marketing_consent?: boolean;
    }) => {
      const api = getAxiosInstance();
      const response = await api.patch(API_ENDPOINTS.ACCOUNT_HUB_PREFERENCES, patch);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["customer-account-hub"] });
    },
  });

  if (hubQuery.isLoading) {
    return (
      <div className="flex min-h-[260px] items-center justify-center rounded-lg border bg-card p-6">
        <Loader2 className="h-6 w-6 animate-spin text-primary" />
      </div>
    );
  }

  if (hubQuery.isError || !hubQuery.data) {
    return (
      <div className="rounded-lg border bg-card p-6 text-center">
        <AlertCircle className="mx-auto mb-2 h-6 w-6 text-destructive" />
        <p className="text-sm text-muted-foreground">
          Hesap özeti şu anda yüklenemedi.
        </p>
        <Button
          variant="outline"
          size="sm"
          className="mt-3"
          onClick={() => hubQuery.refetch()}
        >
          Tekrar Dene
        </Button>
      </div>
    );
  }

  const hub = hubQuery.data;
  const greetingName = hub.customer.first_name || fallbackFirstName || "Üyemiz";
  const sellerBridge = hub.seller_bridge;

  return (
    <div className="space-y-5">
      {/* Kişisel Karşılama */}
      <div className="rounded-xl border bg-gradient-to-r from-primary/10 via-card to-card p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p className="text-xs font-medium uppercase tracking-wide text-primary">
              Kişisel Hesap Merkezi
            </p>
            <h2 className="mt-0.5 text-xl font-bold text-foreground">
              Hoş geldiniz, {greetingName}
            </h2>
            <p className="mt-1 text-xs text-muted-foreground">
              Siparişlerinizi, gerçek cüzdan bakiyenizi, sadakat puanlarınızı ve satıcı
              durumunuzu tek ekrandan yönetin.
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="outline" onClick={() => onSelectTab("orders")}>
              <Package className="mr-1.5 h-3.5 w-3.5" />
              Siparişlerim ({hub.orders_summary.total})
            </Button>
            <Button size="sm" variant="outline" onClick={() => onSelectTab("wishlist")}>
              <Heart className="mr-1.5 h-3.5 w-3.5" />
              Favoriler ({hub.wishlist_count})
            </Button>
          </div>
        </div>
      </div>

      {/* 4 Ayrıştırılmış KPI Kartı */}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <button
          type="button"
          onClick={() => onSelectTab("orders")}
          className="rounded-lg border bg-card p-4 text-left transition-colors hover:border-primary/50"
        >
          <div className="flex items-center justify-between text-xs text-muted-foreground">
            <span>Aktif Sipariş</span>
            <Package className="h-4 w-4 text-primary" />
          </div>
          <p className="mt-2 text-2xl font-bold text-foreground">
            {hub.orders_summary.active}
          </p>
          <p className="mt-1 text-[11px] text-muted-foreground">
            Toplam {hub.orders_summary.total} · Teslim {hub.orders_summary.delivered}
          </p>
        </button>

        <button
          type="button"
          onClick={() => onSelectTab("wallet")}
          className="rounded-lg border bg-card p-4 text-left transition-colors hover:border-primary/50"
        >
          <div className="flex items-center justify-between text-xs text-muted-foreground">
            <span>Cüzdan (Gerçek Bakiye)</span>
            <Wallet className="h-4 w-4 text-emerald-600" />
          </div>
          <p className="mt-2 text-2xl font-bold text-foreground">
            {formatTry(hub.financial_assets.wallet.balance)}
          </p>
          <p className="mt-1 text-[11px] text-muted-foreground">
            Puanlardan ayrı nakit/iade bakiyesi
          </p>
        </button>

        <button
          type="button"
          onClick={() => onSelectTab("loyalty")}
          className="rounded-lg border bg-card p-4 text-left transition-colors hover:border-primary/50"
        >
          <div className="flex items-center justify-between text-xs text-muted-foreground">
            <span>Sadakat Puanı &amp; Kupon</span>
            <Award className="h-4 w-4 text-amber-600" />
          </div>
          <p className="mt-2 text-2xl font-bold text-foreground">
            {hub.financial_assets.loyalty.available_points.toLocaleString("tr-TR")} p
          </p>
          <p className="mt-1 text-[11px] text-muted-foreground">
            ≈ {formatTry(hub.financial_assets.loyalty.estimated_try_value)} ·{" "}
            {hub.financial_assets.coupons.count} aktif kupon
          </p>
        </button>

        <button
          type="button"
          onClick={() =>
            onSelectTab(hub.orders_summary.pending_refunds > 0 ? "orders" : "support")
          }
          className="rounded-lg border bg-card p-4 text-left transition-colors hover:border-primary/50"
        >
          <div className="flex items-center justify-between text-xs text-muted-foreground">
            <span>İade &amp; Destek</span>
            <Headphones className="h-4 w-4 text-blue-600" />
          </div>
          <p className="mt-2 text-2xl font-bold text-foreground">
            {hub.orders_summary.pending_refunds + hub.support_summary.open_tickets}
          </p>
          <p className="mt-1 text-[11px] text-muted-foreground">
            {hub.orders_summary.pending_refunds} açık iade ·{" "}
            {hub.support_summary.open_tickets} destek talebi
          </p>
        </button>
      </div>

      {/* Güvenli Alıcı ↔ Satıcı Hesap Geçiş Kartı */}
      <div className="rounded-xl border bg-card p-4 sm:p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3">
            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
              <Store className="h-5 w-5" />
            </div>
            <div>
              <h3 className="text-sm font-semibold text-foreground">
                {sellerBridge.state === "active_seller"
                  ? "Onaylı Satıcı Hesabınız Aktif"
                  : sellerBridge.state === "approved_no_store"
                    ? "Satıcı Başvurunuz Onaylandı — Mağaza Kurulumu"
                    : sellerBridge.state === "application_in_progress"
                      ? `Satıcı Başvuru Durumu: ${sellerBridge.application?.status_label ?? "İnceleniyor"}`
                      : "SportoOnline'da Satıcı Olmak İster misiniz?"}
              </h3>

              {sellerBridge.state === "active_seller" && (
                <p className="mt-0.5 text-xs text-muted-foreground">
                  Aktif mağaza:{" "}
                  <span className="font-medium text-foreground">
                    {sellerBridge.stores.map((s) => s.name).join(", ")}
                  </span>{" "}
                  — Satıcı panelinden ürün, sipariş ve hakedişlerinizi yönetebilirsiniz.
                </p>
              )}

              {sellerBridge.state === "approved_no_store" && (
                <p className="mt-0.5 text-xs text-muted-foreground">
                  Hesabınız onaylandı. Satıcı paneline giriş yaparak mağazanızı aktif
                  edebilirsiniz.
                </p>
              )}

              {sellerBridge.state === "application_in_progress" && sellerBridge.application && (
                <div className="mt-1 space-y-1 text-xs text-muted-foreground">
                  <p>
                    Takip Kodu:{" "}
                    <span className="font-mono font-semibold text-foreground">
                      {sellerBridge.application.tracking_code || "-"}
                    </span>{" "}
                    · Onay tamamlanmadan satıcı panel yetkisi açılmaz.
                  </p>
                  {sellerBridge.application.admin_note && (
                    <p className="text-amber-700 dark:text-amber-400">
                      Not: {sellerBridge.application.admin_note}
                    </p>
                  )}
                </div>
              )}

              {sellerBridge.state === "none" && (
                <p className="mt-0.5 text-xs text-muted-foreground">
                  Aynı e-posta adresinizle kurumsal satıcı başvurusu yapabilir, onay sonrası
                  alıcı ve satıcı deneyiminizi güvenle yönetebilirsiniz.
                </p>
              )}
            </div>
          </div>

          <div className="shrink-0">
            {sellerBridge.can_access_seller_panel && sellerBridge.seller_panel_url ? (
              <a
                href={sellerBridge.seller_panel_url}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center gap-1.5 rounded-md bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
              >
                Satıcı Paneline Geç
                <ExternalLink className="h-3.5 w-3.5" />
              </a>
            ) : sellerBridge.state === "application_in_progress" ? (
              <Button asChild size="sm" variant="outline">
                <Link
                  href={
                    sellerBridge.application?.tracking_code
                      ? `${ROUTES.SELLER_REGISTER}?takip=${encodeURIComponent(sellerBridge.application.tracking_code)}`
                      : ROUTES.SELLER_REGISTER
                  }
                >
                  {sellerBridge.application?.can_resubmit
                    ? "Eksik Belgeleri Tamamla"
                    : "Başvuruyu Takip Et"}
                  <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                </Link>
              </Button>
            ) : (
              <Button asChild size="sm" variant="outline">
                <Link href={ROUTES.SELLER_REGISTER}>
                  Satıcı Başvurusu Yap
                  <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                </Link>
              </Button>
            )}
          </div>
        </div>
      </div>

      {/* Son Siparişler Özeti */}
      <div className="rounded-xl border bg-card p-4 sm:p-5">
        <div className="mb-3 flex items-center justify-between">
          <h3 className="text-sm font-semibold text-foreground">
            Son Siparişler &amp; Teslimat Durumu
          </h3>
          <button
            type="button"
            onClick={() => onSelectTab("orders")}
            className="text-xs font-medium text-primary hover:underline"
          >
            Tümünü Gör
          </button>
        </div>
        {hub.orders_summary.recent.length === 0 ? (
          <p className="text-xs text-muted-foreground">
            Henüz siparişiniz bulunmuyor.
          </p>
        ) : (
          <div className="divide-y rounded-lg border text-xs">
            {hub.orders_summary.recent.map((order) => (
              <div
                key={order.id}
                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5"
              >
                <div>
                  <p className="font-semibold text-foreground">
                    #{order.invoice_number || order.id}
                    {order.store_name ? ` · ${order.store_name}` : ""}
                  </p>
                  <p className="text-muted-foreground">
                    {order.created_at
                      ? new Date(order.created_at).toLocaleDateString("tr-TR")
                      : "-"}{" "}
                    · {order.status_label}
                  </p>
                </div>
                <div className="flex items-center gap-3">
                  <span className="font-semibold text-foreground">
                    {formatTry(order.order_amount)}
                  </span>
                  <Link
                    href={`/siparis/${order.id}`}
                    className="rounded border px-2.5 py-1 font-medium text-primary hover:bg-primary/5"
                  >
                    Detay
                  </Link>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Aktif Kuponlar */}
      {hub.financial_assets.coupons.items.length > 0 && (
        <div className="rounded-xl border bg-card p-4 sm:p-5">
          <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold text-foreground">
            <Tag className="h-4 w-4 text-primary" />
            Kullanılabilir Kuponlarınız
          </h3>
          <div className="grid gap-2.5 sm:grid-cols-2">
            {hub.financial_assets.coupons.items.map((coupon) => (
              <div
                key={coupon.id}
                className="flex items-center justify-between rounded-lg border border-dashed border-primary/40 bg-primary/5 px-3 py-2.5 text-xs"
              >
                <div>
                  <p className="font-mono font-bold text-primary">{coupon.code}</p>
                  <p className="text-muted-foreground">{coupon.title}</p>
                </div>
                <span className="rounded bg-white px-2 py-0.5 font-semibold text-foreground shadow-sm">
                  {coupon.discount_type === "percentage"
                    ? `%${coupon.discount}`
                    : formatTry(coupon.discount)}
                </span>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Kişisel Alışveriş Asistanı & Gizlilik Tercihleri */}
      <div className="rounded-xl border bg-card p-4 sm:p-5 space-y-4">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div>
            <h3 className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
              <Sparkles className="h-4 w-4 text-primary" />
              Kişisel Alışveriş Asistanı &amp; Gizlilik Tercihleri
            </h3>
            <p className="mt-0.5 text-xs text-muted-foreground">
              Öneri kişiselleştirmesi ile pazarlama iletileri birbirinden bağımsızdır;
              istediğiniz zaman kapatabilirsiniz.
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              disabled={preferenceMutation.isPending}
              onClick={() =>
                preferenceMutation.mutate({
                  personalization_enabled: !hub.preferences.personalization_enabled,
                })
              }
              className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors ${
                hub.preferences.personalization_enabled
                  ? "border-emerald-300 bg-emerald-50 text-emerald-800"
                  : "border-muted bg-muted/40 text-muted-foreground"
              }`}
            >
              <CheckCircle2 className="h-3.5 w-3.5" />
              Öneriler: {hub.preferences.personalization_enabled ? "Açık" : "Kapalı"}
            </button>
            <button
              type="button"
              disabled={preferenceMutation.isPending}
              onClick={() =>
                preferenceMutation.mutate({
                  marketing_consent: !hub.preferences.marketing_consent,
                })
              }
              className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors ${
                hub.preferences.marketing_consent
                  ? "border-blue-300 bg-blue-50 text-blue-800"
                  : "border-muted bg-muted/40 text-muted-foreground"
              }`}
            >
              <ShieldCheck className="h-3.5 w-3.5" />
              Pazarlama İzni: {hub.preferences.marketing_consent ? "Açık" : "Kapalı"}
            </button>
          </div>
        </div>

        {!hub.preferences.personalization_enabled ? (
          <p className="rounded-lg bg-muted/40 p-3 text-xs text-muted-foreground">
            Kişiselleştirilmiş ürün önerileri tercihiniz doğrultusunda kapalıdır.
          </p>
        ) : hub.recommendations.length > 0 ? (
          <div className="space-y-2.5">
            {hub.recommendation_reason && (
              <p className="text-[11px] text-muted-foreground">
                Neden önerildi? {hub.recommendation_reason}
              </p>
            )}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {hub.recommendations.slice(0, 6).map((item) => (
                <Link
                  key={item.id}
                  href={`/urun/${item.slug}`}
                  className="group rounded-lg border bg-background p-2.5 transition-colors hover:border-primary/50"
                >
                  <div className="relative mb-2 aspect-square overflow-hidden rounded bg-muted">
                    {item.image_url && (
                      <Image
                        src={item.image_url}
                        alt={item.name}
                        fill
                        sizes="(max-width: 640px) 45vw, 180px"
                        className="object-cover transition-transform group-hover:scale-105"
                      />
                    )}
                  </div>
                  <p className="line-clamp-2 text-xs font-medium text-foreground">
                    {item.name}
                  </p>
                </Link>
              ))}
            </div>
          </div>
        ) : (
          <p className="text-xs text-muted-foreground">
            Favorilerinize ürün eklediğinizde veya sipariş verdiğinizde stoktaki uyumlu
            ürünler burada şeffaf gerekçesiyle listelenir.
          </p>
        )}
      </div>

      {/* Son Görüntülenenler */}
      {recentViewedItems.length > 0 && (
        <div className="rounded-xl border bg-card p-4 sm:p-5">
          <div className="mb-3 flex items-center justify-between">
            <h3 className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
              <Clock className="h-4 w-4 text-primary" />
              Son Görüntülenen Ürünler
            </h3>
            <button
              type="button"
              onClick={() => onSelectTab("recently_viewed")}
              className="text-xs font-medium text-primary hover:underline"
            >
              Tümünü Gör ({recentViewedItems.length})
            </button>
          </div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {recentViewedItems.slice(0, 4).map((item) => (
              <Link
                key={item.id}
                href={`/urun/${item.slug}`}
                className="rounded-lg border p-2 text-xs hover:border-primary/50"
              >
                <p className="line-clamp-2 font-medium text-foreground">{item.name}</p>
              </Link>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
