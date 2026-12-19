import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Star } from "lucide-react";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { ROUTES } from "@/config/routes";
import { Link, redirect } from "@/i18n/routing";

export const metadata: Metadata = {
  title: "Siparişi Değerlendir",
  robots: { index: false, follow: false },
  referrer: "no-referrer",
};

export default async function OrderReviewPage({
  params,
}: {
  params: Promise<{ locale: string; reference: string }>;
}) {
  const { locale, reference } = await params;
  if (reference !== "ornek") {
    if (!/^[1-9][0-9]{0,15}$/.test(reference)) notFound();
    redirect({
      href: `${ROUTES.ORDER_DETAIL(reference)}?degerlendir=ilk#degerlendirme`,
      locale,
    });
  }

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
          <section aria-label="Örnek sipariş" className="rounded-lg border bg-muted/40 p-4">
            <h2 className="font-semibold">Örnek sipariş</h2>
            <p className="mt-1 text-sm leading-6 text-muted-foreground">
              Müşteriler giriş yaptıktan sonra Siparişlerim bölümünde teslim aldıkları ürünü seçip değerlendirebilir.
            </p>
          </section>
          <div className="flex flex-wrap gap-x-5 gap-y-2 border-t pt-4 text-sm">
            <Link href={ROUTES.ORDERS} className="underline underline-offset-4">Siparişlerim</Link>
            <Link href={ROUTES.CONTACT} className="underline underline-offset-4">Yardım alın</Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
