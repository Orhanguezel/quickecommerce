# SportoOnline — canlı GA4/GSC veri kalitesi, satış atfı ve SEO fırsatları

Tarih: 29.09.2026. Kaynak: `sportoonline-analysis-20260929/data/google-live.json`; alınma zamanı **2026-09-29 11:49:27 UTC**. Tenant `sportoonline`; GA4 property **527620968**. Bu ek rapor kaydedilmiş ham yanıtlar üzerinde bağımsız hesaplamadır; yeni API çağrısı veya veri değişikliği yapılmadı. Sonradan eklenen `orders-live.json`, `reconciliation.json` ve `merchant-summary.json` aynı rapora dahil edilmiştir (§11–13). Sipariş ve Merchant doğrulaması vardır; reklam maliyeti, ödeme sağlayıcısı settlement ve net kâr mutabakatı hâlâ yoktur.

## 1. Karar özeti

Trafik azalırken GA4'te kaydedilen gelir artmış görünüyor. Fakat toplam yalnız **6 satın alma**, para birimi **USD**, son gün geliri toplamın önemli bölümünü oluşturuyor ve kaynak atfında açık sorun adayları var. Bu veri 'satışlar sağlıklı biçimde büyüyor' hükmüne yetmez. GA4 içindeki 6 işlemin gerçek siparişlerle eşleşmesi ve TRY tutar doğruluğu artık doğrulandı (§11). Açık işler: GA4 ile eşleşmeyen 13 paid master kaydının ölçüm kapsamı, iptal/iade yaşam döngüsü, ödeme dönüşü ve Cimri etiketleri.

SEO tarafında GSC toplam tıklama hemen hemen sabit, gösterim düşük ve ortalama konum daha iyi. GA4 Google organik oturumunun sert düşmesi, GSC ile aynı büyüklükte bir trafik kaybı olarak doğrulanmıyor. Teknik ölçüm ve kapsam değişikliği hipotezi önce ele alınmalı.

## 2. Dönem, kapsam ve ölçüm sözleşmesi

| Kaynak | Güncel dönem | Karşılaştırma | Kapsam |
|---|---|---|---|
| GA4 | 01–28.09.2026, 28 gün | 04–31.08.2026, 28 gün | `sportoonline.com` ve `www.sportoonline.com` host filtresi; property saat dilimi **America/Los_Angeles**, para birimi **USD** |
| GSC Web araması | 30.08–26.09.2026, 28 gün | 02–29.08.2026, 28 gün | URL-prefix **https://sportoonline.com/tr/**; son tamamlanmış gün26.09; 3 gün gecikme |

Bu dönemler birbirine iki gün kayıktır. GA4 host kapsamı ile GSC `/tr/` prefix kapsamı da aynı değildir; örneğin sonundaki slash nedeniyle `/tr` ana sayfası kapsamını ayrıca kontrol etmek gerekir. Property host/protocol eşleşmesi geçerli görünür. Türkiye işletme raporunda USD/Los Angeles yanlışlıkla TRY/İstanbul etiketiyle gösterilmemeli. TRY siparişlerle mutabakat için kaynak sipariş para birimi, event `currency` ve rapor para birimi ayrılmalıdır; güncel kurla bu toplamı çarpmak geçmiş işlemleri doğru yeniden üretmez.

GA4 yanıtlarında API örnekleme/threshold uygulanmış olduğuna dair metadata işareti görünmüyor. Bu, bütün gerçek müşterilerin ölçüldüğü veya cookie/consent kaybı olmadığı anlamına gelmez. `hosts` kontrolü filtresiz; önceki dönemde `127.0.0.1` için 1 oturum var, ana analiz host filtresiyle bunu dışlıyor.

## 3. Üst seviye GA4 tablosu

Bu tabloda yalnız boyutsuz `ga4.totals` kullanılmıştır; segment toplamlarıyla yeniden üretilmemiştir.

| Metrik | Önceki | Güncel | Değişim |
|---|---:|---:|---:|
| Oturum | 679.00 | 531.00 | %-21.80 |
| Kullanıcı | 519.00 | 310.00 | %-40.27 |
| Etkileşimli oturum | 335.00 | 327.00 | %-2.39 |
| Satın alma | 7.00 | 6.00 | %-14.29 |
| GA4 satın alma geliri, USD | 152.19 | 278.32 | %+82.87 |
| Satın alma / oturum, tanısal oran | %1.03 | %1.13 | +0.10 yüzde puan |
| Gelir / satın alma, USD | 21.74 | 46.39 | %+113.35 |

