import type { Metadata } from "next";
import { cache } from "react";
import { getTranslations } from "next-intl/server";
import { fetchAPI } from "@/lib/api-server";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { ContentPageClient } from "@/components/common/content-page-client";
import { pageContentOrFallback, policyContent } from "../policy-content";

interface Props {
  params: Promise<{ locale: string }>;
}

interface CmsPagePayload {
  meta_title?: string | null;
  meta_description?: string | null;
  content?: string | null;
}

const getPageContent = cache(
  async (slug: string, locale: string): Promise<CmsPagePayload | null> => {
    try {
      return await fetchAPI<CmsPagePayload>(`${API_ENDPOINTS.PAGES}/${slug}`, {}, locale);
    } catch {
      return null;
    }
  }
);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const data = await getPageContent("satici-sozlesmesi", locale);

  return {
    title: data?.meta_title || "Satıcı Sözleşmesi",
    description:
      data?.meta_description ||
      "Sportoonline pazaryeri satıcı sözleşmesi, başvuru ve mağaza yükümlülükleri",
    alternates: {
      canonical: `/${locale}/satici-sozlesmesi`,
      languages: {
        tr: "/tr/satici-sozlesmesi",
        en: "/en/satici-sozlesmesi",
      },
    },
  };
}

export default async function SellerAgreementPage({ params }: Props) {
  const { locale } = await params;
  const data = await getPageContent("satici-sozlesmesi", locale);
  const t = await getTranslations({ locale, namespace: "common" });

  return (
    <ContentPageClient
      title="Satıcı Sözleşmesi"
      content={pageContentOrFallback(data?.content, policyContent.sellerAgreement)}
      breadcrumbs={[
        { label: t("home"), href: "/" },
        { label: "Satıcı Sözleşmesi" },
      ]}
    />
  );
}
