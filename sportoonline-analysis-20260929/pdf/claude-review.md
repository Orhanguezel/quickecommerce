# SportoOnline – Tanitio Katalog 1.3 (29.09.2026): Bağımsız Eleştirel Değerlendirme

**Kapsam notu:** Bu değerlendirme yalnızca bana verilen PDF metnine dayanıyor. Metinde s. 1–13 ve s. 161–206 var. **s. 14–160 yok.** Ürün sayfası, ana sayfa detayları ve diğer sayfaların kontrollerinin büyük bölümü bu aralıkta olduğundan o sayfalar hakkında hüküm vermiyorum. Canlı gözlem, tarama veya araç kullanımı yapmadım. Stok, marj, GA4 ve Search Console değerleri bilinmiyor ve tahmin edilmemiştir.

---

## 0. Yönetici özeti: Rapor ne söylüyor, ne söyleyemiyor?

Raporun hacmi (206 sayfa, 1178 kontrol satırı, s. 1–2) güven vermemeli. Bunun üç nedeni var:

1. **Örneklem 10 URL, envanter en az 5000 URL.** Oran %0,2 (s. 2, s. 205). Sitemap okuması 5000'de kesilmiş (`truncated: Evet`, s. 204–205). Gerçek envanter büyüklüğü bilinmiyor.
2. **1178 satırın 362'si "Bilgi"dir (%31), 747'si "Uygun"dur** (s. 2). Aksiyon gerektiren sinyal 69 satır. Bunların önemli kısmı aynı şablon kontrolünün tekrarıdır (s. 2'deki not bunu kabul ediyor).
3. **E-ticaret gelirinin taşıyıcısı olan kategori ve marka sayfalarından hiçbiri örneklemde yok** (ayrıntı §2.1).

Kısaca rapor iki şey için iyi bir başlangıçtır: şablon düzeyindeki bazı sinyaller ve birkaç somut tutarsızlık. Site geneli bir sağlık hükmü vermek için yetersizdir.

---

## 1. Kanıtlanan ve kanıtlanmayan bulgular

### 1.1 Makul ölçüde kanıtlanan (tek ölçüm, doğrulama önerilir)

| Bulgu | PDF sayfası | Yorum |
|---|---|---|
| `/tr/magaza/sporcu-besinleri` sayfası `noindex, follow` | s. 3, s. 9 (Googlebot risk 45/100, 1 engel) | Etiketin varlığı kanıtlı. **Hatalı olduğu kanıtlı değil** (bkz. §2.4). |
| CrUX origin verisi: LCP 1359 ms, INP 131 ms, CLS 0,06 (31.08–27.09.2026) | s. 191 | Üç metrik de "iyi" eşiğin içinde. Ancak mobil/masaüstü kırılımı yok ve veri URL düzeyinde değil, origin düzeyinde. |
| SPF yok, DMARC yok, MX kaydı 0 | s. 8, s. 12 | SEO bulgusu değil ama iş açısından kritik olabilir (§3). |
| Alan adı bitişi 2027-03-03, kalan 155 gün | s. 11 | Hesap doğru. "3+ yıl kayıt güven sinyalidir" iddiası ise kanıtsız bir SEO efsanesi. |
| Blog başlığında "2024" (Eylül 2026 itibarıyla) | s. 4, s. 175 | Başlık uzunluğundan çok daha önemli bir güncellik sorunu. Rapor bunu hiç belirtmiyor. |
| Blog iç linkleri kategori yerine `/tr/urunler?search=...` arama URL'lerine gidiyor | s. 197, 201, 202; parametreli link %25,93 (s. 173) | Kanıtlı. Gelir etkisi olası (§3). |
| Kategori taksonomisinde çakışan adlar: `tek-kullanim` / `tek-kullanimliklar`, `spor-outdoor` / `outdoor-kamp` | s. 194 | Kanıtlı. Ürün sayfası ise ana sayfada linklenmeyen `/kategori/spor-aletleri` adresine bağlanıyor (s. 200). |
| Aynı og:image (logo) ana sayfa, kampanyalar ve kuponlarda kullanılıyor | s. 5–6 | Kanıtlı, etkisi düşük. |
| Sitenin kendini "çok satıcılı spor pazaryeri" olarak tanımlaması | s. 195 (hakkımızda terimleri), s. 192 (`/satici-basvuru`) | İş modelini anlamak için raporun en değerli verisi. Rapor bundan hiçbir sonuç çıkarmamış. |

### 1.2 Kanıtlanmayan veya zayıf kanıtlı

- **HTTP→HTTPS yönlendirmesi "Yok"** (s. 7, s. 11). Sonuç "zaman aşımı". Yani yönlendirmenin yokluğu değil, yanıtın alınamaması ölçülmüş. Aynı raporda `www.sportoonline.com HSTS: Aktif` yazıyor (s. 13), bu da www host'undan HTTPS yanıtı alındığını gösteriyor. Tablo, tarayıcı ağındaki bir 80 portu probe sorununa daha çok benziyor. **"Sorun" etiketi doğrulanmadan kabul edilmemeli.**
- **İç link kaybı 1,67 puan** (s. 5). Metin "sayfaların bir kısmı gövdeden iç bağlantı almıyor" diyor. Oysa sayfa başı genişletilmiş sinyallerin hepsinde link puanı 100 (s. 193–202). Bulgu, kendi kanıt tablosuyla çelişiyor.
- **Bölüm kök sayfası eksikliği** (Bulgu 10–13, s. 6–7). Muhtemelen yanlış pozitif (§2.3).
- **"Otorite 100/100"** (s. 189–190). Yalnızca Hakkımızda linkinin ve Organization şemasının varlığını ölçüyor. Bunlar şablon öğeleridir. Dış otoriteyi (bahsedilme, bağlantı, basın) ölçmüyor.
- **GEO 47/100** (s. 2, s. 192). Raporun kendisi bunun AI yanıtlarında görünürlük olmadığını söylüyor (s. 2, s. 204). Doğru, ama bu sayı pazarlama kararına dayanak yapılmamalı.
- **"131 SEO uzmanı anketi"** (s. 3). Kaynak, yöntem ve soru metni verilmemiş. Ağırlıkların gerekçesi olarak kullanılıyor ama denetlenemez.

---

## 2. Puan matematiği ve metodoloji zaafları

### 2.1 Örneklem temsiliyeti: "tabakalı" iddiası tutmuyor

s. 2 örneklemin "tür dağılımına göre seçilmiş tabakalı" olduğunu söylüyor. s. 205'teki envanter ile örneklem karşılaştırıldığında:

| Tür | Envanter | Örneklem | Envanterdeki pay | Örneklemdeki pay |
|---|---|---|---|---|
| product | 4814 | 2 | %96,3 | %20 |
| blog | 16 | 3 | %0,3 | %30 |
| other | 158 | **0** | %3,2 | %0 |
| contact / service / home / about | 5 / 5 / 1 / 1 | 1 / 2 / 1 / 1 | — | — |

Bu tabloyu Bulgu 10–13 ile birlikte okuyunca iki sonuç çıkıyor:

- `/urun/` 4780 + `/magaza/` 34 = **4814**, yani "product" sayısının tamamı. **Satıcı mağaza sayfaları "ürün" olarak sınıflandırılmış.** Örneklemdeki iki "ürün" sayfasından biri aslında mağaza sayfası (s. 10, #4). Bu durumda gerçek ürün sayfası örneklemi **tek URL**: `/tr/urun/egzersiz-tekeri-beyaz-siyah` (s. 10, s. 200).
- `/kategori/` 134 + `/marka/` 23 = 157, yani büyük olasılıkla "other" grubu. **Sıfır örnek.** Bir pazaryerinde kategori ve marka listeleme sayfaları organik ticari trafiğin ana giriş kapısı olma eğilimindedir. Rapor bu sayfalar hakkında hiçbir şey söyleyemez.

Bu seçim tabakalı örneklem değildir. "Her türden en az bir örnek" mantığıyla yapılmış bir kapsama seçimidir. Sonuç olarak site geneli puanlar 3 blog yazısı ile iletişim, kupon ve kampanya gibi yardımcı sayfaların ağırlığıyla oluşuyor.

### 2.2 SEO puanı: aritmetik doğru, etiket yanıltıcı

s. 192'deki bileşenlerle yeniden hesap:

25,6×0,26 + 56,2×0,20 + 96,7×0,10 + 100×0,08 + 99,8×0,08 + 72,2×0,06 + 100×0,06 + 100×0,05 + 100×0,04 + 74,4×0,04 + 80,5×0,03 = **68,27 ≈ 68,3** ✔

Ağırlıklar toplamı 1,00. Kayıp hesapları da doğru: (100−25,6)×0,26 = 19,34 (s. 3); (100−56,2)×0,20 = 8,76 (s. 4).

**Sorunlar:**

- s. 2 bu sayıyı **"Teknik SEO"** diye sunuyor. Oysa ağırlığın %46'sı içerik kalitesi ve E-E-A-T proxy'sinden, yalnızca %10'u "technical" bileşeninden geliyor. Teknik bileşen 96,7 alıyor.
- İçerik kalitesi 25,6 sonucu, **kendi rolü içerik olmayan sayfaları içerik ölçütüyle puanlamaktan** etkileniyor olabilir: iletişim 50 kelime, kampanyalar 134, kuponlar 148 (s. 10). s. 14–160 elimde olmadığı için sayfa bazlı katkıyı doğrulayamıyorum. Ancak sayfa türüne göre ayrı beklenti tanımlanmadığı açık.
- `onPage 100` ve `technical 96,7` puanları, aynı raporda Yüksek önemde bir noindex bulgusu (s. 3) ve "Sorun" etiketli bir yönlendirme varken veriliyor. Önem sınıflandırması ile skor birbirinden kopuk.

### 2.3 GEO puanı: çift sayım ve açıklanmayan toplulaştırma

s. 192: 13×0,25 + 15×0,20 + 62,5×0,20 + 68,3×0,15 + 100×0,10 + 80×0,10 = **47,0** ✔

- **Çift sayım:** GEO'nun "technical" bileşeni 68,3, yani doğrudan SEO toplam puanı. İçerik kalitesi zaten bu 68,3'ün içinde olduğu halde GEO'ya bir kez daha giriyor ve "Güven: Yüksek" etiketi taşıyor.
- **Açıklanmayan fark:** Sayfa düzeyinde `citability 36`, `brand 50`, `eeat 100` (s. 170, s. 186). Site düzeyinde `13`, `15`, `62,5` (s. 192). Brand sinyali site düzeyinde bir sinyal olmalı, sayfaya göre değişmemeli. Toplulaştırma yöntemi yazılmamış.
- **Yanlış pozitif, doğrulanmış profil:** `brand` sinyalindeki "verified profile" `https://www.wikidata.org/wiki/User:Sportoonline` (s. 170). Bu bir Wikidata **kullanıcı sayfası**, varlık (Q-öğesi) değil. Varlık kanıtı sayılmamalı. Aynı adres sitenin `sameAs` listesinde de var (s. 170, s. 186). Listede ayrıca sikayetvar.com ve sitenin kendi kök adresi bulunuyor. Varlık tanımı bakımından bu liste temizlenmeli.
- `citability: optimal Blocks 0` (s. 171, s. 187) için "optimal blok" tanımı verilmemiş, bu yüzden bulgu aksiyona dönüşemez.
- `Site politikası: Ölçülmedi` (s. 170). AI tarayıcılarına robots.txt politikası bilinmeden GEO hazırlığı hakkında konuşmak eksik kalır.

### 2.4 Yanlış pozitif ve yanlış negatif örnekleri

1. **Noindex = Yüksek önem** (s. 3). Sayfa, çok satıcılı bir pazaryerinde satıcı mağaza sayfası. İnce mağaza sayfalarını bilinçli olarak noindex yapmak meşru bir tercih olabilir. Asıl kanıtlanabilir tutarsızlık şu: örneklem sitemap'ten seçildiği için (s. 205, `stratified_sitemap`) **noindex bir URL sitemap'te bulunuyor**. Sorun "noindex'i kaldır" değil, "politikayı belirle, sitemap ile robots'u uyumlu hale getir" olmalı.
2. **Bölüm kök sayfası yok** (s. 6–7). Rapor `/urun/` yazıyor, gerçek yollar `/tr/urun/`. Ayrıca `/tr/urunler` (s. 193) ve `/tr/magazalar` (s. 196) 200 dönüyor ve linkleniyor. Hub işlevi farklı adreste zaten var. Yeni `/urun/` sayfası açmak gereksiz içerik ve olası kopya üretir.
3. **SSS yok** (s. 181). Aynı sayfada "Sık Sorulan Sorular" H2'si ve üç soru H3'ü var (s. 176). Dedektör yalnızca "SSS" kısaltmasını veya FAQPage şemasını arıyor. Bu bir **yanlış negatif**.
4. **Yerel SEO: "Şehir adı başlıkta: van"** (s. 180). Akıllı saat yazısında "van" dizesi büyük olasılıkla "Polar **Van**tage" (s. 176) veya benzeri bir alt dize eşleşmesinden geliyor. Şemadaki adres ise Karşıyaka (s. 180). Açık bir **alt dize yanlış pozitifi**.
5. **Görsel ölçüleri:** s. 162'de koşu yazısı için "Ölçü bilgisi eksik: 0 · Uygun". s. 201'de aynı sayfa için `dimensions 0 / 7`, puan 66,7. Aynı sayfa için iki çelişkili sonuç var ve `images 80,5` bileşeni bu çelişkiden etkileniyor.
6. **Deneyim 100/100** (s. 166, s. 182). "Kullanım" gibi ifadelerin ve birimli sayıların varlığı birinci el deneyim sayılıyor. Oysa akıllı saat yazısında en sık kelimeler "ürün, kullanım, performans, düzenli, hafta, beslenme" (s. 184). "Saat" kelimesi ilk 20'de bile yok (s. 188). "Beslenme takviye" ifadesi hem saat hem koşu ayakkabısı yazısında 3'er kez geçiyor (s. 168, s. 184). Saat yazısında 26 H2'ye karşılık 23 paragraf var (s. 183), yani bölüm başına bir paragraf bile düşmüyor. "Detaylı Rehber Planı", "Uygulama Adımları", "Karar Matrisi", "Editoryal Not" gibi H2'ler ve jenerik SSS soruları (s. 176) **şablonla üretilmiş içerik hipotezini** güçlendiriyor. Proxy puanı bunun tersini söylüyor.
7. **JS dosyası >15 = yavaş** (s. 8, s. 163). CrUX verisi iyi (s. 191). Eşik gerekçesiz ve saha verisiyle çelişiyor.
8. **Tekrarlanan kontrol tablosu** (s. 7–9). "Tutarlılık skoru 0/100 · Sorun" gibi satırlar hangi URL'ye ait olduğu belirtilmeden listeleniyor. Aksiyona dönüştürülemez.
9. **Başlık kesilmesi:** Bulgu 4'ün kanıtında başlık "…Başlangıç Rehbe (97 kr)" olarak geçiyor (s. 9). Gösterilen metin 97 karakterden kısa. Kanıt değeri raporda kırpılmış, gerçek başlık doğrulanmalı.

### 2.5 E-E-A-T proxy'si: sayfa türünü tanımıyor

Boyut ağırlıkları 32/28/18/22 ile 47,1×0,32 + 34,2×0,28 + 53,2×0,18 + 100×0,22 = **56,2** ✔ (s. 189). Sinyal sayıları 10 sayfa × sabit sinyal adedi (30/40/20/20). Yani **yazar, tarih ve SSS beklentisi iletişim, kupon ve ürün sayfalarına da uygulanıyor.** Uzmanlık 34,2 puanının bir kısmı "iletişim sayfasında yazar yok" türü anlamsız kayıplardan geliyor olabilir. Rapor sayfa bazlı ayrımı göstermediği için bunu kesin olarak söyleyemiyorum. Yöntemin sayfa türüne göre ayrım yapmadığı ise açık.

---

## 3. Gelir odaklı öncelikler

Stok, marj ve GA4 verisi olmadığı için sıralama **risk ve kapsam mantığıyla** yapıldı, gelir tahminiyle değil.

1. **Kategori, marka ve ürün şablonlarının gerçek denetimi.** Envanterin yaklaşık %99'u bu şablonlarda (s. 205) ve rapor bunları neredeyse hiç görmedi. Her şablon türünden en az 20–30 URL için şu kontroller yapılmalı: indekslenebilirlik, self-canonical, ham HTML'de ürün listesinin bulunup bulunmadığı, Product/Offer yapılandırılmış verisi ve fiyat/stok tutarlılığı. Dikkat çekici bir işaret: mağaza sayfasının gövdesinde yalnızca 2 iç link bulunmuş (s. 196). Ürün ızgarası ham HTML'de yoksa (istemci tarafında üretiliyorsa) bu durum kategori sayfaları için de geçerli olabilir. Doğrulanmalı.
2. **Mağaza (satıcı) sayfası politikası.** Hangi satıcı sayfaları indekslenecek? Ürün adedi ve özgün içerik eşiği ne olacak? Sitemap bu kararla uyumlu hale getirilmeli (s. 3, s. 6–7).
3. **Taksonomi temizliği.** Çakışan kategori adları (s. 194) ve ana navigasyonda olmayan `spor-aletleri` (s. 200) hem iç link değerini hem de kullanıcı yönlendirmesini bölüyor.
4. **Blog'dan ticari sayfalara giden linkleri kategori URL'lerine çevirmek.** Arama sonuç URL'leri (s. 197, s. 201–202) ile ana sayfadaki `/tr/ara?q=` ve `flash_sale_id` linkleri (s. 193–194) kalıcı ticari sayfalara yönlendirilmeli. Arama sayfalarının robots durumu bilinmiyor ve kontrol edilmeli.
5. **İşlemsel e-posta teslimi.** SPF/DMARC yok, MX 0 (s. 8, s. 12). Sipariş onayı ve sepet hatırlatması bu alan adından gönderiliyorsa teslim sorunu doğrudan gelir kaybıdır. DMARC yokluğu marka adına oltalama riskini de açık bırakır. Sayfalarda görünen e-posta adresi bu alan adındaysa MX 0 ile gelen postayı alamıyor olabilir (s. 8, s. 164). Doğrulanmalı.
6. **Ürün sayfalarında doğrulanmış ürün yorumları.** Raporun s. 169'daki uyarısı işletme hakkındaki kendi yorumları için geçerli. Pazaryerinde gerçek alıcıların ürün yorumları farklı bir durum ve dönüşüm açısından değerli olabilir.
7. **Sporcu besinleri kategorisinin güven katmanı.** Takviye ürünleri sağlıkla ilişkili (YMYL'ye yakın) bir alan. Ürün sayfalarında satıcı kimliği, mevzuatın gerektirdiği izin/onay bilgileri ve blogdaki sağlık iddialarının ("100 Kilo Veren Adam", s. 161) uzman kontrolü hukuk ekibiyle birlikte ele alınmalı.
8. **Operasyonel:** Alan adı otomatik yenilemesi (155 gün, s. 11) ve HTTP→HTTPS probe'unun tekrarlanması (s. 11). Düşük maliyetli, felaket önleyici işler.

**Önceliği düşük olanlar:** başlık uzunluğu (62 karakterlik başlık için 2 karakterlik fark, s. 4), og:image, inline style, meta keywords, link title özniteliği (s. 174). Hız da şu anki veriye göre öncelik değil (s. 191).

---

## 4. SEO ve GEO ayrımı

| | SEO | GEO |
|---|---|---|
| Hedef | Google'da tarama, indeksleme, sıralama, tıklama | AI yanıtlarında (AI Overviews/AI Mode, sohbet asistanları) markanın anılması veya kaynak gösterilmesi |
| Başarı ölçüsü | Search Console gösterim/tıklama, indeks kapsamı, organik gelir | Sabit bir soru paneli üzerinden anılma ve kaynak gösterilme oranı |
| Bu raporun ölçtüğü | HTML proxy'leri, sayfa başına | Aynı proxy'ler ve varlık sinyalleri. **Görünürlük ölçülmedi** (s. 2, s. 204) |
| Ortak zemin | İndekslenebilirlik, doğru varlık tanımı ve özgün içerik ikisinin de ön koşulu | |

GEO için gerçekçi adımlar:

- `sameAs` listesinin temizlenmesi (Wikidata kullanıcı sayfası çıkarılmalı).
- AI tarayıcı politikasının bilinçli olarak belirlenmesi (s. 170'te "Ölçülmedi").
- Kopyalanamayacak içerik üretilmesi: gerçek satış verisinden kişisel veri içermeyen istatistikler, iade nedenleri, beden/numara uyum verisi gibi.
- Ürün verisinin yapılandırılmış ve tutarlı olması.

llms.txt gibi dosyaların etkisine dair kanıt sınırlı. Bütçe ayrılacaksa deney olarak ele alınmalı.

---

## 5. Marka pozisyonu (hipotez)

**Veriye dayanan kısım:** Çok satıcılı spor pazaryeri (s. 195). Ürün yelpazesi spor beslenmesi, fitness ekipmanı, outdoor ve spor giyim (s. 11, s. 193–194). Satıcı başvuru akışı var (s. 192). İzmir/Karşıyaka adresi (s. 180).

**Hipotezler (doğrulanmamış):**

- **H1 – "Doğru sporu ve ekipmanı seçtiren dikey pazaryeri":** Genel pazaryerlerinden farkı rehber içerik ve küratörlük olur. Bunun için rehberlerin şablon değil, gerçek karşılaştırma ve test verisi içermesi gerekir.
- **H2 – Ev fitnessı ve ekipman odağı:** Örneklemdeki tek ürün ve ürün sayfasının ilgili ürün linkleri (dambıl, tatami, pota, s. 200) bu yönde bir yoğunluğa işaret ediyor olabilir. Envanter dağılımı bilinmiyor.
- **H3 – Sporcu beslenmesi odağı:** Arama talebi yüksek olabilir, ama mevzuat ve güven eşiği de yüksek.

Hangisinin seçileceği kategori bazlı ciro, marj, stok derinliği ve satıcı kalitesi verisine bağlı. Bu veriler raporda yok.

---

## 6. 30/60/90 günlük plan

**0–30 gün: Ölçüm zemini ve ucuz riskler**

- Search Console'da indeks kapsamını sayfa türüne göre al (ürün/kategori/marka/mağaza/blog/arama). Sitemap'i tam oku (5000 sınırı olmadan).
- Tüm envanteri tara: ham HTML ile render edilmiş HTML'i karşılaştır. Öncelik kategori şablonu.
- Mağaza sayfası politikası kararını ver, sitemap ve robots uyumunu sağla.
- HTTP→HTTPS ve www yönlendirmesini farklı ağlardan tekrar test et.
- SPF/DMARC kur (DMARC önce `p=none` ve raporlama ile). MX ve görünen e-posta adresini doğrula. Alan adı otomatik yenilemesini doğrula.
- `sameAs` listesini temizle.

**31–60 gün: Ticari şablonlar**

- Kategori ve marka şablonları: benzersiz başlık/H1, kısa ve özgün giriş metni, ürün listesinin ham HTML'de bulunması, faset/parametre kuralları.
- Taksonomi birleştirme ve 301 haritası (`tek-kullanim*`, `spor-outdoor`/`outdoor-kamp`, `spor-aletleri`).
- Ürün şablonu: Product/Offer verisi ve doğrulanmış ürün yorumları.
- Blog linklerini arama URL'lerinden kategori URL'lerine taşı.

**61–90 gün: İçerik ve GEO**

- 16 blog yazısını tek tek gözden geçir: "2024" ifadeli ve şablonla yazılmış metinleri güncelle, birleştir veya kaldır. Yazarın (`/tr/yazar/engin-eser`, s. 197) uzmanlık alanını görünür kıl. Sağlıkla ilgili iddiaları uzman kontrolünden geçir.
- Satış verisinden türetilmiş 2–3 özgün içerik varlığı hazırla.
- 30–50 soruluk bir AI yanıt paneliyle GEO başlangıç değerini ölç ve 90. günde aynı paneli tekrarla.

---

## 7. Eksik veriler

- PDF s. 14–160 (ürün, ana sayfa ve yardımcı sayfa detayları).
- Search Console: indeks kapsamı, sorgular, sayfa türüne göre tıklamalar.
- GA4: açılış sayfası türüne göre organik gelir ve dönüşüm. Kanal payı.
- Kategori bazlı stok derinliği, marj ve iade oranı. Satıcı sayısı ve kalitesi.
- Merchant Center/ürün feed durumu.
- Sunucu logları (Googlebot'un sayfa türlerine dağılımı).
- robots.txt içeriği, AI tarayıcı politikası, arama sayfalarının robots durumu.
- Mobil ve masaüstü ayrı CrUX. URL düzeyinde alan verisi.
- Diğer dil sürümleri: hreflang geçerli görünüyor (s. 161, s. 177) ama örneklemdeki locale sayısı 1 (s. 205).

## 8. Kabul testleri (ölçülebilir, yüzde vaadi içermez)

1. `http://` ve `www` varyantları, üç farklı ağdan, tek adımda 301 ile `https://sportoonline.com/tr/...` adresine gidiyor.
2. Sitemap'teki URL'lerin tamamı 200 dönüyor, indekslenebilir ve self-canonical. Sitemap'te noindex URL sayısı 0.
3. Kategori, marka ve ürün şablonlarının her birinden rastgele 30 URL'de ürün adı ve fiyat ham HTML'de mevcut.
4. Ürün sayfası yapılandırılmış verisi Rich Results Test'ten hatasız geçiyor, görünen fiyat ve stokla birebir eşleşiyor.
5. Blog gövdelerinde `/urunler?search=` linki sayısı 0. Ticari linklerin tamamı kalıcı kategori veya ürün URL'lerine gidiyor.
6. Birleştirilen kategoriler 301 ile tek hedefe gidiyor, iç linkler güncellenmiş.
7. SPF ve DMARC kayıtları DNS'te mevcut. DMARC raporları alınıyor. İşlemsel e-postalar SPF/DKIM hizalı.
8. `sameAs` listesinde kullanıcı sayfası veya kendi alan adı yok.
9. Başlığında geçmiş yıl bulunan ve güncellenmemiş blog yazısı sayısı 0.
10. Search Console'da sayfa türüne göre "indekslendi" sayısı ve organik açılış sayfası geliri, 0. gün başlangıç değerine göre raporlanıyor. Hedef, başlangıç değeri alındıktan sonra belirleniyor.

---

**Sonuç:** Rapor aritmetik olarak tutarlı. Ancak yöntem sayfa türü ayrımı yapmıyor, örneklem kategori ve marka sayfalarını dışarıda bırakıyor ve birkaç kontrol (van/Vantage, SSS, görsel ölçüleri, Wikidata, kök sayfa) yanlış sonuç üretiyor. Bu raporun en doğru kullanımı, yukarıdaki doğrulama listesinin ilk girdisi olmasıdır. Yatırım kararı, tam envanter taraması ile Search Console ve GA4 verisi geldikten sonra verilmelidir.