Satın alma/oturum yalnız toplam iki sayının bölümüdür; kullanıcı bazlı dönüşüm kohortu veya nedensel performans testi değildir. 7→6 satın alma farkı bir işlemdir. Gelir artışı adet artışından gelmiyor; kaydedilen işlem başına gelir yükselmiş. Sonradan gelen sipariş kaynağı iptal ve iade durumlarını gösteriyor (§11), fakat finansal settlement ve maliyetler bulunmadığından kesin net satış, kâr, ROAS veya LTV hesaplanamaz.

**Son gün etkisi:** 28.09'da 22 oturum, 18 kullanıcı, 1 satın alma ve **106,2923 USD** var; etkileşimli oturum **0**. Bu tek işlem dönem gelirinin **%38,19**'u. Aynı gelir `(not set)` kaynağında ve `/tr/ara?q=Tatami` landing satırında görünüyor. Satırların gelir tutarı eşleşmesi bir araştırma ipucudur; transaction_id olmadan kesin işlem join'i değildir. Yeni günün işlenme gecikmesi ve eksik session attribution olasılıkları araştırılmalı. Bu tek tutar çıkarılırsa kalan kaydedilmiş gelir 172,02584 USD; tam 28 günlük karşılaştırmanın yerine konulmaz.

## 4. Kaynak atfı ve kanal bağımlılığı

Aşağıdaki değerler `sessionSourceMedium` satırlarıdır. Oturum payları yalnız tanısaldır; kaynak satırlarının oturum toplamı boyutsuz toplamı aşar.

| Kaynak / medium | Önceki oturum | Güncel oturum | Önceki satın alma | Güncel satın alma | Güncel gelir USD |
| Cimri / Cimri | 23 | 241 | 1 | 4 | 126.75 |
| cimri.com / referral | 0 | 6 | 0 | 1 | 45.27 |
| google / organic | 337 | 122 | 4 | 0 | 0.00 |
| (direct) / (none) | 181 | 79 | 1 | 0 | 0.00 |
| chatgpt.com / ai-assistant | 86 | 17 | 1 | 0 | 0.00 |
| bing / organic | 27 | 25 | 0 | 0 | 0.00 |
| (not set) | 1 | 15 | 0 | 1 | 106.29 |
| api.iyzipay.com / referral | 6 | 9 | 0 | 0 | 0.00 |

**Cimri yoğunlaşması:** İki yazımı aynı ticari kaynak ailesi olarak toplarsak 247 kaynak-satırı oturumu, **5/6 satın alma** ve **172,02584 USD (%61,81)** kayıtlı gelir var. Kalan bir satın alma `(not set)`. Bu, Cimri'nin son oturum atfında güçlü olduğunu gösterir; satın alma yolundaki tek etkili temas olduğunu veya net kârlı olduğunu göstermez. Gerçek sipariş eşleşmesi §11 ile tamamlandı; Cimri reklam maliyeti/komisyonu ve iptal sonrası tahsilat olmadan bütçe artırma kararı verilmez.

**Kanal sınıflandırması:** `Cimri / Cimri` standart olmayan medium nedeniyle `Unassigned` tarafında görünüyor; Unassigned 255 oturum, 5 satın alma, 233,046365 USD. Bu satır organik, doğrudan veya verimsiz trafik diye yeniden adlandırılmamalı. Cimri etiketleme sözleşmesi ve rapor kanal grubu birlikte netleştirilmeli; geçmiş seriler için ham kaynağı koruyan yeniden sınıflandırma katmanı kullanılmalı.

**Ödeme referral'ı:** `api.iyzipay.com / referral` 9 oturum/6 kullanıcı; önceki dönemde6/2. Bu, ödeme dönüşünde yeni session veya kaynak değişimi olabileceğine işaret eder. Gerçek ödeme akışı, return_url, cookies/client_id/session_id ve unwanted referrals ayarı kontrol edilmeli. Referrer listesine körlemesine alan adı eklemek ölçüm doğrulamasının yerine geçmez.

**Organik çelişki:** Google organik oturum337→122 (**−%63,80**), kullanıcı255→59, satın alma4→0. GSC tıklama207→210. Dönem kayması, `/tr` vs `/tr/` kapsamı, consent/etiket değişikliği, kaynak normalizasyonu, iç trafik ve ödeme dönüşü ayrı ayrı araştırılmalı. 'SEO trafiği %64 çöktü' kararı bu iki kaynağın birlikte verdiği kanıtla desteklenmiyor.

**AI yönlendirmesi:** `chatgpt.com / ai-assistant` 86→17 oturum; önceki dönemde bir satın alma, güncelde0. Bunlar AI kaynaklı atfedilmiş yönlendirmelerdir. ChatGPT cevaplarında görünme/önerilme payı veya marka otoritesi değildir. UTM'nin kaynağı ve gerçek referrer doğrulanmadan yeni organik GEO başarısı olarak kullanılmaz.

