"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import {
  AlertCircle,
  CreditCard,
  Info,
  Loader2,
  ShieldAlert,
  X,
} from "lucide-react";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { useBaseService } from "@/lib/base-service";

export interface InstallmentOptionItem {
  installment_number: number;
  monthly_price: number;
  total_price: number;
  fee_amount: number;
  fee_rate: number;
}

export interface InstallmentCardFamily {
  card_family: string;
  bank_name: string;
  card_type: string;
  card_association: string;
  commercial: boolean;
  options: InstallmentOptionItem[];
}

export interface IyzicoInstallmentMatrix {
  provider: string;
  provider_available: boolean;
  provider_supports_installments: boolean;
  price: number;
  max_installment: number;
  card_families: InstallmentCardFamily[];
  notice: string | null;
}

export interface ProductInstallmentsResponse {
  product_id: number;
  product_slug: string;
  eligible: boolean;
  max_installment: number;
  enabled_installments: number[];
  reason: string | null;
  source: string;
  source_category_name: string | null;
  iyzico: IyzicoInstallmentMatrix;
}

interface ProductInstallmentsTabProps {
  productSlug: string;
  price: number;
  currencySymbol?: string;
}

function formatAmount(amount: number, currencySymbol: string): string {
  const formatted = new Intl.NumberFormat("tr-TR", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount);
  return `${formatted} ${currencySymbol}`;
}

