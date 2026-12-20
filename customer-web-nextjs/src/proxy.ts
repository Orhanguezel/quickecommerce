import createMiddleware from 'next-intl/middleware';
import { NextResponse, type NextRequest } from 'next/server';
import { routing } from './i18n/routing';
import { API_ENDPOINTS } from './endpoints/api-endpoints';
import { fetchAPI } from './lib/api-server';
import { getGoneSlugs } from './lib/gone-products';
import { isDisplayableProductCategory, withSubtreeProductCounts } from './modules/site/category-utils';
import type { Category } from './modules/site/site.type';

const intlMiddleware = createMiddleware(routing);

/**
 * "en" locale 2026-07-27'de kaldirildi (bkz. i18n/routing.ts).
 *
 * Locale listesinden cikarmak TEK BASINA YETMEZ: next-intl artik "/en/..."
 * yolunu locale olarak tanimaz ve 404 uretir. Google'da indekslenmis /en/
 * URL'leri oldugu icin bunlar 404 yerine Turkce karsiligina KALICI olarak
 * yonlendirilir (308: kalici, metod ve govdeyi korur).
 */
function englishRedirect(request: NextRequest): NextResponse | null {
  const { pathname, search } = request.nextUrl;
  if (pathname !== '/en' && !pathname.startsWith('/en/')) return null;

  const rest = pathname.slice('/en'.length);
  const target = new URL(`/tr${rest}${search}`, request.url);
  return NextResponse.redirect(target, 308);
}

const PRODUCT_PATH = /^\/[a-z]{2}\/urun\/(.+)$/;

// Some old /category/ links refer to categories that have since been removed.
// Redirect only if the current catalog has the same sellable category.
async function legacyCategoryRedirect(request: NextRequest): Promise<NextResponse | null> {
  const match = /^\/tr\/category\/([^/]+)\/?$/.exec(request.nextUrl.pathname);
  if (!match) return null;

  let slug: string;
  try {
    slug = decodeURIComponent(match[1]);
  } catch {
    return null;
  }

  try {
    const result = await fetchAPI<{ data: Category[] }>(
      API_ENDPOINTS.CATEGORIES, { per_page: 1000, all: "true" }, "tr"
    );
    const category = withSubtreeProductCounts(result.data).find(item => item.category_slug === slug);
    if (!category || !isDisplayableProductCategory(category)) return null;
    const target = request.nextUrl.clone();
    target.pathname = `/tr/kategori/${encodeURIComponent(slug)}`;
    return NextResponse.redirect(target, 308);
  } catch {
    return new NextResponse(null, { status: 503, headers: { "Retry-After": "60" } });
  }
}

/**
 * Katalogdan kalici olarak kaldirilmis urunler icin 404 yerine 410 Gone.
 * 404 "su an yok" (Google tekrar tekrar dener), 410 "kalici olarak yok"
 * (indeksten hizla duser). Liste backend'den gelir ve 1 saat cache'lenir;
 * liste alinamazsa hicbir sey yapilmaz ve akis normal 404'e duser.
 */
async function goneResponse(request: NextRequest): Promise<NextResponse | null> {
  const match = PRODUCT_PATH.exec(request.nextUrl.pathname);
  if (!match) return null;

  let slug = match[1];
  // Eski scraper URL'lerinde cift encode edilmis, gecersiz byte'lar bulunuyor
  // (orn. "%2580" -> "%80"). Ilk decode basarili olsa bile ikinci katman
  // URIError atip Next.js'i 500'e dusurebilir. En fazla iki kati guvenle ac;
  // bozuk encoding kalirsa bunun kalici olarak gecersiz bir urun URL'i oldugunu
  // bildir ve uygulama router'ina gecirme.
  for (let pass = 0; pass < 2; pass += 1) {
    try {
      const decoded = decodeURIComponent(slug);
      if (decoded === slug) break;
      slug = decoded;
    } catch {
      return new NextResponse(null, {
        status: 410,
        headers: {
          'cache-control': 'public, max-age=86400',
          'x-robots-tag': 'noindex',
        },
      });
    }
  }

  const gone = await getGoneSlugs();
  if (!gone.has(slug)) return null;

  const body = `<!doctype html>
<html lang="tr"><head><meta charset="utf-8"/>
<meta name="robots" content="noindex"/>
<title>Ürün kaldırıldı</title></head>
<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">
<h1>Bu ürün artık satışta değil</h1>
<p>Aradığınız ürün katalogdan kalıcı olarak kaldırıldı.</p>
<p><a href="/tr">Ana sayfaya dön</a> &middot; <a href="/tr/urunler">Tüm ürünler</a></p>
</body></html>`;

  return new NextResponse(body, {
    status: 410,
    headers: {
      'content-type': 'text/html; charset=utf-8',
      'cache-control': 'public, max-age=3600',
    },
  });
}

export default async function proxy(request: NextRequest) {
  const redirect = englishRedirect(request);
  if (redirect) return redirect;

  const category = await legacyCategoryRedirect(request);
  if (category) return category;

  const gone = await goneResponse(request);
  if (gone) return gone;

  return intlMiddleware(request);
}

export const config = {
  matcher: ['/((?!api|_next|.*\\..*).*)'],
};
