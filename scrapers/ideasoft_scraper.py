"""
Ortak IdeaSoft / Ticimax tarzi urun scraper cekirdegi (Scrapling stealth).
-------------------------------------------------------------------------
proteinavm.com ve eprotein.com.tr gibi siteler IdeaSoft altyapisini kullanir
ve SERT bir Cloudflare duvari arkasindadir; duz `requests`/`curl` 403 veya
challenge sayfasi dondurur. Bu yuzden tum istekler scraper-service uzerinden
(stealth tarayici) gider:
    https://scraper.guezelwebdesign.com/api/v1/scrape  (mode: stealthy)

Akis:
  1. /sitemap.xml -> alt sitemap'ler (sitemap/products/N.xml) -> urun URL'leri
  2. her urun sayfasi stealth ile cekilir
  3. sayfadaki JSON-LD `Product` parse edilir (fiyat TRY, sku, brand, gorsel,
     aciklama, stok durumu)

Cikti semasi everlast_scraper.py / shopify_scraper.py ile birebir aynidir
-> `sync:source-prices` ve `import:products` degisiklik gerektirmeden calisir.

Fiyatlar zaten TRY (TL) -> kur cevirme YOK.

scrape() fonksiyonu maraton_scraper_v2.py paterni ile birebir aynidir
(endpoint, header, payload).

Kullanim (wrapper'lar uzerinden):
  SCRAPER_URL=https://scraper.guezelwebdesign.com \\
  SCRAPER_API_KEY=scraper-sportoonline-... \\
    python3 scrapers/proteinavm_scraper.py [--limit 5]
"""

from __future__ import annotations

import json
import os
import re
import sys
import time
from dataclasses import dataclass
from html import unescape
from urllib import request as urlrequest
from urllib.error import HTTPError, URLError

from bs4 import BeautifulSoup

from shopify_scraper import clean_description_html, make_slug, resolve_relative_urls, strip_html  # noqa: F401

# Varsayilan YEREL servis (2026-06-21): dis scraper.guezelwebdesign.com kaldirildi,
# CF-agir IdeaSoft/Ticimax sitelerinde ~1s'de HTTP 500 doruyordu.
SCRAPER_URL = os.environ.get("SCRAPER_URL", "http://127.0.0.1:8200").rstrip("/")
SCRAPER_API_KEY = os.environ.get("SCRAPER_API_KEY", "")
SCRAPER_FALLBACK_URL = os.environ.get("SCRAPER_FALLBACK_URL", "").rstrip("/")
SCRAPER_FALLBACK_API_KEY = os.environ.get("SCRAPER_FALLBACK_API_KEY", "")
SCRAPER_TIMEOUT = int(os.environ.get("SCRAPER_TIMEOUT", "90"))
# Ulasilamayan kaynak saatlerce denenmez: 2026-12-22'de proteinavm 20 saatte 96/96
# basarisiz istekle hem zinciri hem yedek scraper sunucusunun CPU'sunu kilitledi.
MAX_CONSECUTIVE_FAILURES = int(os.environ.get("SCRAPER_MAX_CONSECUTIVE_FAILURES", "5"))
MAX_FALLBACK_FAILURES = int(os.environ.get("SCRAPER_MAX_FALLBACK_FAILURES", "3"))
_fallback_failures = 0


@dataclass
class ScrapeResult:
    ok: bool
    status: int | None
    html: str | None
    error: str | None = None


def _scrape_endpoint(base_url: str, api_key: str, payload: dict) -> tuple[dict | None, str | None]:
    payload = {
        **payload,
    }
    body = json.dumps(payload).encode("utf-8")
    req = urlrequest.Request(
        f"{base_url}/api/v1/scrape",
        data=body,
        headers={
            "Authorization": f"Bearer {api_key}",
            "Content-Type": "application/json",
            "Cache-Control": "no-cache",
            # Servis onundeki CF, varsayilan Python-urllib UA'sini 403'ler.
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
        },
        method="POST",
    )
    data = None
    last_error = None
    for attempt in range(3):
        try:
            with urlrequest.urlopen(req, timeout=SCRAPER_TIMEOUT + 30) as resp:
                data = json.loads(resp.read().decode("utf-8"))
            break
        except (HTTPError, URLError, TimeoutError, json.JSONDecodeError) as exc:
            last_error = str(exc)
            if attempt < 2:
                time.sleep(5 * (attempt + 1))
    return data, last_error


