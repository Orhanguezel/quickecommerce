import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { fetchAPI } from "@/lib/api-server";
import { buildPageTitle, localizedAlternates, SITE_NAME } from "@/lib/seo";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { ContentPageClient } from "@/components/common/content-page-client";

interface Props {
  params: Promise<{ locale: string }>;
}

interface TermsPage {
  content?: string;
  meta_title?: string;
  meta_description?: string;
}

const SLUG = "sadakat-programi";
const TITLE = "Puan Programı Koşulları";

function getTermsPage(locale: string) {
  return fetchAPI<TermsPage>(`${API_ENDPOINTS.PAGES}/${SLUG}`, {}, locale, 0).catch(() => null);
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const data = await getTermsPage(locale);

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
  const [data, t] = await Promise.all([
    getTermsPage(locale),
    getTranslations({ locale, namespace: "common" }),
  ]);

  return (
    <ContentPageClient
      title={TITLE}
      content={data?.content ?? "<p>Puan programı koşulları şu anda yüklenemiyor.</p>"}
      breadcrumbs={[{ label: t("home"), href: "/" }, { label: TITLE }]}
    />
  );
}
