# SportoOnline — PDF kanıt denetimi ve bağımsız Claude değerlendirmesi

Tarih: 29.09.2026. Kaynak: kökteki `sportoonline-seo-katalog (1).pdf` (206 sayfa, 1.074.286 bayt). Analiz kimliği: `6ef4099b-90ea-4c67-b4f2-aeec55cf6b0a`. PDF metni tamamen çıkarıldı; sayfa 2 ve 205 render edilip gözle incelendi. Bu alt rapor canlı site ölçümü değildir; PDF kayıtlarının güvenilirlik ve karar incelemesidir. Canlı bulgular ana raporda ayrıca değerlendirilmelidir.

## 1. En önemli sonuç

Rapor SportoOnline'ın bütün sitesini ve satış mekanizmasını ölçmüyor. 206 sayfanın kaynağı yalnız 10 URL ve bu URL'lerde tekrarlanan 1.178 kontrol satırı. 5000+ sitemap adresinin %0,2'si taranmış; keşif 5000'de kesilmiş. Sayfa 205 bunu `sitemap Truncated: Evet` olarak açıkça bildiriyor. Google'da indekslenen URL sayısı, toplam kullanılabilir stok, gerçek talep, dönüşüm, kâr ve gerçek AI atıfları bu katalogdan öğrenilemez.

68,3 puanı 'Teknik SEO' başlığıyla sunulsa da puanın %46'sı içerik ve güven sinyallerinden oluşuyor. Gerçek `technical` bileşen 96,7. Bu nedenle 'site teknik olarak %31,7 bozuk' yorumu yanlış olur. Yapılacak iş, puanı körlemesine 100'e çıkarmak değil; gelir getirme potansiyeli bulunan sayfaları doğru indeksletmek, ürün verisini ve güveni iyileştirmek, satın alma yolunu ölçmek olmalı.

## 2. Puanların tam hesabı

PDF sayfa 192. Formül: **toplam = Σ(kategori puanı × ağırlık)**. Kayıp: **(100 − kategori puanı) × ağırlık**. Ağırlıklar toplamı %100.

| SEO bileşeni | Puan | Ağırlık | Kazanılan toplam puan | Kaybedilen toplam puan |
|---|---:|---:|---:|---:|
| İçerik kalitesi | 25.6 | %26 | 6.656 | 19.344 |
| Otorite ve güven | 56.2 | %20 | 11.240 | 8.760 |
| Teknik | 96.7 | %10 | 9.670 | 0.330 |
| Sayfa içi | 100 | %8 | 8.000 | 0.000 |
| Konu kapsamı | 99.8 | %8 | 7.984 | 0.016 |
| İç bağlantılar | 72.2 | %6 | 4.332 | 1.668 |
| Core Web Vitals | 100 | %6 | 6.000 | 0.000 |
| Başlık hiyerarşisi | 100 | %5 | 5.000 | 0.000 |
| Tarama derinliği | 100 | %4 | 4.000 | 0.000 |
| Terim tutarlılığı | 74.4 | %4 | 2.976 | 1.024 |
| Görseller | 80.5 | %3 | 2.415 | 0.585 |

Toplam **68,273 → 68,3**; kayıp **31,727**. İçerik ve güven kaybı **28,104 puan**, yani toplam kaybın yaklaşık **%88,6'sı**. Bu matematik doğru; kategorilerin Google sıralamasını aynı ağırlıklarla belirlediği kanıtlanmış değil. Sayfa 3'te geçen 131 kişilik uzman anketi, nedensellik veya Google algoritması ağırlığı kanıtı değildir.

GEO hesabı: `13×0,25 + 15×0,20 + 62,5×0,20 + 68,3×0,15 + 100×0,10 + 80×0,10 = 46,995 → 47`.

| GEO bileşeni | Puan | Ağırlık | Kazanılan | Kayıp |
|---|---:|---:|---:|---:|
| Alıntılanabilir yapı | 13 | %25 | 3,250 | 21,750 |
| Marka | 15 | %20 | 3,000 | 17,000 |
| E-E-A-T sinyalleri | 62,5 | %20 | 12,500 | 7,500 |
| Teknik adı altındaki SEO toplamı | 68,3 | %15 | 10,245 | 4,755 |
| Şema | 100 | %10 | 10,000 | 0 |
| Platform bağlantıları | 80 | %10 | 8,000 | 2,000 |