## 5. Toplamların neden toplanmaması gerekiyor?

| GA4 rapor tane düzeyi | Güncel oturum toplamı | Güncel kullanıcı toplamı | Satın alma | Gelir USD |
| Boyutsuz toplam | 531 | 310 | 6 | 278.31814 |
| Cihaz satırları | 533 | 312 | 6 | 278.31814 |
| Kaynak satırları | 540 | 332 | 6 | 278.31814 |
| Kanal satırları | 539 | 328 | 6 | 278.31814 |
| Landing satırları | 540 | 371 | 6 | 278.31814 |
| Gün satırları | 532 | 416 | 6 | 278.31814 |

Kullanıcıların birden fazla gün/kaynakta görünmesi kullanıcı toplamını doğal olarak büyütür. Oturum metriklerinde de bu API kırılımları boyutsuz rapora birebir kapanmıyor; neden ham olay/session kayıtları olmadan kesinleştirilmez. Kullanıcı deduplikasyonu, boyut değişimi, yaklaşık sayım veya geç işleme olasılıkları vardır. İş kararı için ana toplamın kaynağı **totals** kalır; kırılımlar karşılaştırmalı tanı için kullanılır. Aynı farklılık, gelirlerin farklı olması gerektiği anlamına gelmez: bu örnekte satın alma ve gelir kırılımları aynı toplamı veriyor.

## 6. Checkout ve ürün davranışı: huni değil tanı

| Olay | Önceki olay / kullanıcı | Güncel olay / kullanıcı |
| view_item | 964 / 456 | 804 / 285 |
| add_to_cart | 99 / 55 | 253 / 84 |
| view_cart | 15 / 8 | 16 / 8 |
| begin_checkout | 81 / 32 | 112 / 41 |
| purchase | 7 / 7 | 6 / 6 |

84 kullanıcı sepete ekleme,41 kullanıcı checkout ve6 kullanıcı purchase olayında görünüyor. **6/41=%14,63 hesaplanabilir ama checkout tamamlama oranı adıyla sunulamaz:** bu kişilerin aynı sırayı izlediği, aynı oturuma/kohorta dahil olduğu bilinmiyor. Aynı sebeple '35 müşteri ödeme hatasında kaybedildi' denemez. Önce event sequence veya session/transaction bazlı bağlı huni gerekir.

`view_cart` yalnız8 kullanıcıda, `begin_checkout`41 kullanıcıda; mini sepetten checkout gibi meşru akış veya eksik sepet ölçümü olabilir. `add_to_cart`99→253 olay büyürken kullanıcı55→84; aynı kullanıcı/ürün için tekrar, miktar ve event tetikleme mantığı denetlenmeli. Şimdilik dönüşüm artışı veya hata kanıtı değildir.

**Nutraxin Magnesium Complex** en yüksek görülen ürün:118 itemsViewed,125 itemsAddedToCart,0 itemsPurchased; aynı ürünün Cimri landing'i65 oturum/62 kullanıcı. Bu ürün için fiyat, stok, teslimat ve checkout erişimi öncelikli incelenmeli. 125 ekleme/118 görüntüleme kullanıcı dönüşümü değildir; item miktarı/tekrar/ölçüm hatası olabilir. Satın alınmaması tek başına ürünün kötü olduğu sonucunu vermez.

**Ürün geliri eşit değil:** `itemsPurchased` toplam14 ve `itemRevenue`292,925596 USD;6 purchase ve278,31814 purchaseRevenue'dan farklı. Kalem geliri farkı **14,607456 USD**. `item_id`, quantity, price, coupon, discount, tax, shipping, currency ve transaction_id üzerinden doğrulama gerekir; tek başına vergi/kargo farkı diye açıklanamaz. İsim bazında rapor alınmış olması aynı adlı farklı SKU veya ad değişikliği riskini taşır. SKU bazlı rapor ve sipariş satırı mutabakatı gerekir.

Cihaz satırlarında mobile418 oturum, desktop114, tablet1; mobile4 satın alma. Desktop19 kullanıcıda114 oturum; Bing25 oturum tek kullanıcıda. Bunlar tekrar ziyaret, ekip içi kullanım veya ölçüm problemini araştırmak için sinyaldir; bot/iç trafik olduğu kanıtlanmış değildir.

## 7. GSC durumu ve sorgu gizliliği