def scrape(url: str, mode: str = "stealthy", solve_cf: bool = True) -> ScrapeResult:
    """Scrape with transient retries and an isolated-service fallback."""
    global _fallback_failures
    if not SCRAPER_URL or not SCRAPER_API_KEY:
        return ScrapeResult(False, None, None, "scraper_env_missing")

    payload = {
        "url": url,
        "mode": mode,
        "options": {
            "headless": True,
            # Ticimax/IdeaSoft pages keep analytics/socket requests alive.
            "network_idle": False,
            "timeout": SCRAPER_TIMEOUT,
            "solve_cloudflare": solve_cf,
        },
        "return_html": True,
    }
    data, last_error = _scrape_endpoint(SCRAPER_URL, SCRAPER_API_KEY, payload)

    primary_failed = data is None or not bool(data.get("success"))
    fallback_ready = (
        SCRAPER_FALLBACK_URL
        and SCRAPER_FALLBACK_API_KEY
        and SCRAPER_FALLBACK_URL != SCRAPER_URL
        and _fallback_failures < MAX_FALLBACK_FAILURES
    )
    if primary_failed and fallback_ready:
        fallback_data, fallback_error = _scrape_endpoint(
            SCRAPER_FALLBACK_URL,
            SCRAPER_FALLBACK_API_KEY,
            payload,
        )
        if fallback_data is not None and fallback_data.get("success"):
            _fallback_failures = 0
        else:
            _fallback_failures += 1
            if _fallback_failures == MAX_FALLBACK_FAILURES:
                print("  yedek scraper art arda basarisiz, bu calismada kapatildi", flush=True)
        if fallback_data is not None:
            data = fallback_data
            last_error = fallback_error
        elif fallback_error:
            last_error = f"primary={last_error or data.get('error') if data else last_error}; fallback={fallback_error}"

    if data is None:
        return ScrapeResult(False, None, None, last_error)

    return ScrapeResult(
        ok=bool(data.get("success")),
        status=data.get("status_code"),
        html=data.get("html"),
        error=data.get("error"),
    )


def fetch_plain(url: str, timeout: int = 25) -> str | None:
    """Duz HTTP GET (CF korumasiz sitemap/XML icin). Basarisizsa None.

    Ticimax/IdeaSoft sitemap path'leri (/sitemap.xml, /sitemap/products/N.xml)
    Cloudflare challenge'i ile korunMUYOR; bunlari pahali stealth tarayici yerine
    dogrudan cekmek hem hizli (0.2s) hem guvenilir. Yalnizca urun detay sayfalari
    CF arkasindadir, onlar scrape() ile cekilmeye devam eder.
    """
    req = urlrequest.Request(
        url,
        headers={
            "User-Agent": (
                "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
                "(KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"
            ),
            "Accept": "application/xml,text/xml,text/html,*/*",
        },
    )
    try:
        with urlrequest.urlopen(req, timeout=timeout) as resp:
            if getattr(resp, "status", 200) != 200:
                return None
            return resp.read().decode("utf-8", "replace")
    except (HTTPError, URLError, TimeoutError, OSError):
        return None


def fetch_sitemap(url: str) -> str | None:
    """Sitemap/XML cek: once duz HTTP (hizli), <loc> yoksa stealth fallback."""
    html = fetch_plain(url)
    if html and "<loc>" in html:
        return html
    res = scrape(url)
    return res.html if res.ok else None


def _clean_price(text) -> float | None:
    """'6.900,00 TL' / '6900.00' -> 6900.0. Gecersizse None."""
    if text is None:
        return None
    t = re.sub(r"[^\d.,]", "", str(text))
    if not t:
        return None
    if "," in t and "." in t:
        t = t.replace(".", "").replace(",", ".")
    elif "," in t:
        t = t.replace(",", ".")
    try:
        val = float(t)
        return round(val, 2) if val > 0 else None
    except ValueError:
        return None


