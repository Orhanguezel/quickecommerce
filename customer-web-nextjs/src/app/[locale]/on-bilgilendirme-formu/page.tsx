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
  const data = await getPageContent("on-bilgilendirme-formu", locale);

  return {
    title: data?.meta_title || "Ön Bilgilendirme Formu",
    description:
      data?.meta_description ||
      "Sportoonline mesafeli satış öncesi tüketici ön bilgilendirme formu",
    alternates: {
      canonical: `/${locale}/on-bilgilendirme-formu`,
      languages: {
        tr: "/tr/on-bilgilendirme-formu",
        en: "/en/on-bilgilendirme-formu",
      },
    },
  };
}

export default async function PreInformationFormPage({ params }: Props) {
  const { locale } = await params;
  const data = await getPageContent("on-bilgilendirme-formu", locale);
  const t = await getTranslations({ locale, namespace: "common" });

  return (
    <ContentPageClient
      title="Ön Bilgilendirme Formu"
      content={pageContentOrFallback(data?.content, policyContent.preInformationForm)}
      breadcrumbs={[
        { label: t("home"), href: "/" },
        { label: "Ön Bilgilendirme Formu" },
      ]}
    />
  );
}
