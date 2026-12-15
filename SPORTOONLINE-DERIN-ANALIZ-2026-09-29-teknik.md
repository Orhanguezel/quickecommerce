# Sportoonline — Canlı teknik SEO, GEO, katalog ve satış deneyimi incelemesi

Tarih: 29 Eylül 2026. Kapsam: sportoonline.com public HTTP/HTML/XML incelemesi, ürün görselleri, quickecommerce kaynak kodunun ilgili bölümlerinin salt okunur değerlendirmesi. Uygulama veya deploy yapılmadı; ücretli API kullanılmadı.

## Karar özeti

Sportoonline'ın ana problemi robots, sitemap veya bütün sayfalarda eksik SEO başlıkları değil. Bu temel parçalar çalışıyor. Asıl fırsat **fiyatın her yüzeyde aynı olması, katalog sınıflandırmasının müşterinin aradığı kategorilerle örtüşmesi, ürün bilgilerinin gerçek satın alma sorularını cevaplaması ve rehberlerin güçlü ticari sayfalara bağlanması**.

En net acil hata Argivit ürününde: müşteri 765 TL görürken aynı sayfanın Google'a verilen Product fiyatı ve kullanıcıya gösterilen FAQ 850 TL diyor. İkinci önemli risk kategori yanıtlarının bazı anlarda ürün varken boş/noindex görünmesi. Üçüncü konu katalog niteliği: 50 ürünlük sistematik örneklemde marka şeması yalnız 2 üründe, GTIN/MPN hiçbirinde, açıklama dört üründe tamamen boş. Bu sonuçları 6.596 ürünün tamamının kusur oranı gibi kullanmıyoruz.

## 1. Yöntem, örneklem ve kanıt sınırları

- `robots.txt`, `sitemap_index.xml`, `sitemap.xml` ve üç ürün sitemap'i canlı indirildi.
- Ana sitemap'teki **220 URL'nin tamamı** HTTP ve SSR HTML düzeyinde incelendi: 134 kategori, 23 marka, 34 mağaza, 15 blog yazısı ve 14 diğer sayfa.
- Ürün sitemap'lerinde **6.596 benzersiz URL** var: 2.500 + 2.500 + 1.596. Bu sayı satışa açık ürünlerin DB sayısıyla aynı kavram değildir; sitemap snapshot, indeks ve aktif ürün sayıları ayrı değerlendirilmelidir.
- Ürün örneklemi: sitemap sırasındaki 0, 131, 262 ... 6.419 indisleri, toplam **50 URL**. Sistematik aralıklı seçimdir; rastgele/istatistiksel temsili örneklem değildir. Ürün sitemap'inin yaklaşık **%0,76'sı**. Satıcı blokları ve popüler ürünler açısından seçim yanlılığı bulunabilir.
- Ayrıca host yönlendirmeleri, sahte URL'ler, arama, sayfalama ve dil yönlendirmesi kontrol edildi. 50 ürüne ait **120 benzersiz Product.image URL** indirildi.
- HTTP kontrolü en fazla üç eşzamanlı istekle yapıldı. Googlebot/IP simülasyonu, CrUX, kapsamlı mobil Core Web Vitals, ödeme, sipariş ve gerçek stok deposu bu alt raporun kapsamı değildir.
- Süreler bu makineden tek tur HTTP toplam yanıt süresidir; TTFB/LCP/INP değildir. Statik sitemap sayfalarının medyanı 0,378 sn, ürün örnekleminin medyanı 0,354 sn; bu değerlerden “mobil site hızlı” sonucu çıkarılamaz.
- İlk snapshot ile tekrar kontrol arasında üç kategori 0 üründen pozitif sayıya döndü. Kalıcı boşluk ile API/önbellek kararsızlığı ayrılmıştır.

Kanıt klasörü: `sportoonline-analysis-20260929/technical/`. `crawl.json` ilk 220 URL + 10 yardımcı istek, `product-crawl.json` 50 ürün + aynı 10 yardımcı istek, `followup.json` ek sorgular, `noindex-recheck.json` yeniden kontrol, `product-images.json` görsel HTTP sonuçları. Ham `page-NNN.html` ve `product-NNN.html` dosyaları JSON içindeki `index` alanıyla eşleşir. `url-audit.csv` toplu inceleme içindir. `category-counts.json` **ilk snapshot** sayılarıdır.

