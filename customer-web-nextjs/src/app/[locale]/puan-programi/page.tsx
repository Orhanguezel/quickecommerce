import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { fetchAPI } from "@/lib/api-server";
import { buildPageTitle, localizedAlternates, SITE_NAME } from "@/lib/seo";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { ContentPageClient } from "@/components/common/content-page-client";
import { formatLoyaltyPoints, formatLoyaltyValue } from "@/modules/loyalty/loyalty-format";
import type { LoyaltyCampaign, LoyaltyCampaignResponse } from "@/modules/loyalty/loyalty.type";

interface Props {
  params: Promise<{ locale: string }>;
}

interface PageMetadata {
  title?: string;
  meta_title?: string;
  meta_description?: string;
}

const SLUG = "sadakat-programi";
const TITLE = "Puan Programı Koşulları";

function getPageMetadata(locale: string) {
  return fetchAPI<PageMetadata>(`${API_ENDPOINTS.PAGES}/${SLUG}`, {}, locale).catch(() => null);
}

function getTermsContent(rules: LoyaltyCampaign | undefined) {
  if (!rules) return "<p>Puan programı koşulları şu anda yüklenemiyor.</p>";

  const earnsFromReviews = rules.active &&
    (rules.review_bonus_with_image > 0 || rules.review_bonus_no_image > 0);

  return `
    <h2>Puan kazanma</h2>
    ${rules.active ? `
      ${rules.earn_per_currency > 0 ? `
        <p>İndirimsiz sipariş teslim edildiğinde her 1 TL alışveriş
          <strong>${formatLoyaltyPoints(rules.earn_per_currency)} puan</strong> kazandırır.</p>
      ` : ""}
      ${earnsFromReviews ? `
        <ul>
          ${rules.review_bonus_with_image > 0 ? `
            <li>Onaylanan fotoğraflı değerlendirme <strong>${formatLoyaltyPoints(rules.review_bonus_with_image)} puan</strong> kazandırır.</li>
          ` : ""}
          ${rules.review_bonus_no_image > 0 ? `
            <li>Onaylanan fotoğrafsız değerlendirme <strong>${formatLoyaltyPoints(rules.review_bonus_no_image)} puan</strong> kazandırır.</li>
          ` : ""}
        </ul>
        <p>Değerlendirme puanı yıldız sayısından bağımsızdır. Her ürün bir kez, her sipariş
          en fazla ${formatLoyaltyPoints(rules.max_per_order)} ürün için değerlendirme puanı kazandırır.
          Ödül verilen değerlendirmeler ürün sayfasında belirtilir.</p>
      ` : ""}
      <p><strong>Kupon veya sepet kampanyası indirimi kullanılan siparişlerde alışveriş ve
        değerlendirme puanı verilmez.</strong> Bu kurala puan çeki kullanılan siparişler de dahildir.
        Ürünün sepete eklenmeden önce gösterilen satış fiyatı bu kuraldan ayrı değerlendirilir.</p>
      ${rules.hold_days > 0 ? `
        <p>Puanlar teslimat veya değerlendirme onayından ${formatLoyaltyPoints(rules.hold_days)}
          gün sonra kullanılabilir.</p>
      ` : ""}
    ` : "<p>Yeni puan kazanımı şu anda kapalı.</p>"}

    <h2>Puanları kullanma</h2>
    ${rules.redeem_enabled ? `
      <p><strong>${formatLoyaltyPoints(rules.redeem_points_per_unit)} puan = ${formatLoyaltyValue(rules.redeem_value)} indirim çeki.</strong>
        Çek oluşturmak için en az ${formatLoyaltyPoints(rules.min_redeem_points)} kullanılabilir puan gerekir.</p>
      <p>Her çek hesaba özeldir ve bir kez kullanılabilir. Oluşturulduğu tarihten itibaren
        ${formatLoyaltyPoints(rules.voucher_valid_days)} gün geçerlidir.
        ${rules.voucher_min_order > 0 ? `Çekler ${formatLoyaltyValue(rules.voucher_min_order)}
          ve üzeri sepetlerde kullanılabilir.` : ""}</p>
      <p><strong>Puan çeki indirimli ürünlerle, başka bir kuponla veya sepet kampanyası indirimiyle birleştirilemez.</strong>
        Bir sepette tek kupon kullanılabilir.</p>
    ` : "<p>Puanların çeke dönüştürülmesi şu anda kapalı.</p>"}
    <p>Puan hareketlerini ve çekleri Hesabım içindeki Puanlarım bölümünde görebilirsiniz.</p>

    <h2>Puanların geçerlilik süresi</h2>
    <p>Puanlar kullanıma açıldıkları tarihten itibaren ${formatLoyaltyPoints(rules.points_expire_days)}
      gün geçerlidir. Bekleme süresi bu süreye dahil değildir.</p>

    <h2>İptal ve iade</h2>
    <p>İptal veya iade edilen siparişlerden kazanılan alışveriş ve değerlendirme puanları geri alınır.
      Bekleyen puanlar iptal edilir. Kullanıma açılmış puanlar, mevcut kullanılabilir bakiye
      tutarını aşmayacak şekilde geri alınır.</p>

    <h2>Programda değişiklik ve sonlandırma</h2>
    <p>Sportoonline kazanım ve kullanım oranlarını değiştirebilir veya programı sonlandırabilir.
      Program sonlandırılırsa biriken puanlar duyurulan tarihe kadar kullanılabilir. Oluşturulmuş
      çekler kendi geçerlilik süreleri boyunca kullanılabilir.</p>

    <h2>Kötüye kullanım ve iletişim</h2>
    <p>Sahte değerlendirme veya sipariş tespit edildiğinde kazanılan puanlar iptal edilebilir ve hesap
      programdan çıkarılabilir. Programla ilgili sorularınız için müşteri hizmetlerine ulaşabilirsiniz.</p>
  `;
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const data = await getPageMetadata(locale);

  return {
    title: { absolute: buildPageTitle([data?.meta_title, TITLE], SITE_NAME) },
    description:
      data?.meta_description ||
      "Sportoonline Puan Programı. Puan kazanma, kullanım ve indirim çeki koşulları.",
    alternates: {
      canonical: `/${locale}/puan-programi`,
      languages: localizedAlternates("/puan-programi"),
    },
  };
}

export default async function LoyaltyTermsPage({ params }: Props) {
  const { locale } = await params;
  const [data, campaign, t] = await Promise.all([
    getPageMetadata(locale),
    fetchAPI<LoyaltyCampaignResponse>(API_ENDPOINTS.LOYALTY_CAMPAIGN, {}, locale).catch(() => null),
    getTranslations({ locale, namespace: "common" }),
  ]);

  return (
    <ContentPageClient
      title={data?.title || TITLE}
      content={getTermsContent(data ? campaign?.data : undefined)}
      breadcrumbs={[{ label: t("home"), href: "/" }, { label: TITLE }]}
    />
  );
}