| Metrik | Önceki | Güncel | Fark |
|---|---:|---:|---:|
| Tıklama | 207 | 210 | +3 / +%1,45 |
| Gösterim | 9054 | 7255 | −1799 / −%19,87 |
| CTR | %2,286 | %2,895 | +0,608 yüzde puan |
| Ortalama konum | 20,018 | 14,433 | 5,585 konum iyileşme |

Ortalama konum, aynı sorguların sabit panelde yukarı çıktığını göstermez. Düşük konumlu gösterimlerin azalması karışımı değiştirerek ortalamayı iyileştirebilir. Tıklama artışı yalnız3; büyük başarı iddiası kurulamaz.

**Kapsam:** Güncel570 görünür sorgu satırında35 tıklama/1817 gösterim; toplam210/7255'in **%16,67 tıklama / %25,04 gösterim** kapsamı. Önceki640 sorgu satırı19/2815 ile207/9054'ün **%9,18 / %31,09** kapsamını veriyor. Sorgu çekimi10.000 limite ulaşmamış ve `truncated:false`; buna rağmen sorgu satırları property toplamını kapatmıyor. Gizlilik ve toplulaştırma farkları nedeniyle görünmeyen sorgular bulunuyor. Bu yüzden 'markalı pay sadece2/210' veya 'marka dışı toplam208' denemez. Görünen `sportoonline` sorgusu2 tıklama31 gösterim; tüm marka varyantları/anonim sorgular bilinmiyor.

2708 sayfa satırının toplamı213 tıklama7547 gösterim; property toplamından3/292 fazla. `byProperty` ve sayfa düzeyli toplulaştırma farklıdır; sayfa tablosu toplamını resmi toplam diye sunma. 2708 görünür URL, Google'daki tüm indeks envanteri değildir.

Türkiye204/210 tıklama (**%97,14**); mobil123/210 (**%58,57**). Bu dağılım Türkçe ve mobil satın alma yolunun önceliğini destekler; cihaz bazlı kâr veya ödeme tamamlama kanıtı değildir.

## 8. Gerçek sorgu ve URL'lerle küçük ölçekli SEO fırsat havuzu

Aşağıdaki seçim, gerçek görünen talep ve ticari bağ açısından editoryal önceliktir; arama hacmi tahmini veya satış garantisi değildir. Stok/marj/satıcı doğrulaması uygulanmadan üretim önceliği kesinleşmez.

| Sorgu | Tıklama | Gösterim | Ort. konum | Eşleşen hedef ve öneri |
| grubit protein bar | 3 | 100 | 7.14 | /tr/urun/grubit-protein-bar — ilk sayfa altı; gerçek ürün bilgisi, fiyat/teslimat ve snippet karşılaştırması |
| idman topuzu | 1 | 15 | 8.80 | /tr/urun/guc-topuzu-steel-mace-3-5-8-10-kg — uygun ağırlık seçimi ve kullanım videosu/özgün ölçü |
| btl tens 6 | 1 | 16 | 8.94 | /tr/urun/btl-tens-6-portatif-elektrostimulator-cihazi — tıbbi iddialar yerine doğrulanmış teknik özellik ve uygun uzman kontrolü |
| cefar rehab x2 | 0 | 21 | 9.67 | /tr/urun/cefar-rehab-x2-kas-rehabilitasyon-tens-nmes-kombine-cihazi — ürün verisi ve teslimat/fiyat açıklığı |
| fitness çorabı | 0 | 56 | 43.00 | /tr/kategori/spor-corabi — konum43; salt title düzeltmesi değil kategori/ürün kapsamı ve talep uyumu |
| proteinmax | 0 | 23 | 17.65 | /tr/magaza/proteinmax — satıcı kimliği, stok/ürün kapsamı ve indeks politikası |
| grandgift store | 0 | 37 | 9.22 | /tr/magaza/grand-gift-store — marka kapsamı/niyet; spor odağıyla stratejik uyumu ayrıca değerlendir |
| diz üstü yoga çorabı | 0 | 16 | 14.12 | iki renk URLsi: antrasit3gösterim/konum1, pembe13/17,15; varyant/canonical ve talep ayrımı kontrolü |

**Grubit sayfası**, sorgu ailesi dışında tüm görünür sorgular dahil5 tıklama187 gösterim/konum7,45. **Güç topuzu sayfası**5/40/7,83. Bu sayfa metrikleri yukarıdaki sorgu satırlarıyla aynı tane düzeyi değildir; karıştırılmaz. Bir sorguda1 gösterimden1 tıklama almak sürdürülebilir %100 CTR veya kanıtlanmış birincilik değildir.