def discover_product_urls(site_base: str) -> list[str]:
    """sitemap.xml -> products alt sitemap'leri -> tum urun URL'leri."""
    sitemap_index = f"{site_base}/sitemap.xml"
    print(f"[1/3] Sitemap index cekiliyor: {sitemap_index}", flush=True)
    root_html = fetch_sitemap(sitemap_index)
    if not root_html:
        print("  HATA: sitemap index alinamadi (duz HTTP + stealth basarisiz)", file=sys.stderr)
        return []

    locs = re.findall(r"<loc>\s*([^<\s]+)\s*</loc>", root_html)
    product_sitemaps = [u for u in locs if "/products/" in u or "sitemap/products" in u]

    # Sitemap index degil de dogrudan urun sitemap'i gelmis olabilir.
    if not product_sitemaps and any("/sitemap/" not in u for u in locs):
        print("  sitemap.xml dogrudan urun listesi gibi gorunuyor", flush=True)
        return list(dict.fromkeys(locs))

    print(f"  {len(product_sitemaps)} urun alt sitemap'i bulundu", flush=True)
    urls: list[str] = []
    for sm in product_sitemaps:
        sm_html = fetch_sitemap(sm)
        if not sm_html:
            print(f"  alt sitemap atlandi: {sm}", flush=True)
            continue
        sm_urls = re.findall(r"<loc>\s*([^<\s]+)\s*</loc>", sm_html)
        urls.extend(sm_urls)
        print(f"  {sm.rsplit('/', 1)[-1]}: +{len(sm_urls)} URL", flush=True)
    return list(dict.fromkeys(urls))


def discover_category_product_urls(
    site_base: str,
    category_paths: list[str],
    max_pages: int = 15,
    delay: float = 1.0,
    page_param: str = "sayfa",
) -> list[str]:
    """Belirli kategori sayfalarindaki urun URL'lerini dondurur.

    Neden sitemap yetmiyor: sitemap tum magazayi duz liste olarak verir, kategori
    bilgisi tasimaz. "Sadece spor-outdoor urunlerini cek" gibi bir istek icin
    kategori sayfasini gezmek gerekir.

    Neden kategori sayfasindaki href'ler dogrudan kullanilamaz: Ticimax/IdeaSoft
    kategori sayfasindaki linkler urun, marka ve alt kategori linkleriyle ayni
    formatta (/slug). Ayirt etmek icin sitemap'teki urun slug kumesi ile
    KESISIM alinir — sitemap'te olan slug kesin urundur.

    Sayfalama: ?{page_param}=N. Yeni urun gelmeyen ilk sayfada durulur.
    DIKKAT: Ticimax'ta parametre "sayfa"dir; "?page=2" SESSIZCE yok sayilip
    sayfa 1 doner (yanlis parametreyle tarama 80 urunde biter, 176'yi gormez).
    Yeni bir site eklerken parametreyi once dogrula.
    """
    all_products = discover_product_urls(site_base)
    if not all_products:
        return []
    slug_to_url = {u.rstrip("/").rsplit("/", 1)[-1]: u for u in all_products}
    print(f"  sitemap urun slug havuzu: {len(slug_to_url)}", flush=True)

    found: dict[str, str] = {}
    for path in category_paths:
        path = "/" + path.strip("/")
        print(f"\n[1b/3] Kategori taraniyor: {site_base}{path}", flush=True)
        before_category = len(found)
        for page in range(1, max_pages + 1):
            url = f"{site_base}{path}" if page == 1 else f"{site_base}{path}?{page_param}={page}"
            res = scrape(url, mode="stealthy")
            if not res.ok or not res.html:
                print(f"  sayfa {page}: FAIL ({res.error}) — kategori durduruldu", flush=True)
                break

            hrefs = {
                h.strip("/").rsplit("/", 1)[-1]
                for h in re.findall(r'href="(/[^"?#]{4,})"', res.html)
            }
            page_slugs = hrefs & slug_to_url.keys()
            new = [s for s in page_slugs if s not in found]
            for s in new:
                found[s] = slug_to_url[s]
            print(f"  sayfa {page}: {len(page_slugs)} urun ({len(new)} yeni) | toplam {len(found)}", flush=True)

            if not new:
                print(f"  sayfa {page} yeni urun getirmedi — kategori bitti", flush=True)
                break
            time.sleep(delay)
        print(f"  {path}: +{len(found) - before_category} urun", flush=True)

    return list(found.values())