GEO teknik bileşeni gerçek teknik alt puan 96,7 yerine SEO toplamı 68,3'ü kullanıyor. İçerik/güven etkisi böylece GEO'ya dolaylı yeniden giriyor. Bu bir model tercihi; iki skor bağımsız delil gibi sunulmamalı. GEO 47 bir ChatGPT/Gemini görünürlük yüzdesi değildir.

## 3. Örneklem bütün kataloğu temsil etmiyor

Sayfa 205'in envanterinde 4814/5000 adres `product` (%96,28); blog 16 (%0,32). Örneklemde `product` 2/10 (%20), blog 3/10 (%30). Sayfa 10'daki URL listesinde `/urun/` biçiminde yalnız **bir gerçek ürün detay URL'si** var: `/tr/urun/egzersiz-tekeri-beyaz-siyah`. Diğer ürün sınıfının mağaza sayfası olup olmadığı sınıflandırıcıdan doğrulanmalı.

Bu tür ağırlıkları aritmetik site ortalamasını güçlü biçimde etkiler. Blog sayfalarında yazar/tarih beklentisi, iletişim sayfasında ise adres/telefon beklentisi vardır. Her şablonu aynı 11 sinyalle cezalandırmak işletme önceliği değildir. 4814 ürünün sağlıklı olduğu veya sorunlu olduğu bu tek ürün üzerinden söylenemez.

Sonraki yerel tarama önerisi: sitemap'in tüm parçalarını envanter olarak çıkar; URL normalizasyonu ve mükerrerleri belirle; ürün/kategori/marka/satıcı/blog/sistem sayfalarını ayır. Her ticari kümeden stoklu-stoksuz, varyantlı-varyantsız, fiyat aralığı, satıcı ve trafik segmentleri seç. Örneklem bütçesi verilmiyorsa önce 30–50 ticari URL pilotu yapılabilir; bu sayı istatistiksel güven vaadi değildir. Şablon hata yaygınlığı ancak doğrulanan şablon kodu veya genişletilmiş tarama ile genellenir.

## 4. Bulgu bazında karar tablosu

| PDF bulgusu ve sayfa | Kanıtın anlattığı | Karar / kabul ölçütü |
|---|---|---|
| `/tr/magaza/sporcu-besinleri` `noindex, follow`, s3 | Tarama sırasında indeks engeli var | Bu URL satıcı mağazası mı ticari kategori mi? Stok/özgünlük/kanonik hedef araştırılmadan noindex kaldırılmaz. İndekslenmesi isteniyorsa final HTML+HTTP robots+canonical+sitemap birlikte doğrulanır. |
| HTTP→HTTPS yok, www yanıtsız, s11 | Probe zaman aşımına uğramış | Üç tekrar, IPv4/IPv6 ve farklı ağ karşılaştırması; 301/308 final hedefi kaydedilir. Timeout, yönlendirme olmadığı kanıtı değildir. |
| SPF/DMARC yok; DKIM bilinen seçicilerde yok, s24 | PDF'nin DNS sorguları olumsuz | Gerçek gönderen hizmet ve DKIM selector ile doğrula. DKIM bilinmeyen selector'da bulunamamış olabilir. Sipariş e-postaları/marka güveni açısından işletme sorunu; doğrudan SEO cezası diye sunulmaz. |
| İçerik 25,6; güven 56,2, s3–4 | Kural tabanlı HTML sinyalleri düşük | Gerçek ürün testi, ölçüler, satıcı güvencesi, yazar yeterliği ve güncelleme kanıtı; şablonlara göre ayrı gereksinim. |
| Blog başlıkları 97, 87, 62 karakter, s4–5 | Belirlenen uzunluk eşikleri aşılmış | Sorgu niyeti/okunabilirlik/tekrar ve GSC CTR üzerinden düzenle. Sabit 60 karaktere uymak tek başına başarı değildir. |
| OG görseli 3 sayfada aynı, s5–6 | Ana sayfa/kampanya/kupon sosyal kartı aynı logoyu kullanıyor | Sayfaya uygun özgün kart üretimi; sosyal paylaşım kalitesi önceliği. İndeksleme sorunu kadar acil değil. |
| `/urun/`, `/magaza/`, `/marka/` kökü eksik, s6–7 | URL segmentleri hub gibi yorumlanmış | Mevcut `/tr/urunler`, kategori, marka dizinleri ve navigasyon haritası incelenir. Sırf puan için tekil route kökü açılmaz. |
| İletişim sayfasına 300+ kelime/3 H2, s122 | Genel içerik eşiği iletişim sayfasına uygulanmış | İletişim görevi açık ve erişilebilir olsun; kelime doldurma yapılmaz. |
| `Wikidata User:Sportoonline` doğrulanmış profil, s186 | Kullanıcı sayfası profile listesine alınmış | Bu bir Q-entity veya bağımsız doğrulama kanıtı değildir. Gerçek kurum varlığı ve kaynak doğrulaması ayrı yapılmalı. |
| E-E-A-T otorite 100, s189–190 | Hakkımızda linki ve şema varlığı gibi site içi sinyaller geçilmiş | Harici itibar/backlink kalitesi/uzman tanınırlığı kanıtı değildir. |
| Şehir adı 'van' başlıkta, s180 | Akıllı saat yazısına yerel eşleşme atanmış | Başlıkta bağımsız Van ili yok; parçalı metin eşleşmesi şüphesi yüksek. İşletme lokasyon sonucu olarak kullanılmaz. |
| llms.txt uygun, s24–25 | Dosya biçimi kurallara uyuyor | AI'nin markayı önerdiğini veya dosyayı kullandığını göstermez. |
| `seo Coverage=1`, `geo Coverage=1`, s204 | Puan kategorileri ölçülmüş | Tüm sitenin %100 tarandığı anlamına gelmez; 10/5000 kapsamı korunmalı. |

