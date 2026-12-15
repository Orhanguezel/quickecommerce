# Sportoonline: Google görünürlüğünü ve satışı büyütmek için önce katalog, ölçüm ve fiyat tutarlılığını düzeltmek gerekiyor

**29 Eylül 2026 · Karar ve uygulama raporu · Sportoonline tenantı**

## Yönetici özeti

Sportoonline'ın büyüme sorunu yalnızca daha fazla SEO metni yazmak değil. Gerçek satış var; ancak ölçüm tüm siparişleri temsil etmiyor, ürünlerin kategori ve marka verileri tutarsız, kampanyalı fiyat Google'a farklı aktarılıyor. Büyük katalog güçlü ticari sayfalara yeterince dönüşmemiş. İlk yatırım bu temelleri düzeltip halihazırda talep ve satış sinyali veren ürünleri güçlendirmek olmalı.

- **Gerçek sipariş:** 1–28 Eylül kayıtlarında testler hariç 19 ödenmiş ana sipariş ve **32.809,45 TL** ödeme tutarı var. Alt siparişlerde 7.159,50 TL iptal görünüyor; ödeme kaydı net satış veya platform kârı değildir. GA4 yalnız 6 satın alma kaydetmiş; bu altı işlem gerçek siparişlerle tek tek eşleşti, toplamı **13.541,15 TL**. Bunlardan 3.500 TL olan bir işlem iptal edilmiş. Ölçüm ve yaşam döngüsü birlikte düzeltilmeli.
- **Organik arama:** GSC'nin 30 Ağustos–26 Eylül döneminde 210 tıklama, 7.255 gösterim, %2,89 CTR ve 14,43 ortalama konumu var. Önceki eşit dönemde 207 tıklama, 9.054 gösterim vardı. Tıklama yatay, gösterim azalmış; ortalama konum iyileşmiş. Tek başına “SEO çöktü” veya “tüm kelimelerde yükseldik” sonucu çıkmaz.
- **Ticari veri hatası:** Argivit ürününde görünen kampanyalı fiyat **765 TL**, Product şeması, SSS ve Merchant kaydı **850 TL**. Birden fazla fiyat kaynağı müşteriye ve arama motoruna farklı gerçekler sunuyor.
- **Google ürün dağıtımı:** Merchant API'de 7.621 kayıt, Shopping/ücretsiz listelemelerde 3.444 onaylı, 34 reddedilmiş, 36 bekleyen ürün var. Diğer 4.107 kaydın hedef yüzey durumu yanıtta yok ve tamamı `pause=ALL`; toplam 4.803 kayıt duraklatılmış. Gerçekte duraklatılmamış ve onaylı kayıt 2.807. Marka alanı 4.569 kayıtta yok, duraklatılmamış 2.818 kaydın 2.738’inde “Sportoonline”; Muscle Pump, Wenger ve Victorinox isimli örneklerde bu marka değeri yanlış eşleme adayı.
- **Odak önerisi:** “Her şeyi satan en ucuz site” yerine, doğru ürün verisi ve güvenilir teslimatla uzman spor pazaryeri. İlk pilotlar mevcut GSC sinyali veren Grubit/güç topuzu; gerçek satış görülen tatami/termos; Cimri'den talep geldiği halde satın alma görünmeyen Nutraxin ürün yoludur. Bunlar kârlılığı kanıtlanmış kazananlar değil, mevcut kanıtla en somut araştırma ve geliştirme adaylarıdır.

## 1. Rapor paketi ve kanıt düzeyi

Bu ana rapor aşağıdaki dört ayrıntılı eki ve Claude CLI değerlendirmesini birlikte kullanır:

| Belge | İçerik |
|---|---|
| [Teknik inceleme](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-teknik.md) | 220 sitemap sayfası, 50 sistematik ürün örneği, 120 görsel, kategori dalgalanması, fiyat, şema, içerik ve kod adayları |
| [Ölçüm ve büyüme analizi](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-olcum.md) | GA4, GSC, dönem/kapsam farkları, sorgu ve ürün fırsatları, sipariş mutabakatı |
| [Rakip ve konumlandırma](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-rakipler.md) | 7 rakip, 8 niyet kümesi, ticari sayfa tasarımı ve satış deneyleri |
| [PDF ve Claude incelemesi](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-pdf-claude.md) | 206 sayfalık PDF'nin örneklem/puanlama eleştirisi, sayfa referansları ve puan katkıları |
| [Claude bağımsız görüşü](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-claude-gorusu.md) | CLI'nin PDF üzerindeki eleştirel ikinci okuması; canlı veri yerine kullanılmadı |