export function ProductInstallmentsTab({
  productSlug,
  price,
  currencySymbol = "₺",
}: ProductInstallmentsTabProps) {
  const [binInput, setBinInput] = useState("");
  const normalizedBin = binInput.replace(/\D/g, "").slice(0, 6);
  const effectiveBin = normalizedBin.length === 6 ? normalizedBin : "";

  const { getAxiosInstance } = useBaseService(API_ENDPOINTS.PRODUCT_INSTALLMENTS);

  const installmentsQuery = useQuery<ProductInstallmentsResponse>({
    queryKey: ["product-installments", productSlug, Number(price.toFixed(2)), effectiveBin],
    enabled: Boolean(productSlug),
    staleTime: 5 * 60 * 1000,
    retry: 1,
    queryFn: async () => {
      const api = getAxiosInstance();
      const params: Record<string, string | number> = {};
      if (price > 0) {
        params.price = Number(price.toFixed(2));
      }
      if (effectiveBin) {
        params.bin = effectiveBin;
      }
      const response = await api.get<ProductInstallmentsResponse>(
        `${API_ENDPOINTS.PRODUCT_INSTALLMENTS}/${encodeURIComponent(productSlug)}/installments`,
        { params }
      );
      return response.data;
    },
  });

  if (installmentsQuery.isLoading) {
    return (
      <div className="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground">
        <Loader2 className="h-4 w-4 animate-spin text-primary" />
        <span>Taksit seçenekleri yükleniyor...</span>
      </div>
    );
  }

  if (installmentsQuery.isError || !installmentsQuery.data) {
    return (
      <div className="flex flex-col items-start gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm">
        <div className="flex items-center gap-2 font-medium text-destructive">
          <AlertCircle className="h-4 w-4 shrink-0" />
          <span>Taksit bilgileri şu anda alınamadı.</span>
        </div>
        <button
          type="button"
          onClick={() => installmentsQuery.refetch()}
          className="rounded-md border bg-background px-3 py-1.5 text-xs font-medium hover:bg-muted"
        >
          Tekrar Dene
        </button>
      </div>
    );
  }

  const data = installmentsQuery.data;
  const { iyzico } = data;
  const effectivePrice = iyzico?.price || price;

  if (!data.eligible) {
    return (
      <div className="rounded-lg border border-amber-300/70 bg-amber-50/70 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
        <div className="flex items-start gap-3">
          <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
          <div className="space-y-1">
            <h3 className="text-sm font-semibold text-foreground">
              Bu ürün taksitli satışa kapalıdır (Tek Çekim)
            </h3>
            <p className="text-sm text-muted-foreground">
              {data.reason ??
                "BDDK ve kategori kuralları gereği bu ürün yalnızca tek çekim olarak ödenebilir."}
            </p>
            <p className="text-xs text-muted-foreground">
              {data.source_category_name ? `Kural kaynağı: ${data.source_category_name} · ` : ""}
              Tek çekim tutarı:{" "}
              <span className="font-medium text-foreground">
                {formatAmount(effectivePrice, currencySymbol)}
              </span>
            </p>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-start gap-3">
          <CreditCard className="mt-0.5 h-5 w-5 shrink-0 text-primary" />
          <div>
            <h3 className="text-sm font-semibold text-foreground">
              iyzico Güvenli Ödeme · Taksit Bilgisi
            </h3>
            <p className="text-xs text-muted-foreground">
              Bu ürün kategori kurallarına göre en fazla{" "}
              <span className="font-semibold text-foreground">
                {data.max_installment} taksit
              </span>{" "}
              destekler. Kartınızın ilk 6 hanesini girerek kartınıza özel seçenekleri görebilirsiniz.
            </p>
          </div>
        </div>

        <div className="flex items-center gap-2">
          <div className="relative">
            <input
              type="text"
              inputMode="numeric"
              maxLength={6}
              value={normalizedBin}
              onChange={(event) =>
                setBinInput(event.target.value.replace(/\D/g, "").slice(0, 6))
              }
              placeholder="Kart ilk 6 hane"
              aria-label="Kart ilk 6 hane (BIN)"
              className="w-40 rounded-md border bg-background px-3 py-1.5 pr-7 text-xs placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
            />
            {normalizedBin.length > 0 && (
              <button
                type="button"
                onClick={() => setBinInput("")}
                aria-label="Kart BIN filtresini temizle"
                className="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
              >
                <X className="h-3.5 w-3.5" />
              </button>
            )}
          </div>
        </div>
      </div>

      {!iyzico.provider_supports_installments || iyzico.card_families.length === 0 ? (
        <div className="rounded-lg border bg-card p-4">
          <div className="flex items-start gap-3">
            <Info className="mt-0.5 h-5 w-5 shrink-0 text-primary" />
            <div className="space-y-1">
              <p className="text-sm font-medium text-foreground">
                {iyzico.provider_available
                  ? "iyzico şu anda yalnızca tek çekim sunuyor."
                  : "Taksit seçenekleri şu anda doğrulanamıyor."}
              </p>
              <p className="text-xs text-muted-foreground">
                {iyzico.notice ??
                  "Üye işyeri veya seçilen kart için canlı taksit tablosu aktif olduğunda banka/kart ailesi bazında taksit tutarları burada otomatik olarak listelenir."}
              </p>
              <p className="pt-1 text-xs font-medium text-foreground">
                {iyzico.provider_available ? "Tek çekim tutarı" : "Ürün fiyatı"}: {formatAmount(effectivePrice, currencySymbol)}
              </p>
            </div>
          </div>
        </div>
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {iyzico.card_families.map((family, idx) => (
            <div
              key={`${family.card_family}-${family.bank_name}-${idx}`}
              className="overflow-hidden rounded-lg border bg-card"
            >
              <div className="flex items-center justify-between border-b bg-muted/40 px-4 py-2.5">
                <div>
                  <h4 className="text-sm font-semibold text-foreground">
                    {family.card_family || family.bank_name}
                  </h4>
                  {family.bank_name && family.bank_name !== family.card_family && (
                    <p className="text-xs text-muted-foreground">
                      {family.bank_name}
                    </p>
                  )}
                </div>
                {family.card_association && (
                  <span className="rounded bg-background px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                    {family.card_association}
                  </span>
                )}
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-xs">
                  <thead>
                    <tr className="border-b bg-muted/20 text-left text-muted-foreground">
                      <th className="px-3 py-2 font-medium">Taksit</th>
                      <th className="px-3 py-2 font-medium">Aylık</th>
                      <th className="px-3 py-2 font-medium">Toplam</th>
                      <th className="px-3 py-2 text-right font-medium">Vade</th>
                    </tr>
                  </thead>
                  <tbody>
                    {family.options.map((option) => {
                      const isZeroFee = option.fee_amount <= 0.01;
                      return (
                        <tr
                          key={option.installment_number}
                          className="border-b last:border-b-0 odd:bg-background even:bg-muted/10"
                        >
                          <td className="px-3 py-2 font-semibold text-foreground">
                            {option.installment_number === 1
                              ? "Tek Çekim"
                              : `${option.installment_number} Taksit`}
                          </td>
                          <td className="px-3 py-2 text-foreground">
                            {formatAmount(option.monthly_price, currencySymbol)}
                          </td>
                          <td className="px-3 py-2 font-medium text-foreground">
                            {formatAmount(option.total_price, currencySymbol)}
                          </td>
                          <td className="px-3 py-2 text-right">
                            {option.installment_number === 1 || isZeroFee ? (
                              <span className="font-medium text-emerald-600 dark:text-emerald-400">
                                Vade Farksız
                              </span>
                            ) : (
                              <span className="text-muted-foreground">
                                +{formatAmount(option.fee_amount, currencySymbol)}
                              </span>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          ))}
        </div>
      )}

      <p className="text-[11px] text-muted-foreground">
        Not: Sepetinizde taksit kısıtlı (ör. spor beslenmesi / gıda takviyesi) bir ürün
        bulunması hâlinde BDDK kuralları gereği tüm sepet tek çekim olarak ödenir.
      </p>
    </div>
  );
}