## 5. Hız açısından PDF ne söylüyor?

Sayfa 191'de CrUX **origin** kapsamı: LCP **1359 ms**, INP **131 ms**, CLS **0,06**. Ölçüm zamanı 29.09.2026; veri dönemi 31.08–27.09.2026. Katalog bu veriye 100 verir. Aynı sayfa Lighthouse'ın bu denetime dahil olmadığını açıkça yazar.

Bu origin verileri performansın genel olarak iyi olabileceğini destekler; her ürün sayfasının, mobil checkout'un, üçüncü taraf ödeme dönüşünün veya her kullanıcı segmentinin iyi olduğu sonucunu vermez. Sayfa 13'te 51 ms TTFB tek HTTP probudur. JS dosyası sayısı 20 veya toplam kaynak sayısı 104 gibi statik sayımlar tek başına yavaşlık teşhisi değildir. Trafik ve gelir etkisi gösterilmeden genel framework yeniden yazımı önerilmemeli.

## 6. Satışa dönük uygulama tasarımı

Bu bölüm ölçülmüş satış sonucu değil, test edilecek çalışma planıdır.

**Önce ölçüm güvenilirliği:** `view_item → add_to_cart → begin_checkout → purchase` yolunda item_id, currency, value, transaction_id eşleşmesini doğrula. Ödeme dönüşünde satın alma mükerrerliği veya kaybı var mı? Sipariş veritabanıyla GA4'ün aynı dönem, saat dilimi, iptal/iade ve izin kapsamını karşılaştır. GA4 eksikliği satış yokluğu sayılmaz. Gerçek ödeme testi gerekiyorsa işlemi ayrı iş olarak planla; analiz kapsamında sipariş oluşturulmadı.

**Ticari sayfa seçimi:** GSC gösterim ve pozisyon + stok sürekliliği + brüt marj + teslimat başarısı + rekabet karşılaştırması ile ilk 10–20 ürün/kategori seçilsin. Marj bilinmiyorsa en yüksek fiyatlı ürün otomatik en iyi fırsat değildir. Birden fazla satıcı varsa satıcı güveni ve teslimat değişkenliği ayrıca değerlendirilir.

**Ürün sayfası:** Ölçü/ağırlık/malzeme, kullanım seviyesi, kutu içeriği, uyumluluk, varyant seçimi, stok, tahmini teslimat ve toplam maliyet bir arada anlaşılmalı. Egzersiz tekeri örneğinde ağırlık kapasitesi ancak üretici veya gerçek test kaynağı varsa belirtilmeli. Özgün kullanım fotoğrafı, gerçek soru-cevap ve doğrulanmış müşteri deneyimi eklenebilir. Schema'daki fiyat/stok/marka/GTIN gerçek görünen içerikle tutarlı olmalı.