Otomatik `opportunityQueue` fitness çorabı için0,713, Shaza hoparlör için0,701 'lostClicks' hesaplıyor; Grubit için0. Bu değerler model tahmini, gerçek kaybedilmiş müşteriler değil. Veri bu kadar küçükken algoritmik puanla toplu sayfa üretimi yapılmamalı. `strikingDistance` ve `cannibalization` listeleri de araştırma adaylarıdır; iki varyant aynı sorguda göründü diye otomatik redirect yapılmaz.

**Marka konumlandırması açısından uyarı:** Üst sayfalarda protein bar ve spor ekipmanı yanında Samsung tablet kılıfı, iPhone batarya, saç yağı, okul makası, kuru şampuan ve medikal cihazlar da var. Organik görünürlük bir spor uzman mağazasından daha geniş katalog izlenimi veriyor. Bunları toptan silmek gerekmez; kategori katkı marjı, gerçek stok, satıcı kalitesi ve markanın odak alanına göre çekirdek/destekleyici/tasfiye kararları verilmelidir. Bu veriden 'spor dışı ürünler SEO'yu cezalandırıyor' sonucu çıkmaz.

## 9. Öncelikli kabul planı

| Öncelik | İş | Kanıt / kabul |
|---|---|---|
| P0 | Satın alma tekilleştirme ve para birimi | 6/6 işlem tutarı eşleşti (§11); kalan 13 paid master neden sınıflandırması, kalem ve iptal/iade mutabakatı açık; USD/TRY rapor etiketi doğru olmalı |
| P0 | Ödeme kaynak atfı | İzinli test veya mevcut işlem izinde aynı client/session bağlamı korunuyor; iyzipay yeni müşteri kaynağı olarak yanlış yazılmıyor |
| P0 | GA4/GSC dönem-kapsam karşılaştırması | Aynı tarih, `/tr/` ve ana sayfa kapsamı, cihaz ve landing kırılımıyla kontrol; kalan fark nedenleri ayrı |
| P1 | Cimri normalizasyonu | Kaynak/medium sözleşmesi; Unassigned sebebi belgeli; geçmiş seri bozulmadan rapor normalizasyonu; maliyet-sipariş eşleşmesi |
| P1 | Nutraxin ve en çok satın alınan ürünler | Stok/fiyat/teslimat/sepette miktar/ödeme yolunun gerçek kontrolü; event parametreleri doğru |
| P1 |5–10 ticari SEO URL pilotu | Gerçek stok/marj doğrulaması; sorgu→tek amaç→uygun sayfa; schema ve HTML doğrulaması; günlük sıralama vaadi yerine4–8 haftalık takip |
| P2 | İç trafik ve tekrar oturum incelemesi | Bing tek kullanıcı ve desktop tekrarlarının kaynağı tanımlı; doğrulanmış iç trafik filtrelenir; keyfi ziyaretçi silinmez |

Bu alt rapor ölçüm kusurunu düzelttiğini iddia etmez; yalnız ham yanıtlarla kanıtlanabilen durum ve sınırları belirler. Aşağıdaki §11–13 sipariş ve Merchant kanıtlarıyla güncellenmiştir; finansal netlik için maliyet/settlement açık kalır.

## 10. Tekrar üretim notu

Tüm GA4 tablolarında `dimensionHeaders` ve `metricHeaders` adları esas alınarak satırlar eşleştirildi; `dateRange=current/previous` kullanıldı. Gün tablolarında API'nin diğer döneme sıfırla doldurduğu satırlar yeni gözlem sayılmadı. Delta `(current/previous − 1)×100`; CTR `clicks/impressions`; sorgu kapsamı görünür sorgu satır toplamı / boyutsuz property toplamı. Gelir5 ondalıkta ham kaynağa, sunumda2 ondalığa yuvarlandı. Sıfır paydadan büyüme yüzdesi üretilmedi. Kaynak dosya read-only kaldı.


## 11. Güncelleme — gerçek siparişler ve GA4 işlem mutabakatı

**Yeni kanıtlar:** `orders-live.json` (29.09.2026 11:53:10 UTC) ve `reconciliation.json`. Kaynak Laravel `order_masters`; test siparişler dışarıda; uygulama saat dilimi Europe/Istanbul; filtre saklanan `created_at` üzerinde01.09 dahil–29.09 hariç. Önceki pencere04.08 dahil–01.09 hariç. Müşteri bilgisi veya ham işlem kimliği dışarı alınmadı; işlem eşleştirme yerelde SHA256 kimlik hash'leriyle yapıldı.

### 11.1 Sipariş işinin gerçek hacmi