def _jsonld_product(html: str) -> dict | None:
    """Sayfadaki ilk JSON-LD `Product` nesnesini dondurur (@graph dahil)."""
    for block in re.findall(
        r'<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>',
        html, re.S | re.I,
    ):
        try:
            data = json.loads(block.strip(), strict=False)
        except ValueError:
            continue
        candidates = data if isinstance(data, list) else [data]
        for item in list(candidates):
            if isinstance(item, dict) and isinstance(item.get("@graph"), list):
                candidates.extend(item["@graph"])
        for item in candidates:
            if isinstance(item, dict):
                t = item.get("@type")
                if t == "Product" or (isinstance(t, list) and "Product" in t):
                    return item
    return None


def _offer(jsonld: dict) -> dict:
    offers = (jsonld or {}).get("offers")
    if isinstance(offers, list):
        return offers[0] if offers else {}
    if isinstance(offers, dict):
        return offers
    return {}


def _images_from_jsonld(value) -> list[str]:
    if not value:
        return []
    if isinstance(value, str):
        return [value] if value.startswith("http") else []
    out: list[str] = []
    if isinstance(value, list):
        for v in value:
            if isinstance(v, str) and v.startswith("http"):
                out.append(v)
            elif isinstance(v, dict) and str(v.get("url", "")).startswith("http"):
                out.append(v["url"])
    elif isinstance(value, dict) and str(value.get("url", "")).startswith("http"):
        out.append(value["url"])
    return out


def _product_detail_model(html: str) -> dict | None:
    """Decode Ticimax's embedded model without relying on a fragile regex."""
    match = re.search(r"\bvar\s+productDetailModel\s*=\s*", html)
    if not match:
        return None
    try:
        model = json.JSONDecoder().raw_decode(html[match.end():])[0]
    except (json.JSONDecodeError, TypeError, ValueError):
        return None
    return model if isinstance(model, dict) else None


def _variants_from_product_model(model: dict) -> tuple[list[dict], list[dict]]:
    """Return exact Ticimax variants and option metadata.

    `products` contains the actual SKU/price/stock rows. `productVariantData`
    contains one colour/size value per product row and links through `urunID`.
    """
    raw_variants = model.get("products")
    option_rows = model.get("productVariantData") or []
    if not isinstance(raw_variants, list) or len(raw_variants) <= 1 or not isinstance(option_rows, list):
        return [], []

    variants: list[dict] = []
    option_names = []
    for row in option_rows:
        if not isinstance(row, dict):
            continue
        name = str(row.get("ekSecenekTipiTanim") or "Seçenek").strip()
        if name not in option_names:
            option_names.append(name)
    # Ticimax may emit the same dimensions in a different order for individual
    # combinations. Keep a stable order so option1 always means the same thing.
    preferred_order = {"Renk": 0, "Beden": 1, "Numara": 2}
    discovery_order = {name: index for index, name in enumerate(option_names)}
    option_names.sort(key=lambda name: (preferred_order.get(name, 100), discovery_order[name]))
    option_values: dict[str, list[str]] = {name: [] for name in option_names}
    for raw in raw_variants:
        if not isinstance(raw, dict) or raw.get("id") is None:
            continue
        selected = [row for row in option_rows
                    if isinstance(row, dict) and row.get("urunID") == raw.get("id")]
        if not selected:
            # Ticimax may include a non-selectable parent record.
            if raw.get("anaUrun"):
                continue
            raise ValueError("Ticimax variant option mapping is incomplete")

        attributes: dict[str, str] = {}
        for row in selected:
            name = str(row.get("ekSecenekTipiTanim") or "Seçenek").strip()
            value = str(row.get("tanim") or "").strip()
            if not value or name in attributes:
                continue
            attributes[name] = value
            if value not in option_values[name]:
                option_values[name].append(value)
        if not attributes or len(attributes) > 3:
            raise ValueError("Ticimax variant has invalid option dimensions")
        if "stokAdedi" not in raw or "aktif" not in raw:
            raise ValueError("Ticimax variant stock evidence is missing")

        original = round(float(raw.get("satisFiyati") or 0) + float(raw.get("satisKDV") or 0), 2)
        discount = round(float(raw.get("indirimliFiyati") or 0) + float(raw.get("indirimliKDV") or 0), 2)
        price = discount if 0 < discount < original else original
        if price <= 0:
            raise ValueError("Ticimax variant price is invalid")
        stock = max(0, int(float(raw["stokAdedi"]))) if raw["aktif"] and model.get("productActive", True) else 0
        labels = [attributes[name] for name in option_names if name in attributes]
        variants.append({
            "source_variant_id": str(raw["id"]),
            "sku": str(raw.get("stokKodu") or raw.get("barkod") or f"VAR-{raw['id']}").strip(),
            "barcode": str(raw.get("barkod") or "").strip(),
            "title": " / ".join(labels),
            "price": price,
            "compare_at_price": original if price < original else None,
            "available": stock > 0,
            "stock_quantity": stock,
            **{f"option{i + 1}": labels[i] if i < len(labels) else None for i in range(3)},
        })

    options = [{"name": name, "values": option_values[name]} for name in option_names]
    return variants, options