## 2. Çalışan altyapı: tekrar yapılması gerekmeyen işler

| Kontrol | Canlı sonuç | Yorum |
|---|---|---|
| Ana sitemap URL'leri | 220/220 HTTP 200 | HTTP seviyesinde toplu kırık yok |
| Ürün örneklemi | 50/50 HTTP 200 | Örneklem sonucu, tüm katalog sonucu değil |
| Title/canonical | Ana sitemap'te 220 farklı title, tamamında self canonical | “Başlık/canonical yok” genellemesi yanlış |
| Ana domain | `/` → 301 `/tr` | Doğru tercih edilen ana URL |
| HTTP/www | HTTPS non-www ardından `/tr` | İki adım var; düşük öncelikli sadeleştirme olabilir |
| Olmayan sayfalar | Normal ve ürün sahte slug'ları 404 | Soft404 genellemesi desteklenmiyor |
| `/tr/ara?q=protein` | 200, noindex follow | İç arama indeks kontrolü var |
| Product/Offer | 50/50 Product ve fiyat/stok alanları | Sorun yokluğu değil doğruluk/zenginlik |
| Ana içerik | Ürün ve kategori içerikleri raw HTML'de | Tamamen istemci JS'ine bağımlı değil |
| Blog güven sinyalleri | BlogPosting, yazar profili ve dış kaynaklar mevcut | “Yazar/kaynak yok” raporu bu tarihte eski kalır |
| Robots | Googlebot/OAI-SearchBot/ChatGPT-User/ClaudeBot/PerplexityBot taramaya açık | İzin görünürlük garantisi değildir |
| `llms.txt` | HTTP200, içerik mevcut | Yeniden üretmek ilk öncelik değil |
| Görseller alt attribute | 50 ürün sayfasında eksik alt attribute 0 | Alt metnin anlamsal kalitesi ayrıca incelenebilir |