| Kaynak ölçüsü | Güncel | Önceki | Doğru yorum |
|---|---:|---:|---|
| Master, payment_status=paid |19 |6 | Güncel ödeme durumuna göre sipariş kayıtları; fulfilment netliği ayrı |
| Bu paid master tutarı |32.809,45 TRY |8.037,50 TRY | Net kâr veya iptal sonrası kesin tahsilat değildir |
| Master, payment_status=refunded |0 satır |1 /1.567,50 TRY | Önceki iadeli işlem paid6'nın dışında; geçmiş yaşam döngüsü toplamına dikkat |
| Satıcı alt siparişi |21 |7 | Çok satıcılı model nedeniyle master adediyle aynı değildir |
| Güncel cancelled alt sipariş |5 /7.159,50 TRY | önceki1 /1.567,50 TRY | Güncel5 alt sipariş4 farklı master'a bağlı; hepsinin payment_status'u paid |

Güncel alt sipariş durumu: confirmed1 /2.600 TRY, shipped4 /12.360 TRY, delivered11 /10.689,95 TRY, cancelled5 /7.159,50 TRY. Tutarlar32.809,45 TRY'a kapanıyor. İptal dışı alt sipariş tutarı **25.649,95 TRY**; bu bir **durum-temelli brüt sipariş tutarıdır**, bankaya geçen kesin net ciro değildir. Kısmi iptal, iade ve master/alt sipariş karışımı nedeniyle19−4=15'i net tamamlanmış master sayısı diye ilan etmiyoruz.

İptal tutarı mevcut paid master tutarının **%21,82**'sine karşılık geliyor. Güncel cancelled satırlarda `refund_status:null` bulunuyor. Bu, iadenin kesin yapılmadığını kanıtlamaz; ödeme sağlayıcısı ile muhasebe kaydı mutabakatını acil kılar. Önceki cancelled satırda refund_status=refunded olması yaşam döngüsü ayrımının gerekli olduğunu gösteriyor.

**İş hacmi açısından değişen sonuç:** Artık yalnız GA4'ün6 alışverişine dayanılmıyor; veri tabanında19 paid master kaydı var. Paid durumlu master adedi6→19, tutarı8.037,50→32.809,45 TRY. Ancak güncel iptaller paid içinde, önceki refunded ayrı olduğundan bu oranları 'net satış dört katına çıktı' şeklinde sunmak uygun değil. GA4'ün7→6 purchase karşılaştırması, gerçek sipariş sayısının dönemsel yönünü temsil etmiyor.

### 11.2 Altı GA4 işlemi gerçek ve TRY tutarı doğru

GA4 aynı dönem `currencyCode=TRY` ile yeniden sorgulanmış.6 purchase için **13.541,150055 TRY**; eşleşen6 gerçek siparişin toplamı **13.541,15 TRY**. Bütün6 işlem kimlik hash'iyle eşleşmiş; en büyük tek işlem farkı **0,000023 TRY**. Bu fark kayan nokta/kur hesap hassasiyeti düzeyinde;6 işlemin gelir değeri bütünüyle uydurma veya yanlış para birimi diye değerlendirilemez.

Eşleşen işlem tarih aralığı03.09.2026 13:53:50–28.09.2026 12:20:34. GA4 raporu Los Angeles, sipariş saklanan tarihler/uygulama İstanbul olduğundan sınır günlerinde birebir evren eşitliği ayrıca kontrol edilmelidir.

Bu 6 eşleşmenin **3.500 TRY** tutarlı bir işlemi iptal edilmiş. GA4 purchaseRevenue'nun iptal sonrası net gelir olmadığını doğrudan gösteriyor.6'nın içinden iptal kaydını ayırınca **10.041,15 TRY** kalır; bu da finansal settlement kanıtı olmadan kesin net ciro olarak etiketlenmez. Refund olaylarının GA4'e uygun işlem kimliği ve tutarla iletilip iletilmediği ayrı incelemedir.

### 11.3 Kalan13 paid master ne anlama geliyor?

19 paid master'ın6'sı bu GA4 purchase setine eşleşiyor;13'ü eşleşmiyor. Kaba kayıt adedi kapsaması **%31,58**; eşleşmiş tutar/paid master tutarı **%41,27**. Bunlar aynı saat dilimi ve uygunluk evreniyle kesinleştirilmiş event kayıp oranları değildir.

Eşleşmeyen13 sipariş için ayırt edilecek nedenler: consent veya reklam engelleyici nedeniyle ölçüm dışılık, son gün işlenme gecikmesi, saat dilimi/pencere farkı, ödeme dönüşünün atlanması, server/client event kurulum farkı, yeni sekme ve session bağlamı kaybı, event'in yanlış property/host filtresine gitmesi. Kimlik bazlı eşleşme anahtarı korunarak neden sınıflandırması yapılmalı; eşleşmeyen her sipariş 'kaçırılmış satış' değildir — satış kaydı zaten vardır.