def parse_product(html: str, url: str, vendor: str, default_category: str) -> dict | None:
    """JSON-LD Product -> standart (everlast) sema. Yoksa None."""
    jsonld = _jsonld_product(html)
    if not jsonld:
        return None
    soup = BeautifulSoup(html, "html.parser")

    name = unescape(str(jsonld.get("name") or "")).strip()
    if not name:
        return None

    offer = _offer(jsonld)
    # AggregateOffer durumunda offer.price olmaz, sadece lowPrice + highPrice
    # bulunur (cesitli varyantlar). lowPrice'i alirsak en kucuk varyantin
    # fiyatini kullaniriz -> urun sayfasinda gosterilen varsayilan fiyatin
    # YARISI gibi gorunebilir (kullanici bug raporu 2026-05-23). Bu yuzden:
    # 1) offer.price varsa onu kullan (tek offer durumu)
    # 2) yoksa highPrice (under-selling olmasin)
    # 3) son fallback lowPrice
    price = _clean_price(offer.get("price"))
    if price is None:
        price = _clean_price(offer.get("highPrice")) or _clean_price(offer.get("lowPrice"))

    # IdeaSoft JSON-LD'de indirim ayri verilmez; offer.price guncel (satis)
    # fiyatidir. piyasa/eski fiyat HTML markup'tan denenir.
    discounted_price = None
    original_price = price
    old_m = re.search(
        r'(?:spanPiyasaFiyat[ıi]|productOldPrice|product-old-price|line-through)[^>]*>'
        r'\s*([^<]+?)\s*<',
        html, re.I,
    )
    if old_m:
        old_price = _clean_price(old_m.group(1))
        if old_price and price and old_price > price:
            original_price = old_price
            discounted_price = price

    # Stok: JSON-LD availability varsa onu kullan.
    # Bazi IdeaSoft kurulumlari (orn. eprotein) availability alanini hic
    # vermez -> bu durumda urun "stokta" kabul edilir. Sayfa metni icinde
    # "tukendi" aramak GUVENILMEZ: kelime IdeaSoft JS dil paketinde
    # (urunlistesi_tukendi) her sayfada sabit gecer -> yanlis negatif uretir.
    avail_raw = str(offer.get("availability") or "").lower()
    avail_raw = avail_raw.replace("/", "").replace("_", "").replace("-", "")
    page_text = soup.get_text(" ", strip=True).lower()
    out_of_stock_terms = (
        "stokta yok",
        "stok yok",
        "tükendi",
        "tukenmiştir",
        "tükenmiştir",
        "out of stock",
        "sold out",
        "gelince haber ver",
    )
    html_out_of_stock = any(term in page_text for term in out_of_stock_terms)

    if "outofstock" in avail_raw or "soldout" in avail_raw or "discontinued" in avail_raw:
        in_stock = False
    elif avail_raw:
        in_stock = (
            "instock" in avail_raw
            or "preorder" in avail_raw
            or "backorder" in avail_raw
        )
    elif html_out_of_stock:
        in_stock = False
    else:
        in_stock = True

    sku = str(jsonld.get("sku") or jsonld.get("mpn") or "").strip()
    if sku.startswith("{{") or sku.startswith("("):
        sku = ""

    barcode = str(jsonld.get("gtin13") or jsonld.get("gtin") or "").strip()

    brand = jsonld.get("brand")
    if isinstance(brand, dict):
        brand = brand.get("name", "")
    brand = (brand or "").strip()

    images = _images_from_jsonld(jsonld.get("image"))
    if not images:
        og = re.search(r'<meta\s+property=["\']og:image["\']\s+content=["\']([^"\']+)["\']', html, re.I)
        if og and og.group(1).startswith("http"):
            images.append(og.group(1).strip())

    desc_html = resolve_relative_urls(clean_description_html(str(jsonld.get("description") or "")), url)
    desc_text = strip_html(desc_html)

    slug = url.rstrip("/").rsplit("/", 1)[-1] or make_slug(name)

    variant_price = original_price if discounted_price is None else discounted_price
    result = {
        "name": name,
        "slug": slug,
        "url": url,
        "category": default_category,
        "parent_category": None,
        "vendor": brand or vendor,
        "product_type": "",
        "description_html": desc_html,
        "description_text": desc_text,
        "original_price": original_price,
        "discounted_price": discounted_price,
        "discount_rate": None,
        "sku": sku,
        "barcode": barcode,
        "available": in_stock,
        "specifications": [],
        "all_image_urls": images,
        "thumbnail_url": images[0] if images else "",
        "variants": [{
            "title": "Default Title",
            "sku": sku,
            "barcode": barcode,
            "price": variant_price,
            "compare_at_price": original_price if discounted_price is not None else None,
            "available": in_stock,
            "option1": None,
            "option2": None,
            "option3": None,
        }],
        "options": [],
        "downloaded_images": [],
        "tags": [],
    }

    model = _product_detail_model(html)
    if model:
        variants, options = _variants_from_product_model(model)
        if variants:
            selected = min((v for v in variants if v["available"]), key=lambda v: v["price"], default=None)
            selected = selected or min(variants, key=lambda v: v["price"])
            model_images = [image.get("bigImagePath") for image in (model.get("productImages") or [])
                            if isinstance(image, dict) and image.get("active") and image.get("bigImagePath")]
            result.update({
                "source_product_id": str(model.get("productId") or ""),
                "sku": selected["sku"],
                "barcode": selected["barcode"],
                "variants": variants,
                "options": options,
                "original_price": selected["compare_at_price"] or selected["price"],
                "discounted_price": selected["price"] if selected["compare_at_price"] else None,
                "available": any(v["available"] for v in variants),
                "stock_quantity": sum(v["stock_quantity"] for v in variants),
                "all_image_urls": list(dict.fromkeys(model_images or images)),
            })
            result["thumbnail_url"] = result["all_image_urls"][0] if result["all_image_urls"] else ""

    return result


