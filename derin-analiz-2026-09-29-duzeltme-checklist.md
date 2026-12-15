# Sportoonline — Derin Analiz Düzeltme Checklist'leri (2026-09-29)

Kaynak: kök dizindeki `SPORTOONLINE-DERIN-ANALIZ-2026-09-29*.md` paketi + aksiyon-plani.csv.
Her maddede **Kanıt → Nerede → Kabul** var. `[kod]` = repo değişikliği, `[ops]` = panel/DB/hesap işi,
`[karar]` = Orhan kararı gerekir, `[ölçüm]` = önce veri topla, sonra düzelt.

Kod referansları 2026-09-29'da lokal repoda doğrulandı (VPS SHA ile karşılaştırılmadı).

---

## Doğrulanmış kök nedenler (rapordan fazlası)

| Bulgu | Kök neden | Dosya |
|---|---|---|
| Argivit 765 görünür / 850 şema-FAQ | Görünür fiyat `resolveProductPricing` (flash sale + varyant) kullanıyor; sunucu tarafı meta/JSON-LD/FAQ ham `special_price \|\| price` okuyor | `customer-web-nextjs/src/app/[locale]/urun/[slug]/page.tsx:163` ve `:248` |
| Merchant feed fiyatı da 850 | Feed `variant->special_price > 0 ? special : price` — flash sale'i hiç bilmiyor | `backend-laravel/app/Http/Controllers/Api/V1/ProductFeedController.php:166-222` |
| Merchant'ta 2.738 kayıt `brand=Sportoonline` | `resolveBrandName()` marka yoksa son çare `'Sportoonline'` döndürüyor (ayrıca MARKA KURALI ihlali — kodda marka adı) | `ProductFeedController.php:308-332` |
| Dolu kategori bazen 0 ürün + noindex | `Promise.allSettled` → reddedilen ürün fetch'i `productsData=null` → `totalProducts=0` | `customer-web-nextjs/src/app/[locale]/kategori/[slug]/page.tsx:166-194` |
| `priceValidUntil` hep bugün+90 | Sabit rolling tarih, kampanya bitişi değil | `customer-web-nextjs/src/lib/seo.ts:117` |
| Boş mağazalar sitemap'te | Sitemap `/store-list`'in tamamını basıyor, ürün sayısı/noindex filtresi yok | `customer-web-nextjs/src/app/sitemap.ts:162-237` |

---

## Uygulama durumu — 2026-09-29

- Commit `3b141004` (branch `fix/derin-analiz-2026-09-29`, worktree `../qe-analiz`, taban VPS `a4f96354`).
- **Backend canlıda** (ff-merge + php-fpm reload + `feeds:warm`): feed `brand=Sportoonline` 2.738 → 0;
  flash sale `sale_price` + `sale_price_effective_date` (374 / 204 ürün); store-list `total_product`.
- **Veri:** 22 üretici markası eklendi, markasız 2.590 ürüne ürün adı önekiyle `brand_id` atandı
  (yedek: VPS `/root/marka-atama-20260929.json`). Feed'de markasız ürün 2.980 → 2.109.
- **Frontend canlıda (2026-09-29 ~17:00):** ayrı kopyada build + `.next` takası + pm2 restart. Canlı doğrulama: Argivit
  Offer/FAQ/meta 765, `priceValidUntil` 2026-09-30 (gerçek flash bitişi); `?page=9999` 404; `/urunler?search=` noindex;
  sitemap'te 23 mağaza, boş mağaza 0. Geri dönüş: VPS `/var/www/cwn-next-prev` (eski `.next`).
- Açık veri borcu: `product_brand` tablosunda her marka ~4 kez tekrarlı.

### Kapanış deploy'u — 2026-09-29 18:20 (VPS `d7bfd2be`)

Kod: `ba709544` + `d7bfd2be`; backend (migrate, php-fpm, queue), customer-web (kopyada build + `.next` takası),
admin-panel (inline prod URL build) canlıda. `scripts/verify-derin-analiz.py` → **0 başarısız kontrol**.