**Kategori sayfası:** Fiyat/stok/amaç filtreleri kullanılabilir olsun; her filtre kombinasyonunu indekslemek yerine gerçek talebi bulunan sabit hedef sayfalar belirle. Blogdan `?search=` sonuçlarına giden linklerin ticari kategori/ürünle eşleşmesi incelensin (PDF s197,201–202). İç arama URL'leri yanlışlıkla ana organik hedef hâline getirilmesin.

**Konumlandırma hipotezi:** PDF hakkımızda başlığı çok satıcılı spor pazaryerini işaret ediyor (s195). İlk hipotez, 'her spor ürünü herkese' yerine ekipman seçimini kolaylaştıran ve satıcı/teslimat güvencesini açıklayan uzman pazar yeri. Bunun üstünlük iddiası olabilmesi için stok, satıcı hizmet seviyesi ve müşteri geri bildirimleri gerekir. Slogan değişimi tek başına farklılaşma değildir.

**GEO içerik yapısı:** Satın alma sorusuna kısa, kaynaklı cevap; kriter tablosu; gerçek kullanım yöntemi; yazar/denetleyen uzman; tarih ve değişiklik kaydı; çelişmeyen kurum/satıcı/ürün bilgisi. AI görünürlüğü için sabit Türkçe soru setiyle tarih/model/ülke/oturum koşulları kaydedilmiş manuel gözlemler gerekir. Katalogdaki hazırlık puanı gözlem yerine kullanılmaz.

## 7. Ölçülebilir 30/60/90 günlük kabul kapıları

| Dönem | Çıktı | Kabul kanıtı |
|---|---|---|
| Gün 1–7 | GA4–sipariş mutabakatı, GSC sorgu/sayfa tabanı, kategori/ürün/satıcı envanteri | Kapsam/tarih/saat dilimi belli kaynak dosyaları; bilinen eksikler ayrı |
| Gün 8–30 | Pilot ticari sayfa grubu, indeks kararı, ürün verisi ve güven eksikleri | Final HTML/headers; geçerli canonical; ürün gerçeğiyle schema eşleşmesi; önce/sonra ekran; GSC izlemi |
| Gün 31–60 | Stok/marjı uygun niş kümelerde içerik ve iç bağlantı çalışması | Hedef sorgu→sayfa eşlemesi; kaynaklı içerik; ürünlere çalışan linkler; olaylar doğru |
| Gün 61–90 | Başarılı kümeyi ölçekle; düşük yarar işlerini bırak | Marka/marka dışı organik ayrımı; sipariş ve net katkı; trafik karışımı kontrollü karşılaştırma |

KPI'lar: marka dışı ticari organik tıklama, hedef kümede gösterim/tıklama/CTR, stoklu ürün başına görüntüleme, sepete ekleme oranı, checkout tamamlama, iptal/iade sonrası net sipariş, katkı marjı. Veri yokken hedef artış yüzdesi yazılmaz. Küçük örneklemde A/B anlamlılığı iddia edilmez; önce olay doğruluğu ve belirgin kullanılabilirlik kusurları çözülür.

## 8. Claude CLI katkısı

CLI çalıştırması kullanıcı tarafından özellikle istendi. Mevcut Claude Max OAuth aboneliği varlığı metadata düzeyinde doğrulandı; secret/key yazdırılmadı. Ücretli API anahtarı veya üçüncü taraf sağlayıcı yolu seçilmedi. Yerel varsayılan `opus[1m]` kullanıldı; bütün araçlar kapalı, MCP boş, safe mode açık, dosya yazma/deploy/publish yeteneği verilmedi; süre sınırı 300 saniye. `Fable 5.1` kullanılmadı ve kullanıldığı iddia edilmez. Gerçek model ve sonuç aşağıya çalıştırma sonrasında eklenir.

Ham kanıtlar: `sportoonline-analysis-20260929/pdf/source.txt`, `source-paged.txt`, `page-002.png`, `page-205.png`, `claude-prompt.txt`, `claude-result.json`. Claude yanıtı bağımsız yorumdur; canlı veri kanıtı değildir.


### 8.1 Çalıştırma sonucu ve sınırları