**Kaynak atfı kanıtı güçlendi:** Sipariş DB'sinde Cimri/Cimri14 master **28.970,85 TRY**; chatgpt.com/boş medium1 master **850 TRY**; boş kaynak4 master **2.988,60 TRY**. Cimri paid master adedinin%73,68, tutarının **%88,30**'u. GA4'teki iki Cimri kaynağından5 satın alma daha dar ölçüm evrenini temsil eder; DB14 ile aynı tanım değildir. DB attribution da kaynağın hangi anda/kuralda tutulduğuna bağlıdır; inkremental katkı veya kârlılık ispatı değildir.

### 11.4 Önceki açıkların güncel statüsü

| Önceki açık | Yeni durum |
|---|---|
| GA4 işlemleri gerçek sipariş mi? |**6/6 doğrulandı** |
| USD toplamı kur hatası mı? |TRY yeniden sorgu6 siparişle kuruş hassasiyetinde kapanıyor; gösterim birimi USD olarak kalmalı veya açıkça TRY sorgusu kullanılmalı |
| GA4 toplamı bütün satış mı? |Hayır; DB19 paid master, GA4 eşleşen6; neden sınıflandırması açık |
| Purchase net ciro mu? |Hayır; eşleşen3500 TRY işlem cancelled |
| Satışların kaynağı bilinmiyor mu? |DB'de Cimri14 master kaydı var; attribution kuralı/maliyet ve iptal sonrası katkı açık |
| Finansal net kâr hesaplanabilir mi? |Hayır; settlement, maliyet ve kesin iade tahsilatı eksik |

## 12. Güncelleme — Merchant kapsamı ve gerçek engel ayrımı

**Kaynak:** `merchant-summary.json`,29.09.2026 11:54:48 UTC.8 sayfalık API yanıtı tamamlanmış; **7621 teklif/ürün kaydı**. Bu sayı benzersiz SKU, Türkçe sayfa veya stoklu ürün sayısı diye kullanılmamalı; dil/ülke/offer kimliği tane düzeyi ayrıca incelenir.

| Shopping Ads / Free Listings durumu | Adet |7621 içindeki oran |
|---|---:|---:|
| Approved |3444 |%45,19 |
| Disapproved |34 |%0,45 |
| Pending |36 |%0,47 |
| Destination status bulunmuyor |4107 |%53,89 |

Shopping ve ücretsiz listeleme aynı sayılara sahip, fakat iki destination'ı toplayıp ürün sayısını iki katına çıkarmıyoruz. Status'u görünen3514 kayıt içinde3444 onaylı (**%98,01**). Bu oran tüm kataloğun%98'i görünür demek değildir; **4107 kayıtta destination status yok**, bunların **2226'sı IN_STOCK**,1881'i OUT_OF_STOCK. İlk okumanın ardından pause/dataSource alanlarıyla yapılan ikinci tam okumada **4107 kaydın tamamının pause=ALL** olduğu doğrulandı. Toplam **4803 kayıt duraklatılmış**, tamamı `10496861966` kaynağında. Google pause=ALL tanımı reklam ve ücretsiz ürün yüzeylerini durdurur; bu yüzden approved tek başına dağıtım kanıtı değildir. [Google pause tanımı](https://support.google.com/merchants/answer/11909930?hl=en).

Shopping/free onaylı3444 = **2807 duraklatılmamış +637 duraklatılmış**;34red =11duraklatılmamış+23duraklatılmış;36pending de duraklatılmış. Toplam2818duraklatılmamış kayıt var. Duraklatılmış grupta2567IN_STOCK;2562'sinin birebirURL'si aktif grupta yok. Bu tamURLeşleşmesidir, GTIN/kanonik eşdeğerlik veya2562yeni satılabilir ürün garantisi değildir. Duraklatma kararı ve besleme yolu incelenmeli; tüm kayıtlar otomatik açılmamalı. Güncel kanıt `merchant-all-with-pause.json` ve `merchant-pause-summary.json`,29Eylül12:09UTC.

**Destination farkı:** Demand Gen409, Video409 ret; bunlar Shopping'deki34 retle eşit kapsam değil. `personal_hardships_policy_violation`380 teklifte Demand Gen/Discover/Video bağlamında görünüyor. Bu380'i Shopping reddi gibi sunmak bütçe ve ürün önceliğini yanlış belirler.

**Öncelikli gerçek hata havuzu:**

