"use client";

import { useState } from "react";
import {
  Award,
  Check,
  Clock,
  Copy,
  Gift,
  Loader2,
  Sparkles,
  TicketPercent,
} from "lucide-react";
import { Link } from "@/i18n/routing";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  useLoyaltyCampaignQuery,
  useLoyaltyInfoQuery,
  useLoyaltyRedeemMutation,
  useLoyaltyVouchersQuery,
} from "@/modules/loyalty/loyalty.service";
import { formatLoyaltyPoints, formatLoyaltyValue } from "@/modules/loyalty/loyalty-format";
import type { LoyaltyTransactionType } from "@/modules/loyalty/loyalty.type";

interface Props {
  enabled: boolean;
}

const TYPE_LABEL: Record<LoyaltyTransactionType, string> = {
  order: "Sipariş",
  review: "Değerlendirme",
  redeem: "Çeke dönüştürüldü",
  revoke: "İptal/iade",
  expire: "Süresi doldu",
  manual: "Düzenleme",
};

export function LoyaltyTab({ enabled }: Props) {
  const [page, setPage] = useState(1);
  const [redeemPoints, setRedeemPoints] = useState("");
  const [error, setError] = useState("");
  const [copiedCode, setCopiedCode] = useState("");

  const { data, isLoading, refetch } = useLoyaltyInfoQuery(page, enabled);
  const { data: campaignData } = useLoyaltyCampaignQuery();
  const { data: vouchersData } = useLoyaltyVouchersQuery(enabled);
  const redeem = useLoyaltyRedeemMutation();

  const info = data?.data;
  const rules = info?.rules;
  const campaign = campaignData?.data;
  const balance = info?.balance ?? 0;
  const pending = info?.pending_balance ?? 0;
  const vouchers = vouchersData?.data ?? [];
  const reviewRewardsActive =
    campaign?.active &&
    (campaign.review_bonus_with_image > 0 || campaign.review_bonus_no_image > 0);

  const formatDate = (value?: string | null) =>
    value ? new Date(value).toLocaleDateString("tr-TR") : "";

  const earnRate = info?.earning_enabled ? rules?.earn_per_currency ?? 0 : 0;
  const minPoints = rules?.min_redeem_points ?? 0;
  const canRedeem = Boolean(info?.redeem_enabled) && balance >= minPoints;

  const pointsToValue = (points: number) => {
    if (!rules?.redeem_points_per_unit) return 0;
    return (points / rules.redeem_points_per_unit) * rules.redeem_value;
  };
  const points = Number(redeemPoints);
  const redemptionValue = pointsToValue(points);
  const minimumValue = rules?.min_redeem_value ?? pointsToValue(minPoints);

  const handleRedeem = async () => {
    setError("");
    if (!Number.isSafeInteger(points) || points <= 0) {
      setError("Puanı tam sayı olarak girin.");
      return;
    }
    if (points < minPoints) {
      setError(`En az ${minPoints.toLocaleString("tr-TR")} puan bozdurabilirsiniz.`);
      return;
    }
    if (points > balance) {
      // Bekleyen puan bozdurulamaz; musteri toplami gorup sasirmasin diye
      // ayrimi burada da soyluyoruz.
      setError(
        pending > 0
          ? `Kullanılabilir puanınız: ${balance.toLocaleString("tr-TR")}. ` +
              `${pending.toLocaleString("tr-TR")} puanınız hâlâ beklemede.`
          : `Yetersiz puan. Bakiyeniz: ${balance.toLocaleString("tr-TR")}`,
      );
      return;
    }

    if (redemptionValue < 0.005) {
      setError("İndirim çeki oluşturmak için daha fazla puan girin.");
      return;
    }

    try {
      await redeem.mutateAsync(points);
      setRedeemPoints("");
    } catch (e: unknown) {
      const message =
        (e as { response?: { data?: { message?: string } } })?.response?.data?.message ??
        "Puan bozdurulamadı, lütfen tekrar deneyin.";
      setError(message);
    }
  };

  const copyCode = async (code: string) => {
    try {
      await navigator.clipboard.writeText(code);
      setCopiedCode(code);
      setTimeout(() => setCopiedCode(""), 2000);
    } catch {
      // Pano erisimi yoksa sessizce gec; kod zaten ekranda yaziyor.
    }
  };

  if (isLoading) {
    return (
      <div className="flex min-h-[30vh] items-center justify-center">
        <Loader2 className="h-8 w-8 animate-spin text-primary" />
      </div>
    );
  }

  if (!info) {
    return (
      <div className="rounded-lg border bg-card p-4 text-sm">
        <p>Puan bilgileriniz şu anda yüklenemedi.</p>
        <Button className="mt-3" variant="outline" size="sm" onClick={() => refetch()}>
          Tekrar dene
        </Button>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      {/* Bakiye */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div className="rounded-lg border bg-card p-4">
          <div className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
            <Award className="h-4 w-4 text-primary" />
            Kullanılabilir puan
          </div>
          <p className="text-2xl font-bold text-primary">
            {balance.toLocaleString("tr-TR")}
          </p>
        </div>
        {/* Bekleyen puan AYRI gosterilir: musteri toplami gorup bozduramayinca
            "puanim kayboldu" diye destek acar. */}
        <div className="rounded-lg border bg-card p-4">
          <div className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
            <Clock className="h-4 w-4 text-blue-600" />
            Bekleyen puan
          </div>
          <p className="text-2xl font-bold text-blue-600">
            {pending.toLocaleString("tr-TR")}
          </p>
          {pending > 0 && info?.next_available_at && (
            <p className="mt-1 text-xs text-muted-foreground">
              {formatDate(info.next_available_at)} tarihinde açılıyor
            </p>
          )}
        </div>
        <div className="rounded-lg border bg-card p-4">
          <div className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
            <Gift className="h-4 w-4 text-green-600" />
            İndirim çeki karşılığı
          </div>
          <p className="text-xl font-bold text-green-600">
            {formatLoyaltyValue(info.balance_value)}
          </p>
        </div>
        <div className="rounded-lg border bg-card p-4">
          <div className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
            <TicketPercent className="h-4 w-4 text-orange-600" />
            Çeklerim
          </div>
          <p className="text-xl font-bold text-orange-600">
            {vouchers.filter((v) => !v.is_used && !v.is_expired).length}
          </p>
        </div>
      </div>

      {/* Misafir hesabi uyarisi: puan biriktirebilir ama hesabini
          tamamlamadan takip etmesi/kullanmasi zor. */}
      {info?.is_guest && (
        <div className="rounded-lg border border-primary/40 bg-primary/5 p-4 text-sm">
          <p className="font-semibold">Hesabınızı tamamlayın</p>
          <p className="mt-1 text-muted-foreground">
            Misafir olarak alışveriş yaptınız. Puanlarınızı her cihazdan takip
            edebilmek ve indirim çeklerinizi rahatça kullanabilmek için bir
            şifre belirleyip hesabınızı tamamlayın.
          </p>
          <Button asChild size="sm" className="mt-3">
            <Link href="/hesabim?tab=password">Şifre Belirle</Link>
          </Button>
        </div>
      )}

      {/* Nasil kazanilir */}
      {rules && (
        <div className="rounded-lg border bg-muted/40 p-4 text-sm">
          <div className="mb-2 flex items-center gap-2 font-semibold">
            <Sparkles className="h-4 w-4 text-primary" />
            Nasıl çalışır?
          </div>
          <ul className="ml-1 space-y-1 text-muted-foreground">
            {earnRate > 0 && (
              <li>
                • Siparişiniz teslim edildiğinde her 1 TL alışverişe{" "}
                <strong>{formatLoyaltyPoints(earnRate)} puan</strong> kazanırsınız.
              </li>
            )}
            {reviewRewardsActive && (
              <li>
                • Onaylanan ürün değerlendirmeleri puan kazandırır.{" "}
                <Link href="/hesabim?tab=reviews" className="underline underline-offset-2">
                  Değerlendirme ödüllerini gör
                </Link>
              </li>
            )}
            {rules.hold_days > 0 && (earnRate > 0 || reviewRewardsActive) && (
              <li>
                • Puanlar kazanıldıktan <strong>{rules.hold_days} gün</strong> sonra
                kullanılabilir.
              </li>
            )}
            {(earnRate > 0 || reviewRewardsActive) && campaign?.discounted_order_rule && (
              <li>• {campaign.discounted_order_rule}</li>
            )}
            {info.redeem_enabled && (
              <>
                <li>
                  • <strong>{formatLoyaltyPoints(rules.redeem_points_per_unit)} puan</strong> ={" "}
                  <strong>{formatLoyaltyValue(rules.redeem_value)} indirim çeki</strong>. Çek
                  oluşturmak için en az {formatLoyaltyPoints(minPoints)} kullanılabilir puan
                  gerekir{minimumValue > 0
                    ? ` (${formatLoyaltyValue(minimumValue)})`
                    : ""}.
                </li>
                <li>
                  • Çekler {rules.voucher_min_order > 0
                    ? `${formatLoyaltyValue(rules.voucher_min_order)} ve üzeri sepetlerde kullanılabilir ve `
                    : ""}
                  {rules.voucher_valid_days} gün geçerlidir. {campaign?.voucher_combination_rule}
                </li>
              </>
            )}
          </ul>
          {campaign?.terms_url && (
            <Link href={campaign.terms_url} className="mt-2 inline-block text-primary underline underline-offset-2">
              Puan Programı Koşulları
            </Link>
          )}
        </div>
      )}

      {/* Bozdurma */}
      <div className="rounded-lg border bg-card p-4 sm:p-6">
        <h2 className="mb-3 text-lg font-bold">Puanlarımı Kullan</h2>

        {!info?.redeem_enabled ? (
          <p className="text-sm text-muted-foreground">
            Puan kullanımı şu anda kapalı.
          </p>
        ) : (
          <>
            <div className="flex flex-col gap-2 sm:flex-row">
              <Input
                type="number"
                inputMode="numeric"
                min={minPoints}
                max={balance}
                step={1}
                aria-label="Kullanılacak puan"
                placeholder={`En az ${formatLoyaltyPoints(minPoints)} puan`}
                value={redeemPoints}
                onChange={(e) => {
                  setRedeemPoints(e.target.value);
                  setError("");
                }}
                className="sm:max-w-[200px]"
              />
              <Button
                onClick={handleRedeem}
                disabled={!canRedeem || !redeemPoints || redeem.isPending}
                className="shrink-0"
              >
                {redeem.isPending ? (
                  <Loader2 className="mr-1.5 h-4 w-4 animate-spin" />
                ) : (
                  <Gift className="mr-1.5 h-4 w-4" />
                )}
                Çeke Dönüştür
              </Button>
            </div>

            {Number.isSafeInteger(points) && points >= minPoints && points <= balance && redemptionValue >= 0.005 && (
              <p className="mt-2 text-sm text-muted-foreground">
                {formatLoyaltyPoints(points)} puan ={" "}
                <strong className="text-foreground">
                  {formatLoyaltyValue(redemptionValue)}
                </strong>{" "}
                indirim çeki
              </p>
            )}

            {!canRedeem && balance < minPoints && (
              <p className="mt-2 text-sm text-muted-foreground">
                Çek oluşturmak için en az{" "}
                {minPoints.toLocaleString("tr-TR")} puana ulaşmanız gerekiyor.{" "}
                {(minPoints - balance).toLocaleString("tr-TR")} puan kaldı.
              </p>
            )}

            {pending > 0 && (
              <p className="mt-2 text-sm text-blue-600">
                {pending.toLocaleString("tr-TR")} puanınız beklemede
                {info?.next_available_at
                  ? `; ${formatDate(info.next_available_at)} tarihinden itibaren`
                  : ""}{" "}
                kullanabileceksiniz.
              </p>
            )}

            {error && (
              <p className="mt-2 text-sm text-red-600 dark:text-red-400">{error}</p>
            )}
          </>
        )}
      </div>

      {/* Cekler */}
      {vouchers.length > 0 && (
        <div className="rounded-lg border bg-card p-4 sm:p-6">
          <h2 className="mb-3 text-lg font-bold">Çeklerim</h2>
          <div className="space-y-2">
            {vouchers.map((v) => {
              const inactive = v.is_used || v.is_expired;
              return (
                <div
                  key={v.coupon_code}
                  className={`flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 ${
                    inactive ? "opacity-50" : "border-primary/40 bg-primary/5"
                  }`}
                >
                  <div className="min-w-0">
                    <div className="flex items-center gap-2">
                      <code className="font-mono text-sm font-bold">
                        {v.coupon_code}
                      </code>
                      {!inactive && (
                        <button
                          type="button"
                          onClick={() => copyCode(v.coupon_code)}
                          className="text-muted-foreground hover:text-foreground"
                          aria-label="Kodu kopyala"
                        >
                          {copiedCode === v.coupon_code ? (
                            <Check className="h-4 w-4 text-green-600" />
                          ) : (
                            <Copy className="h-4 w-4" />
                          )}
                        </button>
                      )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                      {v.min_order_value > 0
                        ? `${formatLoyaltyValue(v.min_order_value)} ve üzeri sepetlerde geçerli`
                        : "Minimum sepet tutarı yok"}
                      {v.end_date
                        ? ` • ${new Date(v.end_date).toLocaleDateString("tr-TR")} tarihine kadar`
                        : ""}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="font-bold text-primary">
                      {formatLoyaltyValue(v.discount)}
                    </p>
                    {v.is_used && (
                      <p className="text-xs text-muted-foreground">Kullanıldı</p>
                    )}
                    {!v.is_used && v.is_expired && (
                      <p className="text-xs text-muted-foreground">Süresi doldu</p>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Hareketler */}
      <div className="rounded-lg border bg-card p-4 sm:p-6">
        <h2 className="mb-3 text-lg font-bold">Puan Geçmişi</h2>

        {!info?.transactions?.length ? (
          <p className="py-6 text-center text-sm text-muted-foreground">
            Henüz puan hareketiniz yok.
          </p>
        ) : (
          <>
            <div className="divide-y">
              {info.transactions.map((tx) => (
                <div
                  key={tx.id}
                  className="flex items-center justify-between gap-3 py-3"
                >
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium">
                      {tx.description || TYPE_LABEL[tx.type] || tx.type}
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {new Date(tx.created_at).toLocaleDateString("tr-TR")}
                      {tx.is_pending && tx.available_at
                        ? ` • ${formatDate(tx.available_at)} tarihinde kullanıma açılacak`
                        : tx.expires_at
                          ? ` • ${formatDate(tx.expires_at)} tarihinde sona erer`
                          : ""}
                    </p>
                  </div>
                  <span
                    className={`shrink-0 font-bold ${
                      tx.is_pending
                        ? "text-blue-600"
                        : tx.points > 0
                          ? "text-green-600"
                          : "text-orange-600"
                    }`}
                  >
                    {tx.points > 0 ? "+" : ""}
                    {tx.points.toLocaleString("tr-TR")}
                  </span>
                </div>
              ))}
            </div>

            {(data?.meta?.last_page ?? 1) > 1 && (
              <div className="mt-4 flex items-center justify-center gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => p - 1)}
                >
                  Önceki
                </Button>
                <span className="text-sm text-muted-foreground">
                  {page} / {data?.meta?.last_page}
                </span>
                <Button
                  size="sm"
                  variant="outline"
                  disabled={page >= (data?.meta?.last_page ?? 1)}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Sonraki
                </Button>
              </div>
            )}
          </>
        )}
      </div>
    </div>
  );
}