- **Yeni kök neden:** `Product::flashSale()` çoklu kampanyalı üründe PASİF ilk kaydı döndürüyordu → sipariş ve feed
  indirimsiz fiyat (tatami sayfa 405 / sipariş 450). Artık yalnız aktif kampanya. Etkilenen: 4 ürün, 1 ödenmiş sipariş
  (**#258**: sayfa 2.430, satır 2.700 baz → kupon sonrası 2.600). İade kararı Orhan'da.
- Veri (rollback: VPS `/root/fix0*-*.json`): 2.287 ürün yaprak kategoriye (proteinler 7→160, kreatin 7→81, whey 118),
  199 ürün + 5 kopya kategori kapandı (301'ler `next.config.ts`), 34 blog kaydı, 5 ana sayfa linki, Maraton pasif.
- Medya: 318 `.ashx`/uzantısız görsel WebP (rollback: `storage/app/media-localize-rollback-20260929-181823.json`);
  Google feed 3.378 → 3.468 ürün.
- GA4 MP: `GA4_MEASUREMENT_ID` VPS `.env`'de; **`GA4_API_SECRET` boş → Orhan GA4'ten üretecek**, o zamana kadar no-op.
- compexturkiye galeri görselleri (119 ürün / 376 URL) Cloudflare challenge → indirilemiyor; Google feed'den çıkarıldı,
  sitede kalıcı çözüm tedarikçiden görsel.
- VPS'teki commit edilmemiş westnutrition işi commit'e alındı; eski hali `/root/vps-wip-20260929/` + `git stash`.

## 1. P0 — Fiyatın tek kaynağı (Gün 1–3)

- [x] `[kod]` Sunucu tarafında kullanılabilir tek resolver: `lib/product-pricing.ts` → `resolveProductPricing` zaten saf fonksiyon; `urun/[slug]/page.tsx` `generateMetadata` (`:163`) ve JSON-LD (`:248`) bunu kullansın.
- [x] `[kod]` (aynı resolver'dan besleniyor, revalidate 60 sn) FAQ'daki "Güncel satış fiyatı X TL" cümlesi: ya aynı resolver'dan beslensin ya da "güncel fiyat ürün alanındadır" metnine çevrilsin (tercih: kesin fiyatı FAQ'dan kaldır — önbellekte eskiyor).
- [x] `[kod]` Laravel tarafında aynı kuralı taşıyan tek servis (ör. `ProductPriceResolver`): varyant → flash sale (aktif pencere) → special_price → price. Feed (`ProductFeedController`), sepet, checkout, sipariş toplamı bunu çağırsın.
- [x] `[kod]` Feed: flash sale aktifse `g:sale_price` + `g:sale_price_effective_date` (gerçek başlangıç/bitiş) bassın.
- [x] `[kod]` `priceValidUntil`: yalnız gerçek kampanya bitişi varsa üretilsin; yoksa alan hiç basılmasın (`seo.ts:117`).
- [x] `[kod]` Test fixture'ları: normal / special_price / flash sale aktif / flash sale bitmiş / varyantlı ürün → PDP görünür, sticky, meta, Product JSON-LD, FAQ, feed, sepet aynı sayı.
- [x] `[ölçüm]` Deploy sonrası 20 SKU (en az 5 flash sale, 5 varyantlı) — ham HTML + rendered + feed XML karşılaştırma scripti; fark 0.
- [ ] `[ops]` Argivit ve diğer düzeltilen ürünler için Merchant'ta yeniden tarama/feed fetch tetikle.

**Kabul:** 20 SKU'da tüm yüzeyler kuruş düzeyinde eşit; flash sale bitince tüm yüzeyler aynı anda eski fiyata döner.

## 2. P0 — Kategori hata durumu ≠ boş kategori (Gün 1–7)

- [x] `[kod]` `kategori/[slug]/page.tsx`: ürün fetch'i rejected ise "boş kategori" modeline düşme. Ayrı `productsError` state'i.
- [x] `[kod]` Hata durumunda: noindex **basılmasın**; ya bir kez retry, ya `throw` ile Next error/ISR stale sayfası servis edilsin (tercih: retry + başarısızsa throw → önceki ISR önbelleği kalır).
- [x] `[kod]` Aynı kalıbı `magaza/[slug]`, `urunler`, `marka` ve ana sayfadaki `allSettled` kullanımlarında da kontrol et (`app/[locale]/page.tsx`, `magazalar/page.tsx`, `magaza/[slug]/page.tsx`, `urunler/page.tsx`).
- [x] `[kod]` Upstream hata olduğunda `getLogger`-benzeri yapılandırılmış log: `event=category_products_fetch_failed`, slug, status, süre.
- [ ] `[kod]` Test: timeout/500 fixture'ında dolu kategori noindex'e dönmüyor; gerçek 0 ürün kategoride noindex doğru çalışıyor.
- [ ] `[ölçüm]` Önce/sonra: öncelikli 20 kategori 24 saat boyunca (ör. 15 dk'da bir) ürün sayısı + robots meta kaydı. Öncesi kanıt, sonrası kabul.

**Kabul:** upstream hatada yanlış noindex = 0; 24 saat izlemede dolu kategoride 0-ürün yanıtı yok.

## 3. P0 — Sipariş, iptal ve iade gerçeği (Gün 1–7)

- [x] `[ops]` İptal edilmiş 5 alt siparişin iyzico iadesi — admin halletti (2026-09-29), tekrar sorgulanmaz.
- [x] `[kod]` Alt sipariş iptalinde yaşam döngüsü: `cancelled` olan alt siparişin `refund_status`'u ve master'ın `payment_status`'u (partially_refunded vb.) tutarlı güncellensin; `order_refunds` kaydı açılsın. `PostOrderStockCheckJob` yolu bunu yapıyor, **manuel admin iptal yolu yapıyor mu** kontrol et.
- [x] `[kod]` İptal/iade olunca GA4'e `refund` event'i (Measurement Protocol, aynı `transaction_id`) — şu an GA4 purchase iptalden sonra düşmüyor.
- [ ] `[ops]` Sipariş durum sözlüğü yaz: ödeme / fulfilment / iptal / iade dört ayrı eksen. Raporlarda "ciro" yerine "ödenmiş brüt" / "iptal dışı brüt" / "komisyon" ayrımı.

**Kabul:** her `cancelled` alt siparişin gateway hareketi ile DB durumu eşleşiyor; GA4'te iptal edilen işlem refund olarak görünüyor.

## 4. P0/P1 — GA4 ölçüm kapsamı (Gün 1–14)

- [ ] `[ops]` GA4 property raporlama para birimini **TRY**, saat dilimini **Europe/Istanbul** yap (Admin → Property settings). Geçmiş veriyi değiştirmez; ileriye dönük.
- [x] `[kod]` `siparis-basarili/order-success-client.tsx:31-105`: consent sonradan verilirse purchase tetiklenmiyor (`conversionHandledRef` ilk anda true, effect yalnız `[paymentSummary]`). Consent durumunu dependency'e ekle; ref'i yalnız event **gönderilince** true yap.
- [x] `[kod]` `odeme/checkout-client.tsx:321`: `add_payment_info` effect'i yalnız `[paymentMethod]` dinliyor; `items` sonradan gelirse event yok. Dependency'e `items.length` ekle, tek sefer guard'ı koru.
- [x] `[kod]` **Server-side purchase** (Measurement Protocol) iyzico callback'inde paid anında — client event'e bağımlılığı kaldırır. Consent'i ihlal etmemek için yalnız consent verilmiş oturumlarda veya consent mode uyumlu (anonim ping) gönder. `[karar]` hangi yol.
- [ ] `[ops]` GA4 unwanted referrals: `api.iyzipay.com`, `sandbox-api.iyzipay.com`, PayTR alanları.
- [x] `[kod]` Cimri UTM'si (`utm_source=Cimri`) checkout boyunca korunuyor mu — sipariş attribution alanı var; GA4'te "Cimri / Cimri" ve "cimri.com / referral" tek kanal grubunda birleştirilsin (GA4 custom channel group `[ops]`).
- [ ] `[ölçüm]` Eşleşmeyen 13 paid master: her biri için consent var mı / success sayfası açıldı mı / kaynak ne — kanıt yoksa "bilinmiyor" bırak. İleriye dönük: purchase gönderim sonucunu siparişe logla (`ga4_purchase_sent_at`).
- [ ] `[kod]` Tanitio `commerce_metrics_daily` / `ecommerce_orders_daily` boş — Laravel'den idempotent günlük sipariş aktarımı (master/child/refund, TRY). (Tanitio reposu işi.)

**Kabul:** yeni siparişlerde paid → GA4 eşleşme oranı haftalık raporlanıyor; iyzipay referral 0; para birimi her raporda açık.

## 5. P1 — Merchant Center (Gün 4–14)

- [x] `[kod]` `resolveBrandName()` son çare `'Sportoonline'` kaldırılsın. Marka yoksa: ürün `brand_id`'si doldurulana kadar feed'den **çıkar** veya `g:identifier_exists=no` ile markasız gönder — pazaryeri adı üretici markası yerine yazılmaz. Kodda marka adı kalmasın (MARKA KURALI).
- [x] `[ops]` Marka eşleme pilotu: aktif grupta `brand=Sportoonline` olan 2.738 kaydın ürün adından marka sözlüğü çıkar (Muscle Pump, Wenger, Victorinox…) → `products.brand_id` doldur. Otomatik eşleme düşük güvenliyse insan onayına.
- [ ] `[ölçüm]` 4.803 `pause=ALL` kayıt (tamamı veri kaynağı `10496861966`): bu kaynak ne, kim/ne zaman duraklattı? Merchant Center'da veri kaynağı adı/URL'si kontrol.
- [ ] `[karar]` Duraklatılmış kümede 2.562 IN_STOCK URL aktif feed'de yok — kontrollü yeniden dağıtım: önce fiyat/stok/marka doğrulanmış 100–200 SKU pilot. **Toplu açma yok.**
- [ ] `[ops]` 34 Shopping reddi SKU bazında: 7 `image_too_small` (gerçek büyük görsel), 4 `item_missing_required_attribute` (Merchant detayından alan), 1 `landing_page_error` (`/tr/urun/iphone-12-premium-3300-mah-telefon-bataryasi-38116`), 16 `healthcare_unapproved_supplements` (ürün/iddia incelemesi — isim değiştirerek aşma yok).
- [ ] `[ops]` 380 `personal_hardships_policy_violation` yalnız Demand Gen/Video/Discover — Shopping reddiyle karıştırma; öncelik düşük.
- [ ] `[kod]` Tanitio Merchant rapor yolu service account istiyor, gerçek bağlantı OAuth — rapor okumasını OAuth'a taşı. (Tanitio reposu.)
- [ ] `[ops]` 117 `pause_all_near_expiration` — feed yenileme süresi/expiration yönetimi.

**Kabul:** aktif feed'de `brand=Sportoonline` 0 (gerçekten platformun kendi ürünü olanlar hariç); her ret için SKU→neden→düzeltme kaydı; pause kararı yazılı.

## 6. P1 — Katalog ve kategori eşleme (Gün 8–21)

- [x] `[ölçüm]` Sporcu Besinleri 1.696 ürün vs Proteinler 7 / Kreatin 7: ürün adına göre whey/kreatin olup üst kategoride kalan SKU listesi.
- [x] `[ops]` 200 SKU yaprak kategori pilotu (öncelik: whey protein, kreatin, ayarlanabilir dambıl, tatami, termos/matara, outdoor çorap). Hedef doğruluk ≥%98.
- [x] `[ops]` Yanlış yerleşimleri temizle: Sporcu Besinleri'ndeki su şişesi, saç yağı, pişik merhemi, çocuk vitamini; yoga-pilates'teki tatami/duvar minderi.
- [ ] `[kod]` Scraper import akışında tedarikçi kategori etiketi → kanonik yaprak kategori eşleme tablosu (düşük güven → admin inceleme kuyruğu). `import:products` bunu kullansın.
- [x] `[karar]` Çakışan kategoriler: `tek-kullanim`/`tek-kullanimliklar`, `spor-outdoor`/`outdoor-kamp`, navigasyonda olmayan `spor-aletleri` → birleştir + 301 haritası.
- [ ] `[kod]` Kategori giriş metni 134/134 aynı şablon — ilk 6 odak kategoriye özgün seçim rehberi + karşılaştırma tablosu (içerik işi; diğerlerine aynı metni yayma).

## 7. P1 — Ürün bilgi kalitesi (Gün 8–21)

- [x] `[kod]` Product JSON-LD: `brand` her zaman `brand_id`'den (şu an 2/50); GTIN/MPN varsa bas, yoksa bas**ma** (uydurma yok).
- [x] `[kod]` `shippingDetails` + `hasMerchantReturnPolicy` — gerçek kargo/iade politikasından (satıcı bazlı değilse site politikası).
- [x] `[kod]` "0.00 (0 değerlendirme)" → "Henüz değerlendirme yok".
- [x] `[kod]` Açıklaması boş/<100 karakter ürünleri admin'de listeleyen filtre/rapor.
- [x] `[ops]` Talep gören ilk 50 SKU'ya gerçek teknik bilgi: Everlast el yayı, Sygenix BCAA (etiket/servis/alerjen), dikey dambıl rafı (ölçü/kapasite/montaj), Argivit, Grubit, güç topuzu (3/5/8/10 kg tablo), tatami, termos.
  - 2026-09-29: 5 ajan, 50 ürün → 41 ürün canlıda (kaynaklı açıklama + özellik, 15 marka). 9 ürün kaynak yetersiz → bekliyor; admin teyitleri `scripts/enrichment-2026-09-29/review-report.md`.
- [x] `[kod]` Alakasız genel bannerlar ("Editörün Seçimi %100 Emilim", "Sağlık Desteği…") yalnız ilgili kategori ürünlerinde; ekipman PDP'lerinde gizle. Satıcı edinim CTA'sı ("Online Mağazanı Bugün Aç") alıcı satın alma bölümünden aşağı.
- [x] `[kod]` Teslimat dili tek kaynaktan: "Stokta" ile "tedarikçi stok teyidi bekleniyor" ayrı etiket.

## 8. P1 — Görseller (Gün 3–14)

- [ ] `[kod]` Dış kaynak görselleri (compexturkiye.com — 403) yerel/CDN'e indir; import sırasında content-type doğrula.
- [x] `[kod]` Sygenix `.ashx` → `application/octet-stream`, 1–2 MB: indirirken gerçek image MIME'a çevir + sıkıştır.
- [ ] `[ölçüm]` Aktif ürün ana görselleri toplu HEAD taraması: HTTP 200 + `image/*` + boyut.

**Kabul:** aktif ürün ana görselleri %100 200+image MIME, dış alan bağımlılığı yok.

## 9. P1 — Sitemap, pagination, arama indeksi (Gün 8–21)

- [x] `[kod]` `app/sitemap.ts`: ürünü olmayan / noindex mağazaları çıkar (10 mağaza: sporcu-besinleri, boost, spor-merkezi, tarladan, maraton-sportswear, dropick, saglik-bakim, speedwa, powertec, raketspor). Kural sayfa noindex kuralıyla aynı fonksiyondan gelsin.
- [x] `[kod]` Sınır dışı pagination: `?page > last_page` → 404 (`notFound()`); kategori, `urunler`, marka, mağaza. "Gösterilen 199961 - 7 / 7" metni biter.
- [x] `[kod]` `/tr/urunler?search=…` → noindex,follow (`/tr/ara` ile aynı politika).
- [x] `[kod]` Filtre parametreleri (sort, min_price, brand…) canonical/noindex davranışı test edilsin.
- [x] `[karar]` Maraton (store 47) — CLAUDE.md'de bekleyen karar; pasif yap önerisi (sitemap'ten de düşer).

**Kabul:** sitemap'te noindex URL 0; `?page=9999` 404.

## 10. P2 — Blog ve içerik → ticari yol (Gün 15–30)

- [x] `[ops]` 15 yazıda `/urunler?search=` linklerini kalıcı kategori + 3–5 gerçek ürün kartına çevir.
- [x] `[ops]` 9 yazıdaki "Detaylı Rehber Planı" şablon paragraflarını ve 6 yazıdaki çift "Kısa cevap"ı temizle.
- [ ] `[ops]` `2024-en-iyi-akilli-saatler-karsilastirma`: model/stok/fiyat gerçek kontrolle güncelle (yalnız tarih değiştirme yok).
- [x] `[karar]` `100-kilo-veren-adam-ahmetin-hikayesi`: gerçek vaka/izin yoksa "örnek" diye işaretle veya kaldır.
- [ ] `[ops]` `kosucu-dizi-nedenleri-ve-tedavisi`: yetkin uzman incelemesi yoksa tedavi iddialarını kaldır / yumuşat.
- [x] `[ops]` Anasayfa `flash_sale_id` ve `/ara?q=` linkleri kalıcı ticari sayfalara.

## 11. P2 — Güven, varlık ve e-posta (Gün 1–30)

- [x] `[kod]` Blog/kampanyalar/kuponlar/iletişim: gerçek politikalardan alışveriş güvencesi bloğu (14 gün iade, ödeme işleme, kargo süresi, kargo bedava eşiği kampanyadan) — `927696b9`, canlı 2026-09-29 20:45. Neden: Tanitio 2. analizde güven sinyali 15/30 → 12/30 (blog şablon temizliği).

- [x] `[kod]` Organization `sameAs`: Wikidata **User:Sportoonline**, sikayetvar ve sitenin kendi adresi çıkarılsın.
- [ ] `[ops]` SPF + DMARC (`p=none` + rua) — hafızada kullanıcıya kalmış iş; MX 0 ise sitede görünen `@sportoonline.com` adresinin posta alıp almadığı doğrulansın. İşlemsel e-posta SPF/DKIM hizalı mı?
- [ ] `[ops]` Alan adı bitişi 2027-03-03 — otomatik yenileme açık mı.
- [ ] `[karar]` Hakkımızda'daki Nike/Adidas/Puma/MyProtein vaadi aktif 23 markayla uyumlu mu; "30 yıllık deneyim" kimin deneyimi — belgeye dayandır veya çıkar.

## 12. P1/P2 — SEO ve satış pilotları (Gün 15–60)

- [ ] `[ölçüm]` Baseline kaydet (tarih, GSC 28g, stok, fiyat) → sonra değiştir:
  - [ ] Grubit protein bar (5 tık / 187 gösterim / poz 7,45)
  - [ ] Güç topuzu steel mace (5 / 40 / 7,83)
  - [ ] `cefar rehab x2` model sayfası
  - [ ] Tatami çoklu paket (alan/adet hesaplayıcı)
  - [ ] Termos model karşılaştırma
- [ ] `[ölçüm]` Nutraxin Magnesium Complex: 118 görüntüleme / 125 sepet adedi / 0 satın alma, Cimri'den 65 oturum → mobilde stok/fiyat/kargo/checkout adımlarını yeniden üret; add_to_cart tekrar tetiklenmesini kontrol et.
- [ ] `[ölçüm]` Cimri ürün bazında maliyet + iptal sonrası katkı (DB'de 14/19 paid master Cimri).
- [ ] `[karar]` Google Ads PMax (`23652480470`) ENABLED ama 0 harcama — ölçüm ve feed düzelmeden bütçe artırma yok.

## 13. YAPILMAYACAKLAR — PDF'nin yanlış pozitifleri

- [x] `/urun/` kök hub sayfası açma — `/tr/urunler` ve `/tr/magazalar` zaten hub.
- [x] "van" şehir eşleşmesi (Polar **Van**tage alt dize hatası).
- [x] İletişim/kupon sayfalarını 300 kelimeye şişirme.
- [x] HTTP→HTTPS "yok" — timeout ölçümü; canlıda `/`→301 `/tr` doğrulandı (yalnız farklı ağdan bir kez tekrar test).
- [x] "SSS yok" — sayfada SSS H2 var, dedektör yanlış negatif.
- [x] "JS dosyası >15 = yavaş" — CrUX iyi (LCP 1.359 ms, INP 131 ms, CLS 0,06); performans öncelik değil.
- [x] llms.txt yeniden üretme — çalışıyor.
- [x] Binlerce URL'yi topluca silme / kategori toplu noindex — ticari kanıt olmadan yok.
- [x] 4.803 duraklatılmış Merchant kaydını topluca açma.

---

## Uygulama sırası (öneri)

1. **Bu hafta kod:** §1 fiyat resolver + feed, §2 kategori hata state, §5 marka fallback, §9 sitemap/pagination — hepsi frontend + tek controller; tek deploy.
2. **Bu hafta ops:** §4 GA4 para birimi/saat dilimi/unwanted referral.
3. **Hafta 2:** §4 ölçüm kodu (consent/add_payment_info/server-side purchase), §5 Merchant ret havuzu + pause araştırması, §8 görseller.
4. **Hafta 3–4:** §6 kategori pilotu, §7 ilk 50 SKU, §12 pilot baseline'ları.
5. **Ay 2–3:** §10 blog, §12 pilot ölçümü, feed ölçekleme.