def run(site_base: str, output_file: str, vendor: str, default_category: str,
        limit: int = 0, delay: float = 0.4,
        category_paths: list[str] | None = None, max_pages: int = 15) -> list[dict]:
    """IdeaSoft magazasini stealth ile scrape eder, JSON ciktiyi yazar.

    category_paths verilirse SADECE o kategorilerdeki urunler cekilir
    (or. ["/spor-outdoor"]); verilmezse magazanin tamami taranir.
    """
    site_base = site_base.rstrip("/")
    print(f"IdeaSoft (stealth) scraper: {site_base}")
    print("=" * 55)

    if not SCRAPER_URL or not SCRAPER_API_KEY:
        print("HATA: SCRAPER_URL ve SCRAPER_API_KEY env zorunlu.", file=sys.stderr)
        raise SystemExit(2)

    if category_paths:
        print(f"KATEGORI FILTRESI aktif: {', '.join(category_paths)}", flush=True)
        urls = discover_category_product_urls(site_base, category_paths, max_pages=max_pages)
    else:
        urls = discover_product_urls(site_base)
    if not urls:
        print("HATA: urun URL'i bulunamadi.", file=sys.stderr)
        raise SystemExit(1)
    print(f"  Toplam {len(urls)} urun URL'i bulundu", flush=True)

    if limit > 0:
        urls = urls[:limit]
        print(f"  --limit aktif: ilk {limit} URL ile test", flush=True)

    print(f"\n[2/3] {len(urls)} urun detay sayfasi cekiliyor...", flush=True)
    products: list[dict] = []
    failed: list[str] = []
    started = time.time()
    unreachable = 0
    for i, url in enumerate(urls, 1):
        res = scrape(url, mode="stealthy")
        # 429 (Too Many Requests) — Cloudflare/site rate-limit'i: artan bekleme
        # ile tekrar dene (eprotein gibi sert siteler tek seferde 429 doner).
        _retry = 0
        while (not res.ok) and _retry < 3 and (
            (res.status == 429) or ("429" in str(res.error or ""))
        ):
            _retry += 1
            _wait = 15 * (2 ** (_retry - 1))  # 15s, 30s, 60s
            print(f"  [{i}/{len(urls)}] 429 rate-limit -> {_wait}s bekle, retry {_retry}/3", flush=True)
            time.sleep(_wait)
            res = scrape(url, mode="stealthy")
        if not res.ok or not res.html:
            failed.append(url)
            print(f"  [{i}/{len(urls)}] FAIL: {url[-50:]} ({res.error})", flush=True)
            unreachable += 1
            if unreachable >= MAX_CONSECUTIVE_FAILURES:
                print(f"HATA: art arda {unreachable} sayfa alinamadi, kaynak birakildi.", file=sys.stderr)
                raise SystemExit(75)
            continue
        unreachable = 0
        product = parse_product(res.html, url, vendor, default_category)
        if not product or not product.get("original_price"):
            failed.append(url)
            print(f"  [{i}/{len(urls)}] no-jsonld/no-price: {url[-50:]}", flush=True)
            continue
        products.append(product)
        if i == 1 or i % 25 == 0 or i == len(urls):
            elapsed = time.time() - started
            rate = i / elapsed if elapsed > 0 else 0
            eta = (len(urls) - i) / rate if rate > 0 else 0
            print(
                f"  [{i}/{len(urls)}] {product['name'][:40]} | "
                f"{product['original_price']} TL | avg {elapsed/i:.1f}s | ETA {eta/60:.0f} dk",
                flush=True,
            )
        # Incremental write: her 50 urunde JSON snapshot — timeout/kill
        # durumunda partial veri kaybolmasin (atomic temp+rename).
        if len(products) % 50 == 0:
            try:
                tmp = f"{output_file}.tmp"
                with open(tmp, "w", encoding="utf-8") as f:
                    json.dump(products, f, ensure_ascii=False, indent=2)
                os.replace(tmp, output_file)
                print(f"  [checkpoint] {len(products)} urun yazildi -> {output_file}",
                      flush=True)
            except Exception as exc:  # noqa: BLE001
                print(f"  WARN: incremental write hatasi: {exc}", flush=True)
        if delay:
            time.sleep(delay)

    print(f"\n[3/3] {len(products)} urun OK, {len(failed)} fail", flush=True)
    with open(output_file, "w", encoding="utf-8") as f:
        json.dump(products, f, ensure_ascii=False, indent=2)

    in_stock = sum(1 for p in products if p.get("available"))
    print(f"  -> {output_file} ({len(products)} kayit, {in_stock} stokta)", flush=True)
    if not products:
        raise SystemExit(1)
    return products