Google, AI sonuçları için ayrı özel şema veya yeni makine dosyasını zorunlu tutmuyor; temel SEO, erişilebilir içerik ve doğru görünür veri geçerli. Bu nedenle GEO bütçesini `llms.txt` puanı yükseltmeye değil aşağıdaki gerçek katalog ve içerik sorunlarına ayırmak daha anlamlıdır. [Google AI features](https://developers.google.com/search/docs/appearance/ai-features).

## 3. P0 — Kampanya fiyatı, Product şeması ve FAQ çelişiyor

**Kesin canlı örnek:** [Argivit Focus Multivitamin Şurup 150 ml](https://sportoonline.com/tr/urun/argivit-focus-multivitamin-surup-150-ml).

| Aynı HTML içindeki alan | Değer |
|---|---:|
| Görünür indirimli ana fiyat | 765 TL |
| Görünür eski fiyat | 850 TL |
| Sticky sepete ekle fiyatı | 765 TL |
| JSON-LD `Product.offers.price` | 850 |
| Görünür FAQ “Güncel satış fiyatı” | 850 TL |
| FAQ JSON-LD fiyat cümlesi | 850 TL |

Fark 85 TL, eski fiyata göre %10. Ana agent bağımsız headless Playwright ile rendered sayfada da aynı çelişkiyi doğruladı; sepete ekleme/ödeme yapılmadı. Dolayısıyla bu yalnız raw HTML varsayımı değil.

**Etki:** Google ürün fiyatını yanlış algılayabilir; Merchant Center feed/landing tutarlılığı bozulabilir; AI cevapları FAQ'dan eski fiyat aktarabilir; kullanıcı “hangi fiyat doğru” tereddüdü yaşar. Merchant hesabında gerçek red/uyarı olduğu ayrıca kanıtlanmadan iddia edilmemelidir. [Google ürün verisi eşleşmesi](https://developers.google.com/search/docs/specialty/ecommerce/share-your-product-data-with-google).

**Kaynak kod ipucu:** sibling quickecommerce `customer-web-nextjs/src/app/[locale]/urun/[slug]/page.tsx:248` fiyatı `special_price || price` üzerinden oluşturuyor; görünen kampanya fiyatının hesabıyla aynı resolver kullanıldığı görünmüyor. Aynı dosyada `:163` FAQ fiyatı da benzer kaynaktan geliyor. Canlı derleme SHA'sı karşılaştırılmadığından bu satırlar canlı kök nedenin kesin deployment kanıtı değil; gözlenen hatayla uyumlu kod yolu.

**Uygulama:** etkili fiyat, kampanya zamanı, para birimi ve varyant seçimi tek sözleşmeden hesaplanmalı; PDP/PLP/sepet/checkout/Product/FAQ/Merchant feed aynı sonucu almalı. Kalıcı değişen fiyatı tekrar eden FAQ yerine “güncel fiyat ürün alanındadır” metni kullanılabilir. Gerçek kampanya bitişi yoksa rolling 90 günlük `priceValidUntil` üretmek zorunlu değildir. Mevcut `seo.ts:117` bugünden 90 gün sonrasını döndürüyor; 50/50 ürün 2026-12-28 gösterdi. Bu, doğrulanmış kampanya bitişi anlamına gelmez.

**Kabul:** normal+flash+varyantlı+indirim süresi bitmiş ürün fixture'larında tüm yüzeyler eşit; 20 gerçek kampanyalı üründe ham HTML ve browser sonucu aynı; feed ile fark 0; sepette müşteri onaysız fiyat artışı 0.

## 4. P0/P1 — Kategori içeriği ve indeks talimatı bazı anlarda değişiyor

İlk HTTP turunda aşağıdaki sayfalar 200 + `noindex, follow` ve 0 ürün döndü. Yaklaşık birkaç dakika sonra tekrar kontrolde aynı URL'ler dolu ve noindex'siz döndü:

| URL | İlk yanıt | 11:49 UTC yeniden kontrol |
|---|---|---|
| `/tr/kategori/voleybol-dizlikler` | 0 ürün, noindex | 13 ürün, indexlenebilir |
| `/tr/kategori/voleybol-plaj-voleybol-ekipmanlari` | 0 ürün, noindex | 1 ürün, indexlenebilir |
| `/tr/kategori/dovus-sporlari` | 0 ürün, noindex | 6 ürün, indexlenebilir |

Voleybol dizliği PDP'si aynı çalışma sırasında `InStock`, 341 TL ve doğru kategori etiketiyle açıldı. **Bundan “voleybol kategorisi kalıcı boş” sonucu çıkarılmamalı.** Kanıt, aynı sayfanın içerik/index talimatının kararsız olduğudur. Tedarikçi senkronizasyonu, servis hatası, önbellek veya eşzamanlı başka değişiklik olabilir; runtime log olmadan kesin neden yok.

Kaynak kodda olası açıklama var: kategori `page.tsx:166–194`, ürün fetch'ini `Promise.allSettled` ile alıyor; rejected olursa `productsData=null`, sonra `products=[]` ve `totalProducts=0` üretiyor. Teknik upstream hatası gerçek boş kategoriyle aynı modele düşebilir. Bu olasılık hedefli log/fixture ile sınanmalı.

**Kabul:** upstream timeout/500 durumunda mevcut dolu kategori boş/noindex'e dönmemeli; kontrollü stale içerik veya uygun hata yanıtı vermeli; gerçek 0 sonuç ayrı state olmalı. Öncelikli 20 kategori 24 saat izlenmeli; görünür ürün sayısı, API sonucu, noindex ve render request-id birlikte kaydedilmeli. Önce kanıt, sonra kalıcı düzeltme.

## 5. P1 — Katalog genişliği güçlü ticari landing'lere dönüşmüyor

İlk snapshot:

| Landing | Görünen toplam ürün |
|---|---:|
| `/tr/kategori/sporcu-besinleri` | 1.696 |
| `/tr/kategori/proteinler` | 7 |
| `/tr/kategori/kreatin` | 7 |
| `/tr/kategori/yoga-pilates` | 5 |

134 kategorinin 67'si ≤5, 84'ü ≤10 ürün gösterdi. Üç geçici boşluk nedeniyle bu sayılar kalıcı kategori envanteri değildir. Ürün adı/GTIN/leaf category eşlemesiyle teyit gerekir.

**Doğrudan içerik uyumsuzlukları:** Sporcu Besinleri landing'inde su şişesi, saç bakım yağı, bebek pişik merhemi ve çocuk vitaminleri aynı akışta; yoga-pilates'te görünen beş ürün tatami/duvar koruma minderlerinden oluşuyor. Geniş katalog ile alışveriş amacı birbirine iyi bağlanmamış. “Proteinler” sayfasının yedi ürünle kalması özellikle katalogda başka whey ürünleri varken ticari arama rekabetini zayıflatabilir.

**134/134 kategori aynı giriş şablonunu içeriyor:** “... kategorisindeki ürünleri, markaları ve güncel fiyat seçeneklerini karşılaştırın.” Bu teknik olarak eksik meta değil; arayanın seçim problemini çözmeyen ince kategori içeriği.

**Önerilen veri modeli:** tedarikçi kategori etiketi → normalize edilmiş marka → gerçek ürün türü → kanonik yaprak kategori → parent/collection ilişkisi. Bir ürünün provider adı veya çok geniş üst kategoriyle gelmesi ana ticari landing'den kaybolmasına yol açmamalı. Otomatik eşleme düşük güvenliyse insan incelemesine gitmeli.

**Öncelikli landing içerikleri:** whey protein, kreatin monohidrat, ayarlanabilir dambıl, tatami minder, merino outdoor çorap, termos/matara. Seçim katalog derinliği + stok güvenilirliği + marj + GSC talebiyle yapılmalı; burada sıralama talep hacmi iddiası değildir.

Her landing'de: gerçek ürün sayısı, uygun filtreler, kısa seçim rehberi, ölçü/gramaj/servis karşılaştırması, doğrulanmış kargo/iade koşulları, alt kategori bağlantıları ve 3–5 gerçek karar sorusu. Her sayfaya aynı 1.000 kelimeyi basmak çözüm değildir.

**Kabul:** pilot 200 ürünün uzman örnekleminde doğru yaprak kategori ≥%98; aktif SKU'ların ticari kategori görünürlüğü %100; stokta whey ürünlerinin protein sayfasından erişilebilirliği; kullanıcı testinde 5 temel görevin en çok 3 etkileşimde tamamlanması.

## 6. P1 — Ürün bilgi kalitesi ve Merchant uygunluğu

50 ürünlük örneklem:

| Alan | Bulunan | Yorum |
|---|---:|---|
| Product.name/Offer | 50/50 | Mevcut altyapı korunmalı |
| Brand şeması | 2/50 | Marka adı başlıkta olsa da normalize brand alanı yok |
| GTIN/EAN/UPC | 0/50 | Gerçek barkod kaynağı bulunmalı, uydurulmamalı |
| MPN | 0/50 | Üretici model kodu uygun ürünlerde kullanılmalı |
| shippingDetails | 0/50 | Satıcıya göre gerçek koşullar modellenmeli |
| hasMerchantReturnPolicy | 0/50 | Politika görünür içerikle tutarlı olmalı |
| aggregateRating/review | 0/50 | Yorum yoksa eklememek doğru; sahte yıldız üretilmez |
| Açıklama tamamen boş | 4/50 | Teknik FAQ metni ürün açıklamasının yerini tutmuyor |
| Açıklama <100 karakter | 7/50 | Boş dört ürün bu yediye dahildir |
| availability InStock | 50/50 | Gerçek depo doğrulanmadan tüm stokların doğru olduğu söylenmez |

**Somut eksikler:**

- [Everlast ayarlanabilir el yayı](https://sportoonline.com/tr/urun/everlast-ayarlanabilir-siyah-el-yayi): açıklama boş; direnç aralığı, malzeme, kullanım ve ayar bilgisi yok.
- [Sygenix BCAA](https://sportoonline.com/tr/urun/sygenix-bcaa-ananas-300-gr): açıklama yalnız “Bcaa Ananas 300 gr”. Besin etiketi, servis sayısı, içerik/alerjen ve üretici bilgisi gerekir; ürün etiketi doğrulanmadan sağlık önerisi yazılmamalı.
- [Profesyonel dikey dambıl rafı](https://sportoonline.com/tr/urun/profesyonel-dikey-dambil-rafi): açıklama yalnız “Öne Çıkan Özellikler:”; 10.972,50 TL ürün için ölçü, kapasite, uyumluluk ve montaj gereksinimi olmaması satış engeli.
- Argivit açıklaması ürün adı + “en iyi fiyatla satın al” pazarlama cümlesi; ürün kararını destekleyen veri yok.

Google ürün yapılandırılmış verisi fiyat, stok, kargo/iade gibi zengin görünümler için temel olabilir; bütün tavsiye edilen alanların eksikliği tek başına zorunlu hata/ceza değildir. Rich Results Test ve Merchant teşhisleri ile doğrulanmalıdır. [Google Merchant listing](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing).

**Ürün kalite kapısı:** gerçek marka; uygun ise GTIN/MPN; doğru varyant; kategori; teknik özellik; ürün etiketinden gerçek besin verisi; iyi görsel; etkili fiyat; doğrulanmış stok; satıcı kimliği; kargo SLA; iade istisnası. Eksik kritik alanları olan SKU reklam/öne çıkan önerilerde geriye alınabilir; tüm siteyi topluca noindex yapmak önerilmez.

## 7. P1 — Görsel erişimi ve yük boyutu

120 Product.image URL kontrolü: 117 HTTP200; 3 dış Compex görseli HTTP403. 200 yanıtın ikisi Sygenix `.ashx` dosyası ve `application/octet-stream`; boyutları 2.269.544 ve 1.064.919 bayt. Toplam üç görsel 1 MB'tan büyük.

Compex: [ürün](https://sportoonline.com/tr/urun/compex-physio-nmestens-fizik-tedavi-rehabilitasyon-cihazi) 88.000 TL. Görseller dış `compexturkiye.com` alan adında ve HTTP istemcimize 403 döndü. Bu tarayıcıda kesin kırık demek değildir; anti-bot farklı davranabilir. Ancak Google image fetch ve ürün feed'i için bağımlılık riski vardır.

**Uygulama:** izinli medya yerel/CDN kataloğuna güvenle alınmalı; doğru content-type, genişlik/yükseklik, responsive srcset ve uygun sıkıştırma. Görseli yalnız `.webp` yeniden adlandırmak yeterli değil. 403 alanları browser ve Google URL denetimiyle doğrula. **Kabul:** aktif ürün ana görselleri %100 HTTP200+image MIME; dış kaynağın korumasına bağımlılık yok; öncelikli mobil ürünlerde LCP görseli uygun boyutta; görsel kalite kaybı görsel kontrolle kabul edilir.

## 8. P1/P2 — Sitemap, boş mağaza ve sayfalama tutarlılığı

İlk 220 URL snapshot'ında 13 noindex vardı. Tekrar kontrolde üç kategori doldu; **10 boş mağaza** hâlâ noindex+0 ürün ve sitemap'te:

`sporcu-besinleri`, `boost`, `spor-merkezi`, `tarladan`, `maraton-sportswear`, `dropick`, `saglik-bakim`, `speedwa`, `powertec`, `raketspor` — hepsi `/tr/magaza/` altında.

Bu sitemap'in tamamen bozuk olduğu anlamına gelmez. Ancak sitemap indekslenmesi istenen kanonik URL'leri sunmalıdır; noindex mağazalar dahil edilmemeli veya mağazanın gerçek stoklu durumu düzeltilmelidir. [Google sitemap rehberi](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap).

**Sınır dışı pagination doğrulandı:**

- `/tr/kategori/proteinler?page=2`: 200, self canonical, noindex yok; “Gösterilen 21 - 7 / 7 Ürün”, boş sonuç.
- `/tr/kategori/proteinler?page=9999`: 200, noindex yok; “Gösterilen 199961 - 7 / 7 Ürün”.
- `/tr/urunler?page=9999`: 200 index follow.

Var olan gerçek ikinci sayfanın self canonical olması doğrudur; bütün sayfaları page1'e canonical etmek çözüm değildir. Mevcut olmayan sayfa numaraları 404 veya açık şekilde sınırlanmış politikayla ele alınmalı. Link üretimi son sayfanın ötesine çıkmamalı. [Google pagination](https://developers.google.com/search/docs/specialty/ecommerce/pagination-and-incremental-page-loading).

**İç arama iki biçimde:** `/tr/ara?q=protein` noindex iken blogların kullandığı `/tr/urunler?search=whey%20protein` ve `?search=isolate` index follow. Bu otomatik ceza değildir; fakat parametreli arama URL'leri ile editoryal kategori landing'leri için tutarlı index politikası gerekir. Geçerli ürün filtrelerinin canonical ve noindex davranışı ayrıca test edilmelidir.

## 9. P1 — Blog var; özgün ticari değer ve iç link hedefi geliştirilmeli

15 blog yazısının hepsi SSR'de uzun metin, BlogPosting, Engin Eser yazarı ve dış kaynak bağlantıları içeriyor. 15/15'inde doğrudan `/urun/` bağlantısı yok. Ticari bağlantı tamamen yok değil: örneğin whey karşılaştırması sonunda `urunler?search=whey protein`, `isolate`, `shaker` arama bağlantıları var. Bunlar ilgili kalıcı kategori ve seçilmiş gerçek ürün kartlarına dönüştürülmeli.

Dokuz yazıda “Detaylı Rehber Planı” başlığı ve konudan bağımsız ortak uzatma paragrafları var. Altı yazıda girişte iki “Kısa cevap” tekrarı var. Örnek: çadır, bisiklet, akıllı saat, başarı hikayesi ve koşucu dizi yazılarında “kullanıcının hedefi, deneyim seviyesi, bütçesi, mevcut ekipmanı ve haftalık zamanı” kalıbı benzer biçimde sürüyor. Bu tek başına Google cezası kanıtı değildir; okuyucu değeri ve uzmanlık sorunudur.

**Önemli örnekler:**

- `2024-en-iyi-akilli-saatler-karsilastirma`: başlık 2024, görünür yayın tarihi Aralık2025; Eylül2026'da güncel alıcı için karar matrisi eski olabilir. Tarihi otomatik değiştirmek yerine model/stok/fiyat/üretici özellikleri gerçek kontrolle güncellenmeli.
- `100-kilo-veren-adam-ahmetin-hikayesi`: gerçek kişi hikayesi ve doğrudan alıntılar var; ilk el röportaj/izin/dayanak bu audit'te doğrulanmadı. Gerçek vaka doğrulanamazsa örnek/kurgu olduğu açıkça yazılmalı veya kaldırılmalı.
- `kosucu-dizi-nedenleri-ve-tedavisi`: yazar profili “spor ekipmanları ve e-ticaret içerik yazarı”; klinik uzmanlık kanıtı yok. Bu rapor medikal içerikteki tedavileri onaylamaz. İlgili yetkin uzman tarafından gözden geçirme, kaynakların iddiayla eşleşmesi, review tarihi gerekir.
- Whey “marka karşılaştırması” gerçek satılan ürünlerin servis maliyeti, protein yüzdesi, alerjen, gramaj, teslimat ve satıcı avantajını göstermeli. Genel concentrate/isolate tanımı tek başına ticari fark yaratmaz.

**Kabul:** ilk altı ticari rehberde tekrar paragrafları çıkarılmış; en az bir özgün karar tablosu; gerçek kaynak/etiket doğrulaması; uygun kategoriye 2–4 bağlamsal bağlantı; 3–5 seçilmiş stoklu ürün; editör/uzman ayrımı; güncelleme gerekçesi; `view_item`/`add_to_cart`/gelir ile içerik katkısının izlenmesi.

## 10. Marka ve satın alma güveni

Ürün sayfalarında “0.00 (0 değerlendirme)” gösterimi, kullanıcıya sıfır kalite puanı izlenimi verebilir. Veri yokken “Henüz değerlendirme yok” daha doğru. Mevcut sıfır yoruma aggregateRating eklenmemesi doğru davranış; sahte sosyal kanıt üretilmemeli.

Bütün ürünlere yakın görünen “Editörün Seçimi %100 Emilim” ve “Sağlık Desteği Artık Çok Kolay” kampanya kartları el yayı/dambıl rafı gibi ürünlerde ilgisiz. Sağlık iddiaları ürün düzeyinde gerçek dayanak gerektirir; genel banner'a taşınmamalı. “Online Mağazanı Bugün Aç” satıcı edinim çağrısının alıcının satın alma bölümündeki önceliği azaltılmalı.

Teslimat dili tutarsız: bazı ürünlerde 1–4 Ekim tahmini, Animal'da “tedarikçi stok doğrulaması tamamlandıktan sonra”; genel kargo politikası 1–3 iş günü çıkış/2–7 iş günü teslimat. Bunlar mutlaka çelişki değildir ancak müşteriye gerçek satıcı SLA ve toplam teslimat beklentisi net gösterilmeli. “Stokta” tedarikçi teyidi bekleyen durumda ayrı etiket gerektirebilir.

Hakkımızda Nike/Adidas/Puma/Hardline/Optimum/MyProtein gibi isimlerle geniş marka vaadi veriyor; aktif marka listesinde 23 marka görülüyor. Bu isimlerin satışta olduğu bu audit'te doğrulanmadı. Vaat, canlı erişilebilir katalog ile eşleştirilmeli. “30 yıllık deneyim” de şirket kuruluş tarihi, ekip deneyimi veya kurucunun geçmişi ayrımıyla belgeye dayandırılmalı. Bu ifadelerin yanlış olduğu iddia edilmiyor; doğrulama gerektiriyor.

## 11. GEO: yapılacak iş gerçek cevap kalitesi

“AI botlarına açık + FAQ + llms.txt var” başlangıçtır; ChatGPT/Gemini/Perplexity'de önerildiği bu çalışmada ölçülmedi. Ücretli model sorgusu çalıştırılmadı. Aşağıdaki işler hem klasik organik aramaya hem cevap motorlarına yarar:

1. Fiyat/stok/marka/ölçü gerçeğini görünür metin, şema ve feed arasında eşitle.
2. “Kime uygun, kime uygun değil, nasıl seçilir” sorularını ürün etiketine ve deneyime dayalı cevapla.
3. Servis başı maliyet, toplam set ağırlığı, tatami kalınlığı, matara hacmi gibi gerçek karşılaştırma tabloları sun.
4. Marka/satıcı/şirket varlıklarını karıştırma; gerçek şirket adı ve doğrulanmış resmi profilleri tek kaynaktan üret.
5. Uzman imzası yalnız gerçek uzman katkısı varsa kullan; değerlendirme yöntemi, fotoğraf ve test koşullarını açıkla.
6. Web referral ölçümünde AI kaynaklarını gözle; görünürlük için ücretsiz/manual sorgu paneli kullanılırsa tarih/model/soru/ülke ve sonuç URL'lerini kaydet. Tek sorgudan pazar payı çıkarma.

FAQ kullanıcıya yararlı olabilir; Sportoonline'a Google FAQ rich result garantisi verilemez. Bu görünüm genel olarak yetkili kamu/sağlık siteleriyle sınırlıdır. [Google FAQ değişikliği](https://developers.google.com/search/blog/2023/08/howto-faq-changes). Yeni Google AI rehberi de özgün, yararlı içerik ve mevcut SEO temelini vurgular. [Google AI optimizasyon rehberi](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide).

## 12. Sıralama ve satış için teknik iş sırası

| Dönem | İş | Kabul ölçütü | Beklenen mekanizma |
|---|---|---|---|
| 0–3 gün | Fiyat resolver + FAQ/şema uyumu | Pilot20 üründe fark0 | Yanlış fiyat/güven kaybını önleme |
| 0–7 gün | Kategori API hata-state ayrımı | Timeout testinde yanlış boş/noindex0 | Tarama ve alışveriş sürekliliği |
| 0–7 gün | Stok/teslimat gerçekliğini doğrulama | Tedarikçi-fiziksel stok karşılaştırması | İptal/iade kaybını azaltma |
| 3–14 gün | 200SKU kategori/marka/GTIN pilotu | Doğru kategori≥%98 | İlgili sorgu-katalog eşleşmesi |
| 3–14 gün | Görsel403/MIME + pagination | Kritik görsel başarısı%100; sınır dışı404 | Tarama ve ürün inceleme kalitesi |
| 7–21 gün | İlk50 yüksek fırsat ürünü içerik iyileştirme | Kritik alanlar%100 | Ürün kararını kolaylaştırma |
| 14–30 gün | İlk6 ticari kategori ve rehber | Gerçek tablolar+ürün/kategori linkleri | Nonbrand talep ve dönüşüm |
| 30–60 gün | Merchant zenginlik+free listings kabul | Red nedenleri kapanmış, fiyat/stok eşit | Ürün keşfi |
| 30–90 gün | Ölçüme göre kategori/ürün genişletme | Organik katkı marjı, dönüşüm ve iptal trendi | Sürdürülebilir satış büyümesi |

Bu tablo efor tahmini/öneridir; gelir veya Google birinciliği garantisi değildir. Başarıyı ham “SEO puanı” ile değil GSC kategori/ürün bazında nonbrand gösterim-tıklama, GA4 ürün görüntüleme→sepete ekleme→checkout→satın alma ve stok/teslimat/iade sonrası katkı marjıyla ölçmek gerekir. Üst sıralar için öncelikle ilgili sorguda daha iyi satın alma cevabı, doğru ürün ve güvenilir hizmet sunan sayfalar gerekir.

## 13. Hâlâ açık doğrulamalar

- Gerçek Google dizin durumu ve son crawl: HTTP200 veya sitemap'te bulunma dizine girme kanıtı değil.
- GSC sorgu/sayfa verisiyle kazanç önceliği; ayrı ana rapordaki bağlı veri sonuçları kullanılmalı.
- Merchant Center ürün redleri ve feed toplamları; bu rapor hesabı okumadı.
- GA4 satın alma gelirinin ödeme/sipariş verisiyle karşılaştırılması; teknik sayfa kalitesi satış iddiasını kanıtlamaz.
- 6.596 ürünün tümünün schema/katalog kalitesi; burada yalnız50 örnek var.
- Mobil gerçek kullanıcı Core Web Vitals, checkout ve ödeme sağlayıcısı hataları.
- Blog vaka/uzmanlık/marka iddialarının sahipten alınacak doğrulanabilir dayanakları.


## 14. Ölçüm koduna kısa salt okunur kontrol — canlıda yeniden üretim bekleyen adaylar

Sibling quickecommerce kaynak kodunda `add_payment_info` **mevcut** (`checkout-client.tsx:321`, `lib/gtm.ts:175`). `purchase`, backend `payment_status === 'paid'` cevabına bağlı; `paymentSummary.id` transaction_id, `paymentSummary.currency` currency olarak kullanılıyor. Sipariş bazlı tekrar önleme localStorage ile yapılıyor (`order-success-client.tsx:54–83`). Bu nedenle “purchase sadece teşekkür sayfası açılınca koşulsuz sayılıyor” veya “ödeme adımı kodda yok” denemez.

İki hedefli test adayı:

1. Paid özet ilk geldiğinde consent yoksa `conversionHandledRef.current=true` atanıyor; sonra consent verilmesi, effect yalnız `[paymentSummary]` dinlediği için aynı sayfada purchase'ı tekrar tetiklemeyebilir. Bu consent'in atlatılması önerisi değil; izin verilen sonraki event davranışının test edilmesi gereğidir.
2. `add_payment_info` effect yalnız `[paymentMethod]` dinliyor, içeride `items.length>0` şartı var. İlk seçimde sepet henüz dolmamışsa items sonradan geldiğinde event oluşmayabilir. Repro yapılmadı; kesin canlı hata değil.

GA4 property raporlama para birimi USD olabilirken e-ticaret event para birimi TRY olabilir. Bu iki alanın farklı olması tek başına olay verisinin yanlış gönderildiğini kanıtlamaz. Sipariş mutabakatında tarih dilimi, para birimi dönüşümü, izin/adblock kapsamı, başarısız/iptal/iade, transaction_id tekilliği birlikte eşleştirilmelidir. Canlı sipariş kaydı müşteri kişisel bilgisi çekmeden yalnız toplamlar üzerinden incelenebilir.
