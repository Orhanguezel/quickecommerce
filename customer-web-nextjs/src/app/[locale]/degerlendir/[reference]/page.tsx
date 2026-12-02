import type { Metadata } from "next";
import { cookies } from "next/headers";
import { notFound } from "next/navigation";
import { Star } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { ProductReviewCta } from "@/components/product/review-cta";
import { ROUTES } from "@/config/routes";
import { API_ENDPOINTS } from "@/endpoints/api-endpoints";
import { Link } from "@/i18n/routing";
import { AUTH_TOKEN_KEY } from "@/lib/constants";
import type { OrderDetailResponse } from "@/modules/order/order.type";

export const metadata: Metadata = {
  title: "Siparişi Değerlendir",
  robots: { index: false, follow: false },
  referrer: "no-referrer",
};

async function loadOrder(reference: string, token: string, locale: string) {
  const apiUrl = process.env.NEXT_PUBLIC_REST_API_ENDPOINT || "https://sportoonline.com/api/v1";

  try {
    const response = await fetch(`${apiUrl}${API_ENDPOINTS.ORDERS}/${reference}`, {
      cache: "no-store",
      redirect: "error",
      headers: { Accept: "application/json", Authorization: `Bearer ${token}`, "X-localization": locale },
      signal: AbortSignal.timeout(10000),
    });
    if (response.status === 401) return { state: "login" } as const;
    if (response.status === 403 || response.status === 404) return { state: "missing" } as const;
    if (!response.ok) return { state: "error" } as const;

    const { order_data: order }: OrderDetailResponse = await response.json();
    return { state: "ready", order } as const;
  } catch {
    return { state: "error" } as const;
  }
}

export default async function OrderReviewPage({
  params,
}: {
  params: Promise<{ locale: string; reference: string }>;
}) {
  const { locale, reference } = await params;
  const isExample = reference === "ornek";
  if (!isExample && !/^[1-9][0-9]{0,15}$/.test(reference)) notFound();

  const token = isExample ? undefined : (await cookies()).get(AUTH_TOKEN_KEY)?.value;
  const result = token ? await loadOrder(reference, token, locale) : { state: "login" } as const;
  const order = result.state === "ready" ? result.order : undefined;
  const products = order?.order_details?.filter(item => item.product_slug || item.review_status) ?? [];

  return (
    <div className="mx-auto max-w-2xl px-4 py-10 sm:py-16">
      <Card className="rounded-xl border border-solid">
        <CardHeader className="gap-3 px-5 pt-6 sm:px-8 sm:pt-8">
          <div className="grid size-10 place-items-center rounded-lg bg-primary/10 text-primary">
            <Star className="size-5" aria-hidden="true" />
          </div>
          <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">Siparişi Değerlendir</h1>
          <p className="text-sm leading-6 text-muted-foreground sm:text-base">
            Teslim aldığınız ürünleri puanlayabilir ve deneyiminizi paylaşabilirsiniz.
          </p>
        </CardHeader>
        <CardContent className="space-y-5 px-5 pb-6 sm:px-8 sm:pb-8">
          {isExample ? (
            <section aria-label="Örnek sipariş" className="rounded-lg border bg-muted/40 p-4">
              <h2 className="font-semibold">Örnek sipariş</h2>
              <p className="mt-1 text-sm leading-6 text-muted-foreground">
                Müşteriler giriş yaptıktan sonra teslim edilen ürünlerini burada görür ve değerlendirecekleri ürünü seçer.
              </p>
            </section>
          ) : result.state === "login" ? (
            <div className="space-y-3">
              <p className="text-sm">Ürünlerinizi görmek için siparişi verdiğiniz hesabınızla giriş yapın.</p>
              <Button asChild>
                <Link href={{ pathname: ROUTES.LOGIN, query: { redirect: `/degerlendir/${reference}` } }}>
                  Giriş Yap
                </Link>
              </Button>
            </div>
          ) : result.state === "missing" ? (
            <p role="status" className="text-sm">Bu sipariş hesabınızda bulunamadı. Sipariş verirken kullandığınız hesabı kontrol edin.</p>
          ) : result.state === "error" || !order ? (
            <p role="status" className="text-sm">Sipariş yüklenemedi. Sayfayı yenileyip tekrar deneyebilirsiniz.</p>
          ) : order.status !== "delivered" ? (
            <p role="status" className="text-sm">Bu sipariş teslim edildiğinde ürünlerinizi değerlendirebilirsiniz.</p>
          ) : products.length > 0 ? (
            <ul className="divide-y rounded-lg border px-4">
              {products.map(item => (
                <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-4">
                  <span className="min-w-0 break-words text-sm font-medium">{item.product_name}</span>
                  <ProductReviewCta status={order.status} orderId={order.order_id} detail={item} />
                </li>
              ))}
            </ul>
          ) : (
            <p role="status" className="text-sm">Bu siparişte değerlendirmeye açık ürün bulunamadı.</p>
          )}
          <div className="flex flex-wrap gap-x-5 gap-y-2 border-t pt-4 text-sm">
            <Link href={ROUTES.ORDERS} className="underline underline-offset-4">Siparişlerim</Link>
            <Link href={ROUTES.CONTACT} className="underline underline-offset-4">Yardım alın</Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