CLI başarıyla bitti (`exit 0`, `is_error=false`, 1 tur). JSON'ın doğruladığı gerçek model: **`claude-opus-5-5[1m]`**, canonical model **`claude-opus-5-5`**, provider **`firstParty`**. Fable 5.1 çağrılmadı. Araç çağrısı/web araması yok. Claude'a seçilmiş PDF metni gönderildi; yanıtında ağırlıklı s1–13 ve s161–206 kapsamını belirtir. Yerel inceleme ise PDF'nin tamamının çıkarılmış metnine erişti ve ara sayfa bulgularını ayrıca kontrol etti.

CLI `costBasis: list` altında bir liste fiyatı tahmini döndürür; bu fatura veya abonelik dışı tahsilat kanıtı değildir. Abonelik kotası tüketimi olabilir. Secret, API key veya üçüncü taraf provider kullanılmadı.

Tam bağımsız değerlendirme: [Claude değerlendirmesi](SPORTOONLINE-DERIN-ANALIZ-2026-09-29-claude-gorusu.md).

### 8.2 Claude'dan gelen, PDF ile denetlenen ek değer

- **4780 `/urun/` + 34 `/magaza/` = 4814 `product`** eşitliği sınıflandırma sorunu hipotezini güçlendiriyor (s6–7,205). Gerçek PDP örneklemi bir sayfa; kategori ve marka sayfaları URL listesinde yok.
- PDF s194'te `tek-kullanim` / `tek-kullanimliklar`, `spor-outdoor` / `outdoor-kamp` gibi yakın kategori isimleri var. Otomatik birleştirme yapılmamalı; stok/kapsam/sorgu niyeti karşılaştırılmalı.
- 2024 akıllı saat başlığı 2026 raporunda mevcut. Tarihsel karşılaştırma olarak mı tutulduğu yoksa güncel rehber olarak mı sunulduğu incelenmeli; tarihi mekanik değiştirmek yetmez.
- s197/201/202 blog→arama sonucu bağlantıları, kalıcı ticari kategori hedefi tasarımı için somut giriş noktasıdır.
- Claude s176'daki Sık Sorulan Sorular başlıklarını s181'in 'FAQ yok' sonucuyla; s162 görsel ölçüleri uygun sonucunu s201 `dimensions 0/7` ile karşılaştırıp ölçüm motoru tutarsızlığı adayları buldu. Bunlar ürün sitesinden ziyade denetim motorunun ayrı doğrulama işleri olarak ele alınmalı.

### 8.3 Claude yanıtında otomatik kabul edilmeyen öneriler

Bağımsız görüş de denetlenmiştir. Aşağıdaki sert genellemeler ana önerilere aynen alınmadı:

1. 'Bu tabakalı örneklem değildir' ifadesi fazla kesin. Tabakalı örneklem orantısız seçilebilir; asıl sorun ticari tabakaların eksikliği, ürün/satıcı sınıflandırması ve site toplamı için ağırlıklandırılmamış temsiliyettir.
2. Bütün `?search=` linklerini sıfırlama zorunluluğu yok. Kullanıcıya yararlı iç arama linkleri kalabilir; kalıcı SEO hedefiyle eşleşen ticari linkler öncelikle düzeltilir.
3. Bütün eski tarihli blogları kaldırmak veya yılını değiştirmek doğru değil. Tarihsel içerik açıkça tarihsel kalabilir; güncel rehber vaat eden içerik gerçek bilgiyle güncellenir.
4. Kategori isimleri benziyor diye 301 planı hemen uygulanmaz; farklı niyet ve ürün kapsamı korunmalıdır.
5. Yönlendirmede yalnız 301 şartı gereksiz sert; doğru kalıcı 308 de kabul edilebilir. HTTPS ve host kanonikliği/rota korunması esas alınır.
6. `sameAs` içindeki sitenin kendi alan adını her durumda hata saymak kanıtlanmış değil. Asıl düzeltme gerçek kimliği temsil etmeyen kullanıcı/şikâyet liste sayfalarını ve entity anlamını doğrulamaktır.
7. 'SPF/DMARC kur' analiz çıktısıdır; gerçek gönderici altyapısı ve DNS sahipliği bilinmeden DNS yazımı yapılmadı.
8. Noindex URL'nin sitemap'te olması seçilme yöntemi nedeniyle kuvvetli adaydır; bütün örneklem adaylarının kesin sitemap kökeni canlı envanterle doğrulanmalıdır.

Bu bağımsız görüş hiçbir canlı ölçümün yerine geçirilmedi. Ana raporun canlı tenant/GA4/GSC/sipariş kanıtları önceliklidir.