- `image_too_small`:7 benzersiz teklif, DISAPPROVED ve Shopping/Free Listings dahil. Önce gerçek yüksek çözünürlüklü ürün fotoğrafı, erişim ve MIME doğrulanmalı. Ayrı `image_too_small_for_high_resolution`:258 teklif, **NOT_IMPACTED**;258 ürün bütünüyle reddedilmiş denemez.
- `landing_page_error`:1 teklif; örnek `/tr/urun/iphone-12-premium-3300-mah-telefon-bataryasi-38116`. Final HTTP/canonical/ürün gerçeği kontrolü.
- `item_missing_required_attribute`:4 teklif. Eksik alan kimliği, offer ve destination bazında çıkarılmalı; uydurma GTIN veya marka yazılmamalı.
- `healthcare_unapproved_supplements_policy_violation`:16 teklif, Shopping/Free Listings dahil; ürün içeriği, iddia ve uygunluk gerçek kanıtlarla değerlendirilmeli. İsim değiştirerek kural aşma yaklaşımı uygulanmaz.
- `landing_page_pending_crawl`:36 teklifte issue severity DISAPPROVED, destination toplamında pending36. Issue severity ile nihai destination status farklı kavramlardır;36'yı34 reddin üstüne otomatik eklemeyin.
- `price_updated`:32, `pause_all_near_expiration`:117, `title_all_caps`:13 gibi NOT_IMPACTED sinyaller güncellik/kalite kontrolüdür; otomatik ret listesi değildir.

Bir teklif birden fazla issue taşıyabilir; issue adetleri toplanarak toplam sorunlu ürün sayısı oluşturulmaz.

## 13. Marka alanı ve güncellenmiş ticari öncelik

Merchant'ta `brand=Sportoonline` **2738 kayıt (%35,93)**; bu2738 kaydın tamamı duraklatılmamış2818 grubunda, yani aktif grubun **%97,16**'sı. Marka alanı yok **4569 (%59,95)**;4565'i duraklatılmış,4'ü duraklatılmamış; diğer marka değerleri314 kayıtta.2738'in hepsinin yanlış olduğu kanıtlanmış değil. Ancak ürün adı MusclePump/Wenger/Victorinox gibi gerçek üretici markaları taşıyan örnekler, pazaryeri adının varsayılan marka olarak doldurulması ihtimalini kuvvetlendiriyor. Doğru iş: üretici/satıcı kaynaklı marka sözlüğü ve SKU eşlemesi; sonra başlık/brand/GTIN/MPN/veri tabanı/schema tutarlılığı. Eksik4569 için de marka üretmek yerine gerçek kaynak veya geçerli markasız ürün durumu ayrılmalı.

**Güncellenmiş uygulama sırası:**

1. İptal edilmiş ama paid görünen7.159,50 TRY alt sipariş tutarını ödeme sağlayıcısıyla mutabık kıl; müşteri iadesi ve muhasebe durumunu netleştir.
2.6 GA4 işleminin tutar doğruluğu tamam; kalan13 paid master için mevcut kanıtla ölçüm dışılık nedenini sınıflandır; geçmiş izin/log kanıtı yoksa bilinmeyen bırak, ileriye dönük pilotta teşhis kur. GA4 refund/iptal akışını ve ödeme kaynak atfını düzeltme backlog'una al.
3. Cimri'nin gerçek sipariş yoğunluğu nedeniyle ürün maliyeti, iptal oranı, kanal maliyeti ve satıcı hizmet seviyesine göre katkıyı hesapla; gross revenue artışıyla bütçe yükseltme.
4. Merchant'ta4803pauseALL kaydın duraklatma kararını ve kaynak yolunu incele; uygun ürünler için kontrollü yeniden dağıtım planla. Onaylı ve duraklatılmamış2807 kaydı gerçek gösterim/klik/gelir ile eşleştir.
5.34 Shopping/Free Listing ret havuzunu benzersiz offer bazında kök nedene ayır;7 küçük görsel ve1 landing hatası gibi somut operasyon işlerini öncele. Sağlık/politika kayıtlarında uygunluk kararı ayrı olsun.
6. Brand alanı düzeltmesini gerçek ürün verisiyle yap; toplu varsayım veya sahte marka/GTIN üretme.
7. Bunlarla paralel düşük hacimli Grubit/güç topuzu ticari SEO pilotunu başlat; GSC örneklemi küçük olduğu için artış vaadi değil kayıtlı önce/sonra ölçümü kullan.

**Son kanıt sınırı:** Bu rapor sipariş kayıtlarını ve Merchant durumlarını artık doğruluyor; ödeme tahsilatının bankaya geçişini, ürün maliyetlerini veya gerçek müşteri memnuniyetini doğrulamıyor. İptal/ödeme/refund/fulfilment dört ayrı durum olarak raporlanmalıdır.