Ham kanıt klasörü `sportoonline-analysis-20260929/` (tarama HTML'leri, sitemap kopyaları, rapor uygulaması; ~96 MB) kod deposunun ana hattına alınmadı. Git'te yalnız ana dizin kurtarma commit'i `47541da7` içinde durur. `data/` alt klasörü gitignore nedeniyle o commit'e de girmedi.

Üç paralel araştırma ajanı kullanıldı. Claude CLI mevcut Max OAuth oturumuyla, araçlar kapalı olarak çalıştırıldı; yanıtın bildirdiği model `claude-opus-5-5[1m]`. Fable 5.1 adı doğrulanmadı ve kullanıldığı iddia edilmiyor. Claude görüşü de ana araştırmanın eleştirel kontrolünden geçirildi.

Gözlem, yorum ve öneri ayrı tutuldu. Ücretli veri/üretim API'si, reklam harcaması, yayın, sipariş oluşturma veya deploy yapılmadı. Google ve sipariş kaynakları salt okunur sorgulandı; analiz ve raporlama yerelde yapıldı. Sunucuya kod dosyası kurulmadı; mevcut modüllerle okuma komutları stdin üzerinden çalıştı. Müşteri kimliği, e-posta, adres veya açık sipariş/ödeme kimliği rapora alınmadı; işlem eşleştirmesi hash üzerinden yapıldı.

Verilen Tanitio sayfaları ayrı tarayıcı oturumunda giriş ekranına yönlendi. Kullanıcının mevcut tarayıcı oturumunda tenant seçiminin değiştirildiği iddia edilmiyor. Veri okumalarının tamamı açık `sportoonline` kapsamıyla yapıldı; canlı tenant kimliği, Google property, site URL'si ve Merchant hesabı doğrulandı. Panelin veri kaynakları okundu; oturumlu üç ekranın görsel kabulü yapılmadı. Public ürün sayfası ise headless Playwright ile kontrol edildi.

## 2. Gerçekte ne kadar satılıyor; ne kadarı ölçülebiliyor?

### 2.1 Birbirinden farklı üç gelir tanımı

| Ölçü | 1–28 Eylül sonucu | Doğru yorum |
|---|---:|---|
| Ödenmiş ana sipariş | 19 | Testler hariç `order_masters.payment_status=paid`; net teslim edilmiş sipariş değil |
| Ödenmiş ana sipariş tutarı | 32.809,45 TL | Ödeme kaydı; iptal/iade ve satıcı payı henüz düşülmedi |
| Alt sipariş adedi | 21 | Çok satıcılı sepet nedeniyle 19 ana siparişten fazla |
| İptal alt sipariş tutarı | 7.159,50 TL | 5 alt sipariş / 4 ana sipariş; bazı ana siparişler kısmen iptal olabilir |
| İptal dışı alt sipariş tutarı | 25.649,95 TL | 2.600 TL confirmed + 12.360 TL shipped + 10.689,95 TL delivered; muhasebesel net gelir değil |
| İptal dışı kayıtlı admin komisyonu | 2.651,45 TL | Ödeme/kargo/iade/destek maliyetleri düşülmeden kayıtlı komisyon toplamı |
| GA4 satın alma | 6 | Ölçülen olay; toplam satışın yerine konulamaz |
| GA4 gelir, property varsayılanı | 278,32 USD | Property USD olduğu için USD; TL etiketiyle gösterilmemeli |
| GA4 gelir, `currencyCode=TRY` ile yeniden okuma | 13.541,15 TL | Aynı 6 işlemin gerçek sipariş tutarıyla kuruş düzeyinde örtüşüyor |

Kaynak: `data/orders-live.json`, `data/ga4-transactions.json`, `data/reconciliation.json`. GA4 saat dilimi America/Los_Angeles, Laravel uygulama ayarı Europe/Istanbul. Sipariş aggregate sorgusu saklanan `created_at` tarihleri üzerindedir; DB session timezone SYSTEM/UTC görünüyor. Tam günlük mutabakat için depolama zaman sözleşmesi ayrıca doğrulanmalıdır. Hash eşleştirmesinde sınır genişletildi; eşleşen altı işlem de 3–28 Eylül içinde, sınır günlerinden gelmiyor.

**Somut sonuç:** GA4'teki 6 işlemin 6'sı gerçek siparişle eşleşti; tutar farkı yalnız API kur dönüşümü yuvarlaması düzeyinde. 19 ödenmiş ana siparişin 13'ü bu GA4 işlem kümesinde yok. %31,6 eşleşme oranı bir gözlemdir; “satışların %68,4'ü teknik hatayla kayboluyor” denemez. İzin vermeyen kullanıcılar, engelleyiciler, ödeme dönüşünün açılmaması, veri işleme, farklı tarihleme ve uygulama hataları ayrıştırılmalıdır. Kullanıcı iznini aşan ölçüm önerilmiyor.

**İkinci sorun:** GA4'ün ölçtüğü 3.500 TL'lik bir sipariş alt sipariş düzeyinde iptal. Dolayısıyla GA4 purchase toplamı da net satış değildir. İptal edilmiş 7.159,50 TL alt siparişin mevcut `payment_status` değeri paid ve `refund_status` değeri null. Bu “müşteriye iade yapılmadı” kanıtı değildir; gateway hareketi ve muhasebe ile tutarlı durum yönetimi gerekir. Ödeme iadesi bu analizde çalıştırılmadı.

Önceki 4–31 Ağustos döneminde 6 paid ana sipariş/8.037,50 TL, ayrıca 1 refunded/1.567,50 TL var. Örneklem küçük, yaşam döngüsü farklı ve tüm iptal/iade muhasebesi uzlaştırılmamış olduğundan büyüme oranı hedef veya sürdürülebilir eğilim diye pazarlanmamalı.

### 2.2 Trafik ve ölçülen alışveriş davranışı

| GA4 ölçüsü | 4–31 Ağustos | 1–28 Eylül | Yorum |
|---|---:|---:|---|
| Oturum | 679 | 531 | %21,8 azalma; property/hostname kapsamı sabit |
| Kullanıcı | 519 | 310 | %40,3 azalma; kimlik/izin etkileri olabilir |
| Etkileşimli oturum | 335 | 327 | Hacim daha az değişmiş |
| Satın alma | 7 | 6 | Küçük örneklem; net sipariş değil |
| Ürün görüntüleme olayı | 964 | 804 | Olay sayısı, kişi sayısı değil |
| Sepete ekleme olayı | 99 | 253 | Tekrarlar/adet ve uygulama davranışı incelenmeli |
| Checkout başlatma olayı | 81 | 112 | Olay sayısı, tamamlanmış sıralı huni değil |

Eylül'de ürün görüntüleyen 285, sepete ekleyen 84, checkout olayı olan 41, purchase olayı olan 6 kullanıcı var. Bunlar bağımsız olay kullanıcılarıdır; tekil, sıralı ve aynı oturuma bağlı funnel değildir. `6/41` hesabını checkout dönüşüm oranı veya “35 müşteri ödeme hatası yaşadı” diye sunmak doğru olmaz.

`add_payment_info` ve `add_shipping_info` raporda görülmedi. Kaynak kodda ikisi de mevcut; “kod hiç yazılmamış” denemez. Ödeme yöntemi effect'i sepet hazır olmadan çalışmışsa tekrar tetiklenmeme; purchase effect'inin ilk paid yanıtında izin yokken sonradan izin değişimini dinlememe ihtimalleri kodda görülüyor. Canlı yeniden üretim yapılmadı; önerilen hata testleri teknik ek §14'te.

Mobil 418 oturum ve 4 purchase ile öncelikli kullanım yüzeyi. Cihaz oturumlarını toplayıp toplam oturumu yeniden üretmeyin: cihaz boyutları 533 ederken toplam 531; rapor gruplama ve oturum kapsamı farkları vardır. Toplam KPI için boyutsuz sorgu kullanıldı.

### 2.3 Cimri, organik ve AI kaynakları

GA4 `Cimri / Cimri`: 241 oturum, 4 purchase; `cimri.com / referral`: 6 oturum, 1 purchase. Böylece ölçülen 6 satın almanın 5'i Cimri ailesine yazılmış. Laravel sipariş attribution alanında da 19 ödenmiş ana siparişin 14'ü Cimri, toplam 28.970,85 TL; biri chatgpt.com, 850 TL; dördü kaynak boş, 2.988,60 TL. Bu değerler ödeme kaydıdır ve iptaller henüz kaynak bazında düşülmedi. UTM/referrer kaydı platformun gördüğü bilgidir; nedensel etki kanıtı değildir.

Cimri verisini “Unassigned” içinde kaybetmek kanal kararını zorlaştırıyor. Tutarlı kaynak/medium sözlüğü, URL parametrelerinin checkout boyunca korunması ve ödeme dönüşünün doğru referans yönetimi gerekli. `api.iyzipay.com / referral` 9 oturum/6 kullanıcı olarak görünüyor; ödeme sağlayıcısının edinim kaynağına dönüşmesi incelenmeli. [Google unwanted referrals](https://support.google.com/analytics/answer/10327750?hl=en).

GA4 AI Assistant kanalı 86→17 oturum, Eylül 0 purchase diyor; sipariş kaydı chatgpt.com kaynaklı 1 paid sipariş gösteriyor. Bu çelişki, AI trafiğinin ticari olarak değersiz olduğu sonucunu engeller. Aynı şekilde 17 referral oturumu, ChatGPT'de marka görünürlük payı değildir.

**Önerilen kanal karar sırası:** Cimri'nin ürün bazında ücretini ve iptal sonrası komisyon katkısını hesapla; işleyen SKU'larda fiyat/stok ve sayfa kalitesini düzelt; organik talebi ölçülü pilotlarla büyüt; ücretli reklamı ancak ölçüm/ürün uygunluğu ve marj geçidinden sonra değerlendir.

## 3. E-ticaret panelinin puanı neden tek başına yeterli değil?

Tanitio canlı katalog snapshot'ı 6.880 ürün kaydı, 6.561 görünür ürün; bütün 6.880 kayıtta `in_stock=1` gösteriyor. Bu, satıcı deposundaki gerçek stokların tümünün teyit edildiği anlamına gelmez. Merchant'ta çok sayıda OUT_OF_STOCK kayıt var; iki envanter SKU/URL, görünürlük ve tazelik açısından uzlaştırılmalı.

Ürün SEO tablosu 7.147 ölçümde ortalama **99,3368** puan taşıyor; bazı kayıtlar artık görünür katalogda olmayan veya eski ürünler olabilir. Bu puan HTML temel alanlarının varlığını ölçer. Fiyatın doğru, ürünün doğru kategoride, markanın doğru, müşterinin satın almaya ikna olmuş veya sayfanın Google'da üst sırada olduğu anlamına gelmez. PDF'deki 68,3 ile çelişki değildir: kapsam, örneklem ve bileşenler farklı.

Görünür 6.561 ürünle indeks kayıtları **`gsc_url_hash`** üzerinden eşleştirildi:

| Son saklanan Google kontrolü | Ürün |
|---|---:|
| PASS / submitted and indexed | 5.969 |
| Google tarafından bilinmiyor | 309 |
| Taranmış, şu an indekslenmemiş | 251 |
| Keşfedilmiş, henüz indekslenmemiş | 14 |
| 404 | 9 |
| Başka kanonik seçilmiş | 2 |
| Kontrol hatası | 7 |

PASS oranı %91,0. Bu anlık Search Console toplamı değil, 23–29 Eylül aralığında farklı saatlerde yapılmış son kontrollerin snapshot'ıdır. Kontrol hatası indekslenmemiş sayılmaz. Tüm katalog dışı eski URL kayıtlarını görünür ürün sayısına bölmek hatalı olur. İlk denenen `url_hash` eşleştirmesi sonuç vermedi; ürün ve GSC normalizasyonu için tasarlanmış `gsc_url_hash` ile doğru eşleşme kuruldu.

`commerce_metrics_daily` ve `ecommerce_orders_daily` Sportoonline için boş. Bu, satış sıfır demek değil: Laravel'deki 19 paid sipariş bunu doğrudan çürütüyor. Panelde katalog/ürün arama verisi var, sipariş kaynak tabakası dolu değil. Rapor/panel “gerçek sipariş geliri” iddia edecekse idempotent sipariş aktarımı ve yaşam döngüsü eşleştirmesi kurulmalı. Bu raporda canlı tabloya kayıt aktarılmadı.

## 4. Google'da üst sıralara çıkmak için gerçek başlangıç noktası

### 4.1 Mevcut arama görünürlüğü

GSC property'si `https://sportoonline.com/tr/` URL prefix. Sonuçlar tüm domainin başka dillerini veya farklı hostlarını kapsamaz. Dönem 30 Ağustos–26 Eylül; GA4 döneminden iki gün farklıdır. Önceki dönem 2–29 Ağustos. Web search, final veri ve property aggregate kullanıldı.

| GSC ölçüsü | Önceki 28 gün | Son 28 gün |
|---|---:|---:|
| Tıklama | 207 | 210 |
| Gösterim | 9.054 | 7.255 |
| CTR | %2,286 | %2,895 |
| Ortalama konum | 20,018 | 14,433 |

CTR farkı yaklaşık **+0,608 yüzde puanı**. Konum iyileşmesi sorgu karışımı değişiminden de kaynaklanabilir. Tıklama +%1,45; gösterim -%19,87. GA4 Google organik oturumu 337→122 iken GSC tıklaması yatay: önce iki sistemin zaman, kapsam, izin ve atıf farkı çözülmeli.

Sorgu detayında yalnız 35 tıklama ve 1.817 gösterim görünür; property toplamına göre tıklamanın %16,7'si ve gösterimin %25,0'ı. Gizlenen/anonim sorgular nedeniyle markalı/markasız tam pay çıkarılamaz. Sayfa aggregate toplamı da property aggregate ile aynı değildir; zorla eşitlenmedi.

### 4.2 İlk sorgu ve URL pilotları

| Hedef | Canlı GSC kanıtı | Yapılacak iş | Başarı değerlendirmesi |
|---|---|---|---|
| Grubit protein bar ürün URL'si | 5 tıklama, 187 gösterim, konum 7,45 | Gerçek marka/barkod, gramaj/paket, etiket bilgisi, kargo; ilgili kategori/rehber bağlantısı | Aynı URL/sorgu kümesi, ülke/cihaz ve benzer 28 günlük dönem |
| Güç topuzu / steel mace | 5 tıklama, 40 gösterim, konum 7,83 | 3/5/8/10 kg varyant tablosu, ölçü/ürün görseli, uygun kullanım, teslimat | Ürün bulunurluğu, tıklama, ürün→sepet kullanıcı yolu; küçük sayı uyarısı |
| `grubit protein bar` sorgusu | 3 tıklama, 100 gösterim, konum 7,14 | Arama sonucunun paketi/ürün çeşidini açık anlatması | CTR ve konum birlikte; fiyat/stock değişimi ayrıca kaydedilir |
| `cefar rehab x2` | 0 tıklama, 21 gösterim, konum 9,67 | Model eşleşmesi, üretici belgesi, teknik uygunluk ve ticari bilgi | Sağlık iddiası eklemeden doğru model sayfasını güçlendirme |
| `kreatin spordan önce mi sonra mı` | 0 tıklama, 12 gösterim, konum 14,67 | Mevcut rehberin kaynak doğruluğu/tekrarı; uygun kalıcı kategori bağlantısı | Düşük hacimli içerik pilotu; ana gelir projesi değil |
| Tatami ve termos ürün ailesi | GA4 ürün/sipariş sinyali mevcut | Gerçek paket/adet/ölçü; lojistik ve ürün seçim yardımı | İptal sonrası katkı, teklif/sipariş ve tekrar talep |

Sayfa örnekleri: [Grubit](https://sportoonline.com/tr/urun/grubit-protein-bar), [güç topuzu](https://sportoonline.com/tr/urun/guc-topuzu-steel-mace-3-5-8-10-kg). Sorgu hacimleri aylık piyasa arama hacmi değil, sitenin gördüğü GSC gösterimleridir.

“Protein tozu” gibi geniş terimlerde ilk sıraya çıkma sözü vermek yerine iki katman öneriyorum: mevcut 5–15 bandındaki ürün/model sorgularını güçlendirmek; aynı anda 2–3 uzman ticari kategoriyi ürün veri kalitesi ve özgün içerikle derinleştirmek. Hiç veri olmayan yüzlerce kategori sayfasına aynı metni yaymak ilk iş olmamalı.

### 4.3 Katalog mimarisi ve sayfa şablonları

134 kategori canlı incelendi; tümünde aynı tek cümlelik giriş şablonu var. Sporcu Besinleri ilk snapshot'ta 1.696 ürünken proteinler 7, kreatin 7, yoga/pilates 5 gösteriyor. Ürünlerin geniş üst kategori altında kalması ve ilgisiz türlerle karışması ticari keşfi zayıflatıyor. Bu sayıların bir bölümü servis yanıtı dalgalanmasına açık; doğrudan kategori silme/birleştirme yapılmamalı.

Önerilen ürün veri sözleşmesi: satıcı SKU → gerçek üretici marka → GTIN/MPN varsa doğrulanmış kimlik → ürün türü → yaprak kategori → varyant → etkili fiyat → stok tazeliği → satıcı teslimat koşulu. Menüler ve filtreler bu sözleşmeden beslenmeli.

Kategori sayfası içerik örneği: “Tatami minder” için gerçek kalınlık/ölçü seçenekleri, 1 adet/paket alanı, malzeme doğrulaması, kullanım alanına göre karşılaştırma, kenar/kurulum bilgisi, teslimat ve toplu teklif. Protein için gerçek ürün etiketinden servis/adet/gramaj ve alerjen; kullanım veya sağlık iddiaları uzman kaynak olmadan üretilmemeli.

Ürün sayfasında fiyatın yanında: satıcı, sevk süresi, kargo toplamı/hesaplama yöntemi, varyant stokları ve iade koşuluna erişim. Uzun metin tek başına yeterli değil; doğru kararı hızlandıran teknik tablo ve gerçek fotoğraf öncelikli. [Google e-ticaret site yapısı](https://developers.google.com/search/docs/specialty/ecommerce/help-google-understand-your-ecommerce-site-structure).

## 5. Merchant ve reklam: Google ürün yüzeylerinde durum

### 5.1 Hesap erişimi ile ürün raporu aynı şey değil

Merchant hesabı **5531630355 / Sportoonline** güncel OAuth ile doğrulandı. Hesap issues uç noktası boş yanıt döndü; bu ürün bazlı sorun olmadığı anlamına gelmez. Tanitio'nun eski `fetchMerchantSummary` yolu service account istediği için hata verdi. Mevcut OAuth ile yeni Merchant API okuması başarılı oldu. Dolayısıyla “Merchant bağlantısı yok” yerine “rapor yolunun kimlik yöntemiyle gerçek bağlantı uyumsuz” teşhisi kullanılmalı.

Tam ürün listesi 8 sayfada 7.621 kayıttır. Kayıt adedi mevcut sitedeki görünür ürün adediyle aynı değildir; eski/out-of-stock/başka feed kayıtları olabilir. Hedef ülke TR için:

| Yüzey | Onaylı | Reddedilmiş | Bekleyen |
|---|---:|---:|---:|
| Shopping Ads | 3.444 | 34 | 36 |
| Ücretsiz listelemeler | 3.444 | 34 | 36 |
| Demand Gen | 3.069 | 409 | 36 |
| Video Ads | 3.071 | 409 | 34 |
| Demand Gen Discover | 3.066 | 411 | 37 |

**İkinci tam okumada eksik durumun bağlamı bulundu:** 4.107 kayıtta `destinationStatuses` yok; bunların tamamı `pause=ALL` ve aynı veri kaynağından geliyor. 2.226'sı IN_STOCK, 1.881'i OUT_OF_STOCK. Toplam 4.803 kayıt `pause=ALL`; yani 696 duraklatılmış kayıtta hâlâ yüzey durumları var. Google'ın `pause=all` tanımı reklam ve ücretsiz ürün yüzeylerinde gösterimi durdurur. Bu yüzden onaylı olmak tek başına dağıtımda olmak değildir. [Google pause tanımı](https://support.google.com/merchants/answer/11909930?hl=en).

| Shopping / ücretsiz listeleme alt kırılımı | Kayıt |
|---|---:|
| Onaylı, pause ALL yok | 2.807 |
| Onaylı, pause ALL var | 637 |
| Reddedilmiş, pause ALL yok | 11 |
| Reddedilmiş, pause ALL var | 23 |
| Bekleyen, pause ALL var | 36 |
| Hedef durumu yok, pause ALL var | 4.107 |

Veri kaynağı `10496861966`: 4.803 kaydın tamamı duraklatılmış. `10652217105`: 2.814 duraklatılmamış; `10653215179`: 4 duraklatılmamış. Bunlar kaynak ID'leridir, eski/yeni adı veya duraklatma niyeti varsayılmadı. Duraklatılmış kümede 2.567 IN_STOCK kayıt bulunuyor; 2.562'sinin tam URL'si duraklatılmamış kümede yok. İki kümede yalnız 8 birebir URL örtüşmesi var. URL birebirliği GTIN/kanonik eşdeğerlik değildir; “2.562 net yeni satılabilir ürün” denemez.

**Öncelik:** duraklatma kararının geçmişini ve besleme üretim yolunu bul; gerçek stok, fiyat, marka, politika ve marjı doğrulanmış ürünler için kontrollü yeniden dağıtım planı çıkar. Bütün 4.803 ürünü topluca açmak önerilmiyor. Argivit de duraklatılmış kayıtta; 765/850 hatası yeniden dağıtımdan önce düzeltilmeli. 2.807 onaylı/duraklatılmamış kayıtta gerçekten gösterim aldığı da yalnız bu durumdan çıkarılamaz. Kanıt: `merchant-all-with-pause.json` ve `merchant-pause-summary.json`.

### 5.2 Öncelikli ürün sorunları

| Google issue kodu | Benzersiz offer | Kapsam / yorum |
|---|---:|---|
| personal_hardships_policy_violation | 380 | Demand Gen/Video/Discover; hepsi Shopping reddi değil |
| healthcare_unapproved_supplements_policy_violation | 16 | Shopping ve ücretsiz listelemeler dahil; ürün/iddia/politika ayrı incelenmeli |
| landing_page_pending_crawl | 36 | İşlenme/tarama bekleyen ürünler; kalıcı 404 demek değil |
| image_too_small | 7 | Ürün görselini gerçek yüksek çözünürlüklü kaynakla düzelt |
| item_missing_required_attribute | 4 | Ürüne özgü eksik alanı Google ayrıntısından tamamla |
| landing_page_error | 1 | Hedef sayfa erişimini ve Google'ın gördüğü cevabı doğrula |
| price_updated | 32 | Google otomatik fiyat güncellemesi işareti; NOT_IMPACTED, red değil |
| pause_all_near_expiration | 117 | NOT_IMPACTED; askıya alma/geçerlilik süresi yönetimini incele |
| image_too_small_for_high_resolution | 258 | NOT_IMPACTED kalite fırsatı; red toplamına eklenmez |

Aynı ürün birden fazla issue/yüzeyde bulunabilir; satırlar toplanıp “sorunlu ürün sayısı” yapılmaz. Kodlar Google'ın güncel teşhisidir; buradan mevzuat veya ürün güvenliği kararı çıkarılmadı. Yanlış politika etiketini aşmaya çalışmak yerine gerçek ürün ve içeriği kontrol edip uygun inceleme yoluna gidilmeli. Ayrıntılı URL örnekleri `data/merchant-summary.json` içindedir. [Merchant ürün ve sorun listesi](https://developers.google.com/merchant/api/guides/products/list-products-data-issues).

**Marka eşlemesi ayrıca P1:** duraklatılmamış 2.818 kaydın 2.738’inde (%97,2) marka Sportoonline; örneğin Muscle Pump Glutamine, Wenger çanta, Victorinox çakı. Pazaryeri adı üretici markası yerine otomatik konulmamalı. Toplam 4.569 kayıtta marka yok; bunların 4.565’i duraklatılmış grupta. Eksik marka ve GTIN alanları ürün türü ve üretici verisiyle tamamlanmalı; GTIN uydurulmamalı. Feed'de MPN bulunması, sayfa JSON-LD'de bulunmasıyla aynı şey değildir: teknik örneklemde 50 üründe MPN yokken Merchant kayıtlarında SKU/MPN görülebiliyor.

### 5.3 Reklam verisinin sınırı

Sportoonline'a atanmış Google Ads kampanyası `23652480470`, adı “Sportoonline | PMax | Online Satış | TR | 2026”, ENABLED. 1–28 Eylül scoped API sorgusunda harcama/tıklama/gösterim/dönüşüm 0; günlük seri boş. Bu sonuç yalnız tenant'a atanmış kampanya kapsamıdır, tüm Ads hesabının tarihsel toplamı değildir. ENABLED etiketi aktif dağıtım kanıtı değildir. GA4 Cross-network 8 oturum gösteriyor; dönem, attribution ve kampanya kapsamı araştırılmadan Ads ile zorla uzlaştırılmadı.

Bu aşamada bütçe artırımı ilk aksiyon değil. Önce ürün uygunluğu, fiyat/stock tutarlılığı, purchase/iptal ölçümü, teklif hedefleri ve kampanyanın gerçekten dağıtım yapabilmesi doğrulanmalı. Reklam hesabına yazma veya harcama yapılmadı.

## 6. En yüksek öncelikli teknik ve içerik işleri

### P0 — Fiyatın tek kaynağı

[Argivit Focus](https://sportoonline.com/tr/urun/argivit-focus-multivitamin-surup-150-ml) görünür 765 TL; Offer/FAQ/Merchant 850 TL. Fiyat 85 TL, yani taban fiyatın %10'u kadar ayrışıyor. Kampanya hesaplayıcısı PLP/PDP/sepet/ödeme/şema/feed için ortak olmalı. SSS'de sürekli eskimeye açık kesin fiyat tekrarını kaldırmak da yararlı; etkili fiyat ve kampanya bitişi gerçek veriyle beslenmeli. Kabul: seçilmiş 20 normal/flash/varyantlı üründe tüm yüzeyler kuruş düzeyinde aynı; başlangıç/bitiş ve önbellek testleri geçer.

### P0 — Kategori içerik/noindex dalgalanmasını incele ve hata durumlarını ayır

Voleybol dizlikler, plaj voleybol ekipmanları ve dövüş sporları ilk istekte 0 ürün/noindex; tekrar istekte 13/1/6 ürün/indexlenebilir. `Promise.allSettled` ürün fetch hatasını boş diziye dönüştürüyor olabilir. Bu kaynak kod hipotezidir; canlı logla kesinleşmedi. API hata durumu ile gerçekten boş kategori ayrılmalı, dolu kategorinin geçici hata yüzünden noindex olması önlenmeli. Kabul: timeout/500 fixture'larında ürün durumu ve indeks talimatı yanlış değişmez; 24 saat izleme kaydıyla doğrulanır.

### P1 — Ürün bilgi standardı

50 sistematik üründe Product/Offer mevcut; brand yalnız 2, GTIN/MPN 0, shipping/return policy şeması 0; 4 açıklama tamamen boş. Oran tüm 6.596 sitemap ürününe genellenmez. Dikey dambıl rafında ölçü/kapasite/montaj, el yayında direnç, BCAA'da etiket/servis verisi gibi satın alma için gereken gerçek bilgiler eksik. Önce talep gören 50 SKU, sonra 200 SKU pilotu.

### P1 — Geçersiz sayfalama ve sitemap temizliği

`proteinler?page=9999` 200/indexlenebilir ve “199961–7 / 7” gibi anlamsız sonuç veriyor. Olmayan sayfaları uygun 404 politikasıyla ele al; gerçek page2'yi page1'e canonical etme. 10 boş/noindex mağaza sitemap'te kalıyor; indeks politikasıyla sitemap üretimini eşitle. Arama için `/ara` noindex iken `/urunler?search=` indexlenebilir; değerli landing ile filtre/arama parametresinin politikası ayrılmalı.

### P1 — İçerikten ürüne geçiş

15 blog yazısında yazar ve kaynaklar var; “hiç yazar yok” bulgusu güncel değil. Ancak 15/15'te doğrudan ürün URL bağlantısı yok, ticari bağlantılar çoğunlukla parametreli arama. Dokuz yazıda şablon “Detaylı Rehber Planı”, altısında tekrar “Kısa cevap” görülüyor. Mevcut yararlı metni koruyup tekrarları temizle; karşılaştırma tabloları, uygun kategori ve gerçek ürün kartlarıyla ticari yolu kur. Her rehber için tek kullanıcı sorusu, doğrulanmış cevap ve uygun sonraki adım.

### P1/P2 — Görsel ve performans

120 görsel URL'nin 3'ü bu HTTP istemcisine 403, iki görsel application/octet-stream ve >1 MB. Gerçek browser ve Google image erişimiyle doğrula; izinli medya kataloğunda güvenilir sunum sağla. PDF origin CrUX iyi: LCP 1.359 ms, INP 131 ms, CLS 0,06. Bu geçmiş origin verisi bütün checkout adımlarının hızlı olduğunu kanıtlamaz. Bu çalışmanın HTTP süreleri de Core Web Vitals değildir. Performans işi öncelikli mobil PDP/sepet/checkout ölçümüyle seçilmeli, rastgele tüm frontend yeniden yazılmamalı.

## 7. Rakiplerden hangi yetenekleri almalıyız?

| Rakip sınıfı | Örnek | Sportoonline'ın alacağı ders |
|---|---|---|
| Geniş spor perakende/pazaryeri | Decathlon | Spor dalı→ürün→teknik seçim; adet/set, satıcı ve lojistik açıklığı |
| Beslenme uzmanı | Supplementler | Ürün türü/gramaj/servis karşılaştırması; orijinallik ve tekrar alışveriş |
| Doğrudan üretici marka | Proteinocean | Ürün ailesi içinde anlaşılır farklar; Sportoonline'da markalar arası nesnel karşılaştırma |
| Outdoor uzmanı | SPX | Kullanım senaryosu, marka/model, rehber ve topluluk bağı |
| Niş ekipman/zemin | Doğansport, Perla Tatami | Alan hesabı, malzeme, kalınlık, kurulum, çoklu alım ve teklif |
| Model bazlı perakende | Korayspor | Parça listesi ve ürün kodu standardı |

Rakip fiyat üstünlüğü, pazar payı veya arama hacmi ölçülmedi; farklı model/paketleri aynı ürün diye fiyat kıyasına sokmadık. Eşleştirme yapılacaksa GTIN + varyant + adet + stok + kargo dahil toplam bedel aynı olmalı. Ayrıntılı kaynak URL'leri rakip ekindedir.

**Konumlandırma önerisi:** “Spor ekipmanını doğru ölçü, doğru satıcı ve net teslimat bilgisiyle seç.” Bu vaat ancak gerçek satıcı ve operasyon verisiyle desteklenirse kullanılmalı. “30 yıllık deneyim” kişinin mi şirketin mi deneyimi açıklanmalı; gerçek kurucu/uzman hikâyesi ve izinli kanıt eklenmeli. “Doğrulanmış/yetkili satıcı” sözü belgesiz verilmemeli.

Geniş katalog bir anda silinmemeli. Telefon aksesuarları ve genel ürünler de GSC tıklaması getiriyor. Spor odağı için ana navigasyon/öne çıkan ürünleri düzenlemek, ayrı koleksiyon ve marka tutarlılığı kurmak; ticari kanıt olmadan binlerce URL'yi kaldırmaktan daha kontrollü. Kategori kaldırılacaksa trafik/sipariş/stok/iç link ve doğru yönlendirme etkisi ayrı değerlendirilir.

## 8. Satışları artırmak için deneyler

Bu trafik seviyesinde küçük A/B farklarından hızlı istatistiksel sonuç beklemek gerçekçi değil. Önce belirgin hataları düzeltmek; sonra sürüm tarihi, trafik kaynağı ve ürün kümesini sabitleyen küçük pilotlar yapmak gerekir.

| Öncelik / pilot | Kanıt veya hipotez | Somut değişiklik | Başarı / koruma ölçüsü |
|---|---|---|---|
| Nutraxin Magnesium Complex ürün yolu | 118 görüntülenen adet, 125 sepete eklenen adet, 0 satın alınan adet; Cimri landing 65 oturum | Stok, fiyat, paket, sepete ekleme tekrarı, kargo ve ödeme adımlarını mobilde yeniden üret | Eşleşen ödenmiş/iptal dışı sipariş; olay tekrarının azalması; adet metriği kişi sayılmaz |
| Kampanyalı ürün fiyatı | Argivit 765/850 uyuşmazlığı | Tek etkili fiyat kaynağı, feed ve sayfa eşleşmesi | 20 SKU tüm yüzey fark0; Merchant fiyat düzeltmelerinin seyri |
| Tatami çoklu paket | GA4 ürünlerde iki 10'lu tatami paketinde satın alma kaydı | Alan/adet hesaplama, gerçek malzeme ve nakliye; aynı satıcı paketleri | Katkı/teklif/sipariş; yanlış adet ve iade artmaması |
| Termos model karşılaştırması | Stanley/Ocean/tatami GA4 satın alınan ürünlerde | Model/hacim/ölçü/parça/garanti ve kullanım karşılaştırması | İptal sonrası ürün katkısı ve mobil karar süresi |
| Satıcı ve teslimat açıklığı | Pazaryeri; 5 iptal alt sipariş | Satıcı SLA, stok tazeliği, sevk aralığı ve çok satıcılı kargoyu erken göster | İptal nedeni, zamanında sevk; uydurma SLA yok |
| Grubit/güç topuzu SEO pilotu | GSC konum7–8, küçük fakat somut görünürlük | Gerçek ürün bilgisi + kategori/rehber iç linkleri | Sabit sorgu kümesinde tıklama, satın alma, stok/gösterim birlikte |
| Tekrar sipariş | Tüketim ürünleri katalogda | Hesap geçmişinden aynı ürün/varyantı bulmayı kolaylaştır | 60/90 gün tekrar sipariş ve katkı; iletişim izni korunur |
| B2B ekipman teklifi | Teknik seçim gerektiren raf/zemin/tesis ürünleri | Ölçü/adet/şehir/kurulum ihtiyacına göre teklif taslağı | Nitelikli talep→kazanılan sipariş, cevap süresi; otomatik fiyat vaadi yok |

Nutraxin SKU için 125 eklenen adet /118 görüntülenen adet oranı %100 üstü olabilir; bu kullanıcı dönüşüm oranı değildir. Çoklu adet/tekrar olayları ayıklanmadan “harika sepet performansı” veya “ödeme kesin bozuk” çıkarımı yapılmaz.

Ciro denklemi nitelikli oturum × satın alma oranı × ortalama sipariş tutarıdır; pazaryerinde yönetilecek karar metriği iptal/iade sonrası **platform katkısıdır**. Komisyon geliri − ödeme komisyonu − platformun karşıladığı kargo/indirim − iade/destek değişken maliyeti. Sipariş GMV'sini platform cirosu veya kâr diye kullanmayın. Somut lift/ROAS hedefi maliyet ve doğru temel dönem kurulmadan verilmedi.

## 9. GEO: yapay zekâ cevaplarında önerilebilir olma

PDF'deki GEO47, “ChatGPT'de %47 görünürlük” değil; teknik/içerik/güven hazırlığına verilen bileşik skor. AI cevapları üzerinde kontrollü marka görünürlük testi yapılmadı. Mevcut robot erişimi ve llms.txt çalışıyor. Google, AI özellikleri için ayrı bir özel şema/dosya zorunlu tutmuyor. [Google AI features](https://developers.google.com/search/docs/appearance/ai-features).

Öncelikler:

1. Fiyat/stok/marka/ölçü gerçeğini sayfa, şema ve feed arasında eşitle. Yanlış fiyatlı FAQ, daha fazla FAQ eklemekten önce düzeltilmeli.
2. Gerçek seçim tabloları üret: tatami 13/26/40 mm, net alan/paket, dambıl tek/çift/set, termos hacim/ağırlık/bakım. Üretici ve satıcı verisinin hangi satırı desteklediği belli olsun.
3. Ürün ve rehberde özgün saha fotoğrafı, ölçüm yöntemi, gerçekten katkı veren uzman/yazar ve güncelleme tarihi kullan. Sadece tarih yenilemek güncellik kanıtı değildir.
4. Şirket, satıcı ve üretici markasını ayrı modelle. Wikidata kullanıcı sayfasını bağımsız marka varlığı diye göstermeyi bırak; gerçek kaynak olmadan entity kaydı veya sahte atıf üretme.
5. Rehberi kalıcı kategori ve uygun ürünlere bağla; “hangi ürün kime uygun değil?” gibi satın alma kararını açıklayan dürüst sınırlar ekle.
6. Ücretsiz/manual gözlem seti kurulursa 20 sabit soru, ülke/dil, sağlayıcı, model, tarih, cevap ve kaynak URL kaydedilsin. Ürün önerilmesi ile siteye kaynak verilmesi ayrı ölçülsün; haftalık değişim küçük örneklem olarak raporlansın. Ücretli model çağrısı yapılmadı.

İlk sorular örneği: “20 m² ev spor alanına hangi tatami kalınlığı ve kaç paket gerekir?”, “24 kg ayarlanabilir dambıl tek adet mi çift set mi nasıl anlaşılır?”, “0,4 ve 0,6 litre yemek termosu seçiminde hangi özellikler karşılaştırılır?” Bunlar ölçülmüş arama hacmi değil, mevcut ürün aileleriyle uyumlu içerik/araştırma taslağıdır.

## 10. Kullanıcının PDF'sini nasıl kullanmalıyız?

206 sayfalık katalog raporu sadece 10 URL ölçüyor; rapordaki 5.000 URL envanterinin %0,2'si. 5.000 sayısı mevcut sitemap/DB toplamının tamamı değildir. Ürün sınıfı 2/10 görünse de doğrudan ürün detayı yalnız bir URL; mağaza sayfasının ürün sınıfına girmiş olma ihtimali var. Kategori/marka landing'leri örneklemde yok; blog örnekleri fazla temsil ediliyor. Bu yüzden 68,3 ve47 site geneline güvenilir kalite oranı gibi yorumlanmamalı.

Puan hesabı aritmetik olarak doğru: SEO68,273→68,3; GEO46,995→47. Fakat “Teknik SEO68,3” etiketi yanıltıcı: gerçek teknik bileşen96,7. İçerik ve güven ağırlığı toplam%46; puan kaybının%88,6'sı bu iki bileşenden. Ürün panelinin99,34'ü, Lighthouse SEO100 ve detaylı analiz68,3 farklı motor/kapsamlardır.

PDF'deki redirect “yok” sonucu timeout üzerinden verilmiş; canlıda root301/tr doğrulandı. Wikidata User:Sportoonline bağımsız marka doğrulaması değil. SPF/DMARC iddiası ayrıca DNS kanıtı gerektiriyor; bu ana araştırmada yeniden DNS audit yapılmadı. “van” şehir eşleşmesi, `/urun/` köküne içerik ekleme ve her iletişim sayfasını300kelime yapma önerileri olduğu gibi uygulanmamalı. Puanı yükseltmek yerine ticari ve teknik fayda ölçülmeli.

PDF'nin yararlı tarafı kontrol kataloğu ve bileşen izlenebilirliği. Bunu gerçek kategori/ürün/satıcı örneklemiyle tabakalı yeniden çalıştırmak gerekir: yüksek trafik, yüksek satış, yüksek fiyat, farklı satıcı, kampanyalı, stok dışı ve sorunlu URL grupları. Temsil stratejisi ve oranlar raporda açıklanmalı; örneklem mutlaka katalogla birebir orantılı olmak zorunda değil.

## 11. Önerilen 90 günlük uygulama sırası

Aşağıdaki zamanlar başlangıçtan sonraki önerilen çalışma pencereleridir; ekip taahhüdü veya tamamlanmış iş değildir. Uygulama yetkisi bu araştırmada kullanılmadı.

| Pencere | Somut teslim | Kabul kapısı | Önerilen sorumluluk |
|---|---|---|---|
| Gün1–3 | Fiyat resolver ve20SKU eşleşme kontrolü; GA4 TL etiketi/rapor para birimi; sipariş yaşam döngüsü sözlüğü | PDP/şema/feed fark0; metriklerin para birimi ve kapsamı açık | Ürün backend/frontend + analitik |
| Gün1–7 | 19 siparişin ölçüm/izin/ödeme dönüşü mutabakatı; iptal/iade hareketleri | Kanıt varsa ölçüldü/izin yok/teknik sınıfı, yoksa bilinmeyen; yeni pilotta teşhis; gerçek iadeyle durum eşleşmesi | Analitik + ödeme/operasyon |
| Gün1–7 | Kategori hata-state log/fixture, Merchant rapor OAuth uyumu | Teknik hatada yanlış0/noindex0; gerçek ürün durumları panelde okunabilir | Platform mühendisliği |
| Gün4–14 | Merchant pauseALL4803 karar/kaynak incelemesi, aktif11red,34toplamred/36pending listesi ve marka pilotu | Her issue için gerçek SKU nedeni; red/uyarı/bekleyen ayrı; yanlış marka yok | Katalog + feed |
| Gün4–14 | Nutraxin/Cimri mobil alışveriş incelemesi; kargo/stock/satıcı SLA | Checkout adımları tutarlı; tekrar event kontrolü; maliyet ve iptal sonrası katkı | CRO + operasyon |
| Gün8–21 | 200SKU kategori/kimlik pilotu; ilk50 üründe teknik bilgi | Doğru kategori için önerilen kalite kapısı≥%98; kritik ürün alanları tam | Katalog + içerik |
| Gün15–30 | 2–3 odak kategori, Grubit/güç topuzu pilotu, ilgili6rehber revizyonu | Gerçek ürün/kategori bağlantıları; baseline ve yayın tarihleri kayıtlı | SEO + editör |
| Gün31–60 | İlk kohort karşılaştırması, satıcı operasyonu, gerekçeli ürün feed ölçekleme | Trafik/stock/kanal karışımı açıklanmış sonuç; iptal sonrası katkı | Analitik + ticari yönetim |
| Gün61–90 | Kazanan kategoriyi büyütme, B2B teklif/tekrar sipariş deneyi | Pozitif katkı ve güvenilir ölçüm; başarısız hipotezler kapatılır | Ticari ürün ekibi |

### Haftalık ölçüm kartı

- **Sipariş gerçeği:** paid master, cancelled/refunded alt siparişler, teslim edilmiş tutar, gateway mutabakatı, komisyon ve değişken maliyet.
- **Ölçüm kalitesi:** paid transaction→GA4 hash eşleşmesi; izin segmenti; mükerrer purchase; kaynak boş payı; payment referral.
- **Arama:** odak URL ve sorgu gruplarında GSC click/impression/CTR/position; marka dışı yalnız görünen sorgu kapsamıyla; stock günleri.
- **Ürün dağıtımı:** Shopping/free approved/disapproved/pending; destination yok ayrı; fiyat güncellemesi ve landing/görsel hataları.
- **Katalog:** doğru marka/kategori/GTIN kapsamı, stock tazeliği, fiyat yüzey eşleşmesi, kritik alan eksikleri.
- **Müşteri deneyimi:** ürün→sepet→checkout→ödeme, yalnız aynı oturum/kişi kurgusu doğrulanınca gerçek huni; mobil teknik hata ve satıcı sevk süresi.
- **GEO:** AI referral oturum/sipariş; varsa sabit soru gözlemleri. Referral, cevapta görünürlük ve kaynak olma ayrı.

## 12. Son karar: ilk yapılacak beş iş

1. **765/850 fiyat ayrışmasını gider; ürünün tek doğru fiyatını her kanala taşı.** Hem güven hem Google ürün verisi için somut, doğrulanmış hata.
2. **Gerçek sipariş ile GA4'ü aynı para birimi ve yaşam döngüsünde birleştir.** 6/19 eşleşme, iptal edilmiş purchase ve boş Tanitio sipariş tabakası varken pazarlama bütçesi kararı eksik veriyle veriliyor.
3. **Kategori hata durumunu ve ürün sınıflandırmasını düzelt.** Teknik fetch hatası noindex'e dönüşmemeli; satışa açık ürün doğru ticari sayfada bulunmalı.
4. **Merchant'taki gerçek marka ve dağıtım sorunlarını SKU bazında kapat.** 34 red ile380yüzeye özel politika etiketini karıştırma;4.803pauseALL kaydın kararını/senkron yolunu bul, uygun ürünler için kontrollü açma planı çıkar.
5. **Mevcut kanıtlı ürün ailelerinde odaklan.** Grubit/güç topuzu görünürlüğü; tatami/termos ticari yolu; Nutraxin/Cimri dönüşüm incelemesi. Sonuç ve katkı doğrulanınca ölçekle.

Google'da her aramada ilk sıranın garantisi yok. Bu planın amacı puan üretmek değil: doğru ürünün uygun sorguda bulunması, sayfanın güven vermesi, alışverişin tamamlanması ve iptal sonrası platforma katkı kalmasıdır.

## 13. Kaynak ve yeniden üretim notları

Canlı snapshot'lar `sportoonline-analysis-20260929/data/` altında; dosyalarda sorgu dönemleri, tenant, toplama zamanı ve ilgili API istekleri bulunur. Ana dosyalar:

- `live-tenant.json`: Tanitio tenant kimliği, katalog ve tüm indeks kayıtlarının aggregate'i. `audits` alanındaki sort-buffer hatası nedeniyle auditler buradan kullanılmadı.
- `live-extra.json`: küçük kolon seçimiyle başarılı son audit kayıtları; PDF skoru68,3/GEO47 ile eşleşir.
- `google-live.json`: GA4 boyutsuz/boyutlu raporlar ve GSC final28g verisi; ham API metadata/parabirimi/saatdilimi korunur.
- `commerce-live.json`: ürün temel SEO, katalog arama verisi ve boş sipariş tabakası. Buradaki ilk `indexedCatalog` join yanlış anahtarla boş eşleşmiştir; **karar kaynağı değildir**. Doğru kaynak `catalog-index.json`/gsc_url_hash.
- `orders-live.json`: Laravel ana/alt sipariş aggregate'leri; testler hariç, müşteri PII yok.
- `ga4-transactions.json`, `order-hashes.json`, `reconciliation.json`: hash tabanlı işlem mutabakatı ve TRY yeniden sorgu; hash satırları yayımlanan özet uygulamasına taşınmamalı.
- `merchant-direct.json`: hesap, account issues ve ilk1000ürün; tam katalog için kullanılmaz.
- `merchant-all.json`: ilk tam 8 sayfa/7621 normalize ürün; `merchant-summary.json` tekrarları ürün/yüzey seviyesinde ayırır. `merchant-all-with-pause.json` ikinci tam okumada pause/dataSource alanlarını ekler; `merchant-pause-summary.json` duraklatma ve birebir URL örtüşmesini gösterir.
- `ads-merchant-live.json`: tenant kapsamındaki Ads ve eski Merchant summary hatası.
- `collect-*.ts/php`: kullanılan salt okunur toplama komutları; `summarize-merchant.py` yerel dönüşüm.
- `technical/`: HTML/XML, örneklem indeksi, URL audit CSV ve görsel cevapları.
- `pdf/`: PDF metni, sayfa görselleri, Claude girdisi/çıktısı.

Tüm public fiyat/stock/ürün sayıları gözlem anına aittir; çalışma sırasında dahi değiştiği görüldü. Rakip fiyat/stock benchmark'ı, backlink envanteri, Türkiye lokasyonlu kapsamlı SERP takibi, ödeme tamamlamalı kullanıcı testi, gateway iade hareketi ve bağımsız AI sağlayıcı görünürlük testi tamamlanmadı. Bu eksikler uydurma puanlarla doldurulmadı; ilgili önerilerin kabul adımlarına kondu.
