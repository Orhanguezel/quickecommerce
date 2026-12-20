# Sportoonline — Yapılacaklar (Sonraki Oturum)

> Oluşturma: 2026-05-15. Önceki oturumda tamamlananlar: Gmail SMTP, Firebase push,
> 5 günlük trafik raporu + ayrı nginx log, Geliver Türkçe il/ilçe fix + #113,
> Google Places API, admin sipariş detayı/fatura adres + isim + temiz format.

## Müşteri mağazası kontrolü — 20 Aralık 2026

- [~] [Adreslerim ve eski bağlantılar](https://github.com/Orhanguezel/quickecommerce/commit/57a078906) için yerel kabul geçti. Canlıda 20 Aralık 14.40 UTC öncesindeki 24 saatte Siparişlerim kaynaklı 16 adet `/tr/adreslerim` 404'ü görüldü. Eski adresin 308 ile Hesabım içindeki adres sekmesine gitmesi, girişten sonra aynı sekmeye dönüş, 390 ve 1440 pikselde Siparişlerim'den adres listesine geçiş, yeni adres formu ve API hatasından sonra yeniden deneme yerelde doğrulandı. Apple simgeleri, eski site haritası adı ve güncel katalogda satılabilir karşılığı bulunan eski kategori bağlantıları da test edildi. Mesajlar ve bildirimler başlıkları Türkçeleştirildi.
- [~] [WhatsApp Business simgesi](https://github.com/Orhanguezel/quickecommerce/commit/ae51483ed) için kayıtlı hat ve son bağlantı kontrolü doğrulandı. Canlı uygulama yapılandırmasında mesajlaşma kapalı ve ayrı WhatsApp kuyruk işçisi gözlenmedi. Sadece simge yayınlanacaksa kurulum yapılandırmasında `WHATSAPP_STOREFRONT_ENABLED=true` seçilir. Ayar verilmezse önceki `WHATSAPP_ENABLED` seçimi geçerlidir. Otomatik mesajlaşma ve kuyruk bu ayarla açılmaz. İki ekran boyutunda yerel düğme hedefi ve tıklanabilirliği doğrulandı. Dışarıya mesaj gönderilmedi.
- [X] Yerel üretim derlemesi, altı Bun testi ve yedi dosyada 78 PHPUnit testi (521 doğrulama) geçti. Değişen dosyalarda ESLint hatası yok. Hesap formunda önceden bulunan bir uyarı ve genel taramada 73 hata, 28 uyarı var. Canlı ana sayfanın 52 iç yolundan 51'i HTTP 200, Siparişlerim oturumsuz istekte girişe 307 döndürdü.
- [ ] Yayın onayından sonra etkin sürüm ve mağaza yapılandırması doğrulanacak. Canlı hesap, mobil menü ve WhatsApp bağlantısı yeniden kontrol edilecek. Eski `/tr/image/cache/catalog/` istekleri için doğrulanmış medya eşlemesi ve katalogda karşılığı olmayan eski yollar ayrıca incelenecek. Taranan 52 sayfada bu eski görsel yollarına bağlantı görülmedi.

## Yönetim paneli

- [X] 2026-12-07 — Sol menü kaydırma çubuğu Chrome'da 2 pikselden 14 piksele çıkarıldı. Koyu mavi kanal ve açık mavi tutamaç canlı panelde göründü ve fareyle tutup yukarı çekme doğrulandı. Hikâye #3 geri okundu. [PR #70](https://github.com/Orhanguezel/quickecommerce/pull/70).

## Asistan bağlantıları

- [~] 2026-12-07 — Engin Eser'in ücretsiz ChatGPT oturumundan 19.42 civarında Sportoonline'a MCP çağrısı gelmedi. ChatGPT ve Claude istemci kaydı ile OAuth onay yönlendirmesi canlıda geçti. Panel rehberine plan koşulları ve Claude bağlantı adımları eklendi. Engin'in yeni sağlayıcı bağlantısında OAuth onayı ve ilk gerçek sohbet çağrısı bekleniyor. Hikâye #4 geri okundu. [PR #71](https://github.com/Orhanguezel/quickecommerce/pull/71).

- [X] 2026-12-07 — Sportoonline Büyüme Günlüğü canlıda. Görevler, Hikâye ve bağlı görev sonuçları masaüstü ile mobil panelde doğrulandı. Hedefli Laravel migration'ı 46. grupta uygulandı. Engin Eser'e özel Yazılımcı notu aracı sunucuda hazır. Genel MCP yazma kapalı ve Engin'in mevcut 16 okuma kapsamı etkin. Yeni yazma kapsamının ChatGPT OAuth onayı bekleniyor. Canlı Hikâye #1 geri okundu. [PR #69](https://github.com/Orhanguezel/quickecommerce/pull/69).

- [X] 2026-12-07 — Panelde 16 işlem alanını ve bağlantı bazındaki okuma durumunu gösteren yetki matrisi canlıda. Yazma kapalı. Gelecekte her yazma işlemi kendi aracı olarak kaydedilir ve mevcut panel yetkisi, mağaza sınırı ve OAuth onayıyla çalışır. Beş MCP testi, 1440 ve 390 piksel tarayıcı kontrolleri, canlı OAuth şeması ve Engin Eser'in 16 okuma kapsamı doğrulandı. [PR #68](https://github.com/Orhanguezel/quickecommerce/pull/68).

- [X] 2026-12-03 — Paneldeki ChatGPT kurulum rehberine beş adım, dört referans görseli, Sportoonline form değerleri ve 10 KB altı PNG simgesi eklendi. Görseller yetkili rehber yanıtında sunuluyor. Masaüstü ve 390 px mobil panelde görseller, sunucu adresini kopyalama ve simge indirme doğrulandı. [PR #67](https://github.com/Orhanguezel/quickecommerce/pull/67).

- [X] 2026-12-03 — ChatGPT ve Claude kurulum rehberi yönetici paneline taşındı. Eski halka açık adres panele yönleniyor ve ekran görüntüsü yalnız yetkili rehber yanıtında bulunuyor. Bağlantı kartındaki 16 okuma kapsamı onay kutularıyla düzenlenebiliyor. Kaldırılan kapsam hemen kapanıyor ve ilk kez eklenen kapsam bağlantı sahibinin OAuth onayını bekliyor. 49 PHPUnit testi geçti ve mevcut canlı MCP bağlantısı doğrulandı. [PR #66](https://github.com/Orhanguezel/quickecommerce/pull/66).

- [X] 2026-12-03 — Yönetici MCP bağlantı onayı 3 kapsamdan 16 okuma kapsamına genişletildi. Canlı şemada 55 yeni yönetim sorgusu ve her iki etkin yöneticinin kapsam uygunluğu doğrulandı. Önceki bağlantılar genişletilmiş kapsam için yeniden onay verir. [PR #65](https://github.com/Orhanguezel/quickecommerce/pull/65).

- [X] 2026-12-03 — Laravel/PHP MCP sunucusu, ChatGPT ve Claude OAuth kayıt/onay akışı, mağaza kapsamlı ürün, stok ve sipariş özeti araçları ve panelde bağlantı testi/iptali canlıya alındı. Herkese açık Türkçe rehber yayımlandı. İki sağlayıcı için canlı istemci kaydı ve onay sayfasına yönlendirme, ana uygulamadaki üç veri sorgusu ve yerel OAuth uçtan uca testi doğrulandı. [PR #64](https://github.com/Orhanguezel/quickecommerce/pull/64).

## Terk edilen sepetler

- [X] 2026-12-03 — Mağazadan çıkışta gösterilen %5 teklif kaldırıldı ve ortak AYRILMA5 kodu ödeme adımında kapatıldı. Üçüncü geri kazanım e-postası, uygun müşteriye 7 gün geçerli ve tek kullanımlık %5 kodu sunuyor. Panelde sipariş numarası, ödeme durumu ve detay bağlantısı görünüyor. Önceki 152 geri kazanım işaretinin 44'ü ödenmiş ve geçerli bir siparişle doğrulandı. Mağaza ve panel sürümleri canlıda, masaüstü ve 390 px mobil tarayıcı kontrolleri geçti. 52 PHPUnit testi geçti. Son kontrolde gönderime uygun sepet bulunmadı. [PR #56](https://github.com/Orhanguezel/quickecommerce/pull/56).

## WhatsApp yapay zekâ asistanı

- [X] 2026-12-03 — Ürün araması doğrulanmış ürün verisini sağlıyor ve WhatsApp mesajını OpenAI yazıyor. “Beni admine bağlama” ifadesi temsilci isteği olarak işlenmiyor. Önceki yanlış aktarım kaydı ürünü tekrar aramayı engellemiyor. Ekrandaki cümle canlı modelde Mecitefendi Biberiye Şampuanı bağlantısını döndürdü. [PR #61](https://github.com/Orhanguezel/quickecommerce/pull/61).

- [X] 2026-12-03 — “Tekrar bakar mısın?” gibi devam mesajları aynı sohbetin son ürün sorusunu yeniden arıyor. Katalog öncesi ürün soruları da kullanılabiliyor. Otomatik destek yanıtı ürün aramasını durdurmuyor, temsilci isteği ve personelin devralması geçerli. Ekrandaki canlı konuşma kaydıyla yapılan kontrolde Mecitefendi Biberiye Şampuanı bağlantısı döndü. 49 PHPUnit testi geçti. [PR #60](https://github.com/Orhanguezel/quickecommerce/pull/60).

- [X] 2026-12-03 — WhatsApp asistanı canlı mağaza aramasıyla satıştaki ürünleri, doğrudan ürün bağlantılarını ve sorulduğunda katalog fiyatını model çağrısı yapmadan gönderiyor. Aynı konuşmadaki kısa devam sorusu stoğu yeniden kontrol ediyor. Canlı biberiye şampuanı sorgusu ürünü ve 249,00 TL katalog fiyatını buldu. Ürün bağlantısı HTTP 200 ve 48 PHPUnit testi başarılı. [PR #59](https://github.com/Orhanguezel/quickecommerce/pull/59).

- [X] 2026-12-03 — Otomatik WhatsApp yanıtlarından tekrar eden temsilci bağlantısı kaldırıldı. Asistan başlığı ve mesaj içindeki satır sonları düzeltildi. Temsilci isteğinde destek bağlantısı çalışıyor. Meta gönderim isteği örneği ve 45 PHPUnit testi geçti. Canlı WhatsApp bağlantısı ve yanıt işçileri doğrulandı. [PR #58](https://github.com/Orhanguezel/quickecommerce/pull/58).

- [X] 2026-12-03 — WhatsApp Business başlığı otomatik yanıt durumunu gösteriyor. Yapay Zekâ sekmesinde ortak model, yanıt ayarları, talimatlar ve destek hattı görünüyor. Düzenleme bağlantıları Sohbet Merkezi’nin ilgili sekmelerini açıyor. Canlı ayarlar OpenAI ve `gpt-6-luna` olarak doğrulandı. Masaüstü ve 390 px mobil tarayıcı kontrolleri ile yetki kontrolü geçti. [PR #57](https://github.com/Orhanguezel/quickecommerce/pull/57).

- [X] 2026-12-03 — Kayıtlı WhatsApp Business hattında yeni yazılı müşteri mesajları için mağaza asistanı açıldı. Asistan mevcut talimatları, 10 aktif bilgi bankası kaydını ve ilgili WhatsApp konuşmasını kullanır. Temsilciye aktarım ve personel önceliği doğrulandı. Canlı OpenAI yanıtı ile 45 PHPUnit testi geçti. Son kontrolde etkinleştirmeden sonra yeni canlı müşteri mesajı yoktu. [PR #55](https://github.com/Orhanguezel/quickecommerce/pull/55).

## Ana sayfa WhatsApp Business düğmesi

- [X] 2026-12-03 — Ana sayfanın sağ altına, kayıtlı WhatsApp Business hattı +90 232 332 06 90’ı açan düğme eklendi. Masaüstü ve 390 px mobil tarayıcıda bağlantı ile çerez ve kupon çubuğu boşlukları doğrulandı. [PR #54](https://github.com/Orhanguezel/quickecommerce/pull/54).

## Sohbet Merkezi ve WhatsApp desteği

- [X] 2026-12-03 — 48 yapay zekâ konuşması ve 208 mesaj incelendi. Sohbet Merkezi konuşma, arama, filtre ve mobil detay ekranıyla canlıya alındı. Mağaza sohbeti +90 555 090 70 70 numarasını WhatsApp’ta açıyor. Asistan üzerinden açılan #55 test talebinin Meta onaylı yönetici bildirimi, teslimat webhook’u ile doğrulandı. [PR #53](https://github.com/Orhanguezel/quickecommerce/pull/53).

## Yapay zekâ sohbeti ve kullanım raporu

- [X] 2026-12-03 — Sunplex’in OpenAI anahtarı Sportoonline’da şifreli kaydedildi. Mağaza sohbeti GPT‑6 Luna’ya bağlandı ve canlı sohbet yanıtı doğrulandı. Kullanım raporu Türkiye saatiyle günlük ve aylık çağrıları, tokenleri ve tahmini USD maliyetini ilk kayıt tarihinden itibaren gösterir. [PR #52](https://github.com/Orhanguezel/quickecommerce/pull/52).

## Müşteri hesabı ve sipariş merkezi

- [X] 2026-12-02 — Minimum çek eşiği 5.000 kullanılabilir puana (50 TL) çıkarıldı. Hesap, koşullar sayfası ve değerlendirme e-postası aynı sadakat ayarlarını kullanıyor. Ana sayfadaki eski kampanya rakamları ve Türkçe/İngilizce üst şerit metinleri güncellendi. 4.999 puan reddedildi, 5.000 puanın 50 TL çeke dönüştüğü izole PHPUnit testinde doğrulandı. [PR #50](https://github.com/Orhanguezel/quickecommerce/pull/50).

- [X] 2026-12-02 — Değerlendirmelerim, Puanlarım ve Puan Programı Koşulları güncellendi. 1.000 puan 10 TL indirim çeki karşılığıdır. Kupon veya sepet kampanyası uygulanan siparişler alışveriş ve değerlendirme puanı kazandırmaz. Puan çeki için mevcut kampanya/kupon birleştirme kontrolü doğrulandı. Kampanya API’si ve koşullar sayfası canlıda doğrulandı. PHPUnit 43 test geçti. [PR #49](https://github.com/Orhanguezel/quickecommerce/pull/49).

- [X] 2026-12-02 — Mevcut üst menüye paket ikonlu Siparişlerim bağlantısı eklendi. Arama geçmişi satır görünümünde, tekil silme ve klavye seçimiyle çalışıyor. Canlı mağaza ve 390 px mobil giriş yönlendirmesi doğrulandı. [PR #48](https://github.com/Orhanguezel/quickecommerce/pull/48).

- [X] 2026-12-02 — Siparişlerim ve Sipariş Detayı masaüstü ve mobil düzenleriyle canlıda. Sipariş arama, filtreleme, yeniden satın alma, ürün desteği, kargo, iade, hediye makbuzu, fatura, ürün ve satıcı değerlendirmesi hesapta. WhatsApp bağlantısı oturumdan sonra ilgili siparişin yorum bölümünü açıyor. Örnek bağlantı HTTP 200 ve oturumsuz sipariş API’si HTTP 401. PHPUnit 39 test geçti. [PR #47](https://github.com/Orhanguezel/quickecommerce/pull/47).
- [~] Değerlendirme düğmeli teslimat şablonunun Meta başvurusu ve pilot teslimat doğrulaması bekliyor. [PR #46](https://github.com/Orhanguezel/quickecommerce/pull/46).

## WhatsApp Business müşteri bildirimleri — 2026-11-08

- [X] 2026-12-03 — Sportoonline WhatsApp işletme profilinin fotoğrafı sitedeki güncel yeşil “S” favicon’uyla değiştirildi. Meta profil kaydı ve WhatsApp’ın herkese açık paylaşım bağlantısı aynı yeni 640 × 640 görseli döndürdü. [PR #63](https://github.com/Orhanguezel/quickecommerce/pull/63).

- [X] 2026-12-03 — Beş görselli WhatsApp sipariş şablonunun başlığı Sportoonline sitesinin güncel logosu ve favicon’uyla değiştirildi. Canlı görsel, masaüstü ve 390 px mobil panel önizlemesi, Meta onay durumları ve 45 WhatsApp testi doğrulandı. [PR #63](https://github.com/Orhanguezel/quickecommerce/pull/63).

- [X] 2026-12-03 — Ödeme onayı canlıda Meta’nın onaylı Türkçe Utility şablonuna (`sportoonline_payment_confirmed_v2`) bağlandı. Paneldeki “Ödeme onayı · Onaylı” durumu ve örnek siparişin pilot önizlemesi doğrulandı. 45 WhatsApp testi ve 225 doğrulama geçti. [PR #62](https://github.com/Orhanguezel/quickecommerce/pull/62).

- [X] 2026-12-02 — Kapıda ödeme, kargo, teslimat, iptal ve iade bildirimleri Meta’daki beş onaylı Türkçe şablona uyarlandı. Başlık görseli ve eski sipariş bağlantısı canlıda açıldı. Meta eşitlemesi, beş pilot önizlemesi ve 45 PHPUnit testi geçti. [PR #51](https://github.com/Orhanguezel/quickecommerce/pull/51).
- [~] Gerçek pilot teslimatı ve otomatik olay seçimi bekliyor. Ödeme onayı ile destek takibi için Meta şablonları eksik.

- [X] 2026-12-02 — Teslimat mesajının değerlendirme sayfası ve Şablonlar sekmesindeki Meta düğme ayarları canlıda. Örnek sayfa HTTP 200, mobil giriş bağlantısı siparişe dönüş adresini koruyor. WhatsApp gönderim bileşenleri taklit edilen Meta API ile doğrulandı. [PR #46](https://github.com/Orhanguezel/quickecommerce/pull/46).
- [~] Değerlendirme düğmeli teslimat şablonu için [örnek bağlantı](https://sportoonline.com/tr/degerlendir/ornek) hazır. Meta başvurusu, eşitleme ve pilot teslimat doğrulaması bekliyor. [PR #46](https://github.com/Orhanguezel/quickecommerce/pull/46).

- [X] 2026-12-02 — Ayarlar ve Şablonlar canlıda doğrulandı. Canlı API 7 taslak, 1 Meta onaylı şablon ve 1 kayıtlı pilot alıcı döndürdü. Ödeme onayı için gerçek şablon metniyle pilot önizleme üretildi. [PR #45](https://github.com/Orhanguezel/quickecommerce/pull/45).

- [X] 2026-12-02 — OSGB Kokpit örneğiyle Sportoonline WhatsApp gelen kutusu konuşma bazlı yenilendi ve canlıya alındı. Canlı API 2 konuşma ve 13 mesaj döndürdü. Arama, okunmamış filtreleri, dosya açıklaması ve 24 saatlik yanıt akışı masaüstü ve mobilde örnek verilerle doğrulandı. [PR #44](https://github.com/Orhanguezel/quickecommerce/pull/44).
- [~] Kapalı pencerede destek şablonunun canlı gönderimi için Meta onayı ve eşitleme gerekiyor. [PR #44](https://github.com/Orhanguezel/quickecommerce/pull/44).

- [X] WhatsApp paneline yeşil vurgu, açık ve koyu sohbet renkleri ve mesaj yönüne göre ayrışan balonlar eklendi. Canlı masaüstü ve mobil doğrulandı. [PR #42](https://github.com/Orhanguezel/quickecommerce/pull/42).

- [X] WhatsApp paneli Sportoonline temasıyla Mesajlar, Şablonlar, Ayarlar ve Kullanım Rehberi sekmelerine ayrıldı. Şablon taslakları sabit değişkenlerle düzenlenip kaydediliyor. [PR #41](https://github.com/Orhanguezel/quickecommerce/pull/41).

- [X] WhatsApp yönetim sayfasına gelen/gönderilen filtreleri, konuşma geçmişi ve manuel yanıt eklendi. Canlı panelde masaüstü ve 390 px mobil doğrulandı. [PR #40](https://github.com/Orhanguezel/quickecommerce/pull/40).

- [X] WhatsApp webhook gönderen numaraları ülke koduyla doğrulanıyor. Almanya ve Türkiye testleri geçti. Yeni Almanya test mesajı canlıda Mesajlar kaydına işlendi. [PR #39](https://github.com/Orhanguezel/quickecommerce/pull/39).

- [X] Yönetici erişim düzeltmesi: Engin Eser (ID 1, Super Admin) için eksik WhatsApp izinleri `whatsapp:grant 1` ile verildi. Canlı API önce 403, sonra 200; Engin oturumuyla hesap formu görünür, yetki hatası yok, konsol 0 error. Geçici doğrulama tokenı iptal edildi. Salt okunur hesabın izinleri değiştirilmedi.

- [X] Kullanıcı düzeltmesi: rehber ayrı `/admin/system-management/whatsapp/rehber` sayfasına taşındı. Yönetim / Kullanım Rehberi sekmeleri, karşılıklı geçiş, doğrudan yenileme ve 390px mobil görünüm canlıda doğrulandı. Yönetim sayfasında rehber/uzun kurulum listesi yok. PR #35.

- [X] Panel içi yönetici rehberi canlı: yedi açılır bölüm, altı şablon taslağı, Meta/panel iş ayrımı, pilot ve sorun giderme. Yetkili oturum, açılır bölüm ve 390px mobil kontrolü geçti. PR: https://github.com/Orhanguezel/quickecommerce/pull/35

- [X] OSGB mimarisi referansıyla ayrı numara/WABA için Laravel ve Next.js uygulaması eklendi.
- [X] 29 hedefli test / 81 doğrulama, izole MySQL eşzamanlılık testi ve iki frontend build geçti.
- [X] Canlı sürüm farklarını koruyan entegrasyon patch'i ve yayın/geri dönüş talimatı hazırlandı.
- [X] Canlı WhatsApp migration, backend/API, iki PM2 worker ve scheduler kuruldu; panel aktivasyonu için seçilen yönetici yetkilendirildi.
- [X] Canlı panelde Sistem Araçları → WhatsApp Business, gerçek yetkili oturum, boş form engeli ve 390px mobil kontrolü geçti.
- [~] [Ayrıntılı checklist](docs/WHATSAPP-BUSINESS-ENTEGRASYON-CHECKLIST.md) ve [uygulama kanıtları](docs/WHATSAPP-UYGULAMA-VE-YAYIN.md).
- [ ] Yeni numara henüz alınmadı: Meta bağlantısı/şablon onayı, pilot alıcı ve gerçek teslim kabulü bekliyor.
- [ ] Genel müşteri lint ve genel PHPUnit mevcut hataları ayrı kayıtta; tamamı geçti denmedi.
- Uygulama PR: https://github.com/Orhanguezel/quickecommerce/pull/34 (araştırma PR: https://github.com/Orhanguezel/quickecommerce/pull/33).

## 🆕 Satış Büyütme + Ana Sayfa Vitrini — UYGULAMA ÇEKLİSTİ (2026-08-13)

### A. “Öne Çıkan Ürünler” gerçek Sportoonline vitrini

- [X] Canlı bölüm denetlendi: spor ürünü yerine 3 GZL Teknoloji hizmeti gösterdiği tespit edildi.
- [X] Satıcıların `is_featured` tercihi ile ana sayfa vitrini birbirinden ayrıldı.
- [X] Ürünlere tekil ve sıralı `homepage_featured_rank` alanı eklendi.
- [X] `/featured-products` yalnız ana sayfa için sıralanmış vitrin ürünlerini döndürecek şekilde düzeltildi.
- [X] `commerce:curate-homepage-featured` komutu eklendi; 6–20 ürün ve manuel sıra destekleniyor.
- [X] Kalite kapısı eklendi: onaylı ürün, aktif satıcı, geçerli fiyat, stok, görsel, en az 180 karakter açıklama.
- [X] Tedarikçi ürünlerinde son stok senkronu 36 saatten eskiyse vitrine alma engellendi.
- [X] Admin ticari hazırlık ekranına ana sayfa vitrin ürün sayısı eklendi.
- [X] 10 spor odaklı ürün canlıya sıralı alındı; mobil/masaüstü render ve ürün çeşitliliği görsel QA ile doğrulandı.
- [ ] Vitrin ürünleri için haftalık CTR → sepete ekleme → satış raporu ve düşük performanslı ürün rotasyonu.

### B. Ölçüm ve dönüşüm doğruluğu

- [X] İlk canlı baz ölçüm alındı: 30 günde 1.114 ziyaretçi, 86 sepete ekleme, 42 checkout, 9 ödeme, 7 net satış.
- [X] Stok doğrulama ve yapay zekâ ödeme cevapları düzeltildi.
- [X] Yeni ödeme eventlerinde sipariş bazlı `dedupe_key` altyapısı eklendi.
- [ ] Geçmiş mükerrer `payment_success` kayıtlarını rapordan tekilleştir.
- [ ] Dahili Sportoonline referrer’larını edinim kanalından çıkar; first/last-touch alanlarını ayrı raporla.
- [ ] Iyzico ↔ sipariş ↔ funnel günlük otomatik mutabakat alarmı.
- [ ] Checkout terk nedenleri: stok, form validasyonu, Iyzico red/3DS, kullanıcı çıkışı şeklinde ölçülsün.

### C. Arama ve ürün bulunabilirliği

- [X] Sıfır sonuç baz ölçümü alındı: 153 aramanın 75’i (`%49`) sonuçsuz.
- [ ] Türkçe `I/İ/ı/i`, aksan ve boşluk normalizasyonu.
- [ ] Yazım toleransı, marka/SKU/kategori ve eş anlamlı arama.
- [ ] “Sonuç yok” ekranında yakın ürün ve kategori önerileri.
- [ ] Günlük sıfır-sonuç kuyruğu; tekrar eden sorgularda admin alarmı.
- [ ] Hedef: sıfır sonuç oranı `%15` altı, aramadan ürün tıklaması `%25+`.

### D. Katalog kalite kapısı

- [X] Baz ölçüm: 4.541 kısa açıklama, 12.838 eksik meta açıklama, 12.892 eksik marka, 290 mükerrer ad grubu.
- [X] `catalog_quality_score`, hero katalog ve reklam uygunluk altyapısı eklendi.
- [ ] İlk 500–1.000 satılabilir çekirdek ürünü seç ve yalnız bunları reklam/feed büyümesine aç.
- [ ] Öncelikli çekirdek ürünlerde marka, meta, özgün açıklama, yerel görsel, teslimat ve iade alanlarını tamamla.
- [ ] 64 görselsiz ve 238 uzak görselli ürünü düzelt veya satıştan kaldır.
- [ ] İlk hedef: 50 doğrulanmış alışveriş yorumu.

### E. Stok ve tedarikçi güvenilirliği

- [X] Eski kök JSON yerine en güncel tedarikçi çıktısını kullanan sync düzeltildi.
- [X] 3.734 stok sapması canlıda düzeltildi.
- [ ] Protein7, Compex, ProteinAVM ve Eprotein ana cron hatalarını kapat.
- [ ] Dropick ve Speedwa bayat verisini yenile veya mağazaları geçici satıştan kaldır.
- [ ] Ana cron başarısızlığını gün içi başarılı stok koşularının maskelemesini engelle.
- [ ] Kritik kaynak boş çıktı verdiğinde vitrin/feed/satış otomatik karantinaya alınsın.

### F. Terk edilmiş sepet ve güven

- [X] Baz ölçüm: 81 terk edilmiş sepet, 15 hatırlatma, 8 geri kazanım.
- [ ] İzinli müşterilerde hatırlatma kapsaması `%70+` seviyesine çıkarılsın.
- [ ] 1 saat / 24 saat akışı; stok ve ödeme hatasına özel mesajlar.
- [ ] Ürün ve checkout’ta teslimat tarihi, iade güvencesi ve doğrulanmış satıcı bilgisi güçlendirilsin.

### G. Güvenli release düzeni

- [ ] Yerel 82 değiştirilmiş + 32 yeni dosyayı görev bazlı temiz branch/commit’lere ayır.
- [ ] Canlı 109 değiştirilmiş + 35 yeni dosyayı denetle; kaynak dışı değişiklikleri release manifestine bağla.
- [ ] Tekrarlanabilir build artifact, release etiketi, health check ve otomatik rollback kur.
- [ ] Canlı sunucuda doğrudan dosya düzenleme yerine kontrollü deploy zorunlu olsun.

## 🆕 Search Console Coverage + ürün SEO kalite kapısı — KOD TAMAM / CANLI BEKLİYOR (2026-07-27)

- [X] Coverage ZIP analiz edildi: 3.157 indekslenmeyen URL; 2.058 crawl-not-indexed,
  664 adet 404, 363 canonical alternatif.
- [X] Kritik sitemap hatası bulundu: 10.458 public üründen yalnız ilk 100’ü
  sitemap’e giriyordu (`per_page` backend’de 100 cap).
- [X] Hafif `/api/v1/sitemap/products` endpoint’i + tam ürün sitemap kaynağı eklendi.
- [X] Çevirisiz `/en/urun/...` kopyaları sitemap’ten çıkarıldı ve Türkçe
  canonical’a kalıcı redirect eklendi.
- [X] Sahte günlük `lastmod` kaldırıldı; gerçek `updated_at` kullanılıyor.
- [X] 79 canlı slug/ad uyuşmazlığı dry-run ile bulundu.
- [X] `product_slug_redirects` migration’ı + redirect korumalı slug düzeltmesi eklendi.
- [X] `scrapers:validate-products` ve import kalite kapısı eklendi.
- [X] `products:seo-audit` CSV rapor komutu eklendi.
- [X] `scrapers/health.sh` eski kök JSON yerine kök + `data/source-products`
  içindeki en yeni çıktıyı raporlayacak şekilde düzeltildi.
- [X] Scraper SEO checklist:
  [`docs/SCRAPER_PRODUCT_SEO_CHECKLIST.md`](docs/SCRAPER_PRODUCT_SEO_CHECKLIST.md)
- [X] Denetim raporu:
  [`docs/reports/SEO_COVERAGE_AUDIT_2026-07-27.md`](docs/reports/SEO_COVERAGE_AUDIT_2026-07-27.md)
- [ ] Migration + backend/frontend deploy.
- [ ] Canlı `products:seo-audit` tam CSV üretimi.
- [ ] Redirect korumalı 79 slug düzeltmesini uygula.
- [ ] Search Console’dan 664 adet 404 için URL örnek CSV’sini ayrıca indir ve
  geçmiş alias’ları redirect tablosuna ekle.
- [ ] EYB/Ceysport/Speedwa/Provitanya açıklama + görsel backfill.
- [ ] Sitemap’i Search Console’a yeniden gönder; 7/28 gün doğrulama.

## 🆕 Search backend dinamik + yeni taxonomy attributes — ÇEKLİST (2026-05-25)

> 2026-05-25/26 oturumunda yapılanlar + bekleyenler.

### 1. Search dinamik backend ✅ TAMAMLANDI (2026-05-26)

**Migration:** `2026_05_25_120000_create_search_logs_table` — id, term (indexed), user_id, locale, results_count, clicked_product_id, ip_hash (sha256+salt KVKK), created_at + composite index (created_at, term).

**Model:** [`App\Models\SearchLog`](backend-laravel/app/Models/SearchLog.php)

**Endpoints ([SearchController](backend-laravel/app/Http/Controllers/Api/V1/SearchController.php)):**
- ✅ `GET /api/v1/search/popular?limit=10` — son 7 gün, `Cache::remember` 1 saat TTL
- ✅ `POST /api/v1/search/track` — KVKK uyumlu (ip hash sha256+APP_KEY)
- ✅ `GET /api/v1/search/suggest?q={term}&limit=10` — products (publiclySellable, order_count desc) + categories (Diğer Arşiv hariç) + brands (ProductBrand: brand_name as name)

**Frontend ([SearchBar](customer-web-nextjs/src/components/layout/search-bar.tsx)):**
- ✅ Type-ahead autocomplete: debounce 250ms, min 2 karakter, useQuery
- ✅ Popüler aramalar: `/search/popular` dinamik (fallback statik 6 terim)
- ✅ Submit'te `/search/track` POST (sessiz fail)
- ✅ Dropdown: Öneriler (kategori/marka/ürün) üstte → Popüler aramalar → Trend ürünler

**Bekleyen:**
- [X] ✅ `clicked_product_id` tracking — suggest ürün linkine onClick → `/search/track` POST (2026-05-26)
- [X] ✅ Autocomplete highlight matched chars — `highlightMatch()` fonksiyonu, eşleşen karakter bold + primary renk (2026-05-26)
- [ ] **Admin panel: SearchLog modülü** — detaylı brief:
  - Yeni admin panel route `/admin/search-analytics` + sidebar entry (Settings veya Reports altında)
  - Tablo 1: **Top aranan terimler (son 7/30 gün)** — term, count, avg_results, conversion_rate (`COUNT(clicked_product_id) / COUNT(*)`)
  - Tablo 2: **"0 sonuç" aramalar** — `WHERE results_count = 0 GROUP BY term ORDER BY count DESC` → eksik ürün/kategori sinyali
  - Tablo 3: **Conversion funnel** — term → suggest tıklama → ürün satın alma (Order tablosu join)
  - Filter: tarih aralığı, locale (tr/en), user_id (üye/misafir)
  - Backend endpoint: `GET /api/v1/admin/search-logs?period=7d&zero_results=true&page=N`
  - Adminmiddleware (sanctum + role check)
  - i18n keys: nav.search_analytics, vs.
  - Tahmin: 1-2 saat iş

### 2a. Ağırlık/Hacim filter ✅ TAMAMLANDI (2026-05-26)

Sporcu besinleri ve ml/gr içerikli ürünler için weight filter — scraper update GEREKMEZ (ürün adından regex extract).

- Migration: `products.extracted_weight_gr` (UNSIGNED INT NULL + index)
- Backfill: 2985 ürün (regex pattern `(\d+([.,]\d+)?)\s*(kg|gr|ml|lt|l|g)` → gram normalize)
- Backend: `weight_min`, `weight_max` params (`products.extracted_weight_gr` WHERE BETWEEN)
- Frontend: FilterSidebar "Ağırlık / Hacim" radio bölümü (5 hazır aralık)
- Aktif chip: "1kg - 2kg" formatlı, x ile temizle
- **Test:** weight_min=1000&weight_max=1999 → 177 ürün canlı

**Backfill dağılımı:**
- <500gr: 1719 (energy gel, kremalar)
- 500-999gr: 492
- 1-2kg: 271
- 2-3kg: 168
- 3kg+: 335

### 2b. Yeni taxonomy attributes (Cinsiyet/Beden/Renk/Aktivite) — Bekleyen

**Yapılacaklar:**
- [ ] **Migration:** `product_variants` tablosuna kolon ekle veya `product_attributes` separate table
  - `gender` ENUM('male', 'female', 'unisex', null)
  - `size` VARCHAR (XS, S, M, L, XL veya 38, 40, 42)
  - `color` VARCHAR + `color_hex` (swatch için)
  - `activity` SET('running', 'fitness', 'football', 'outdoor', 'yoga', null) — veya ProductCategory tag pattern
- [ ] **Backend filter:** `products()` method'una yeni filter parametreleri:
  - `gender=male`, `size[]=M&size[]=L`, `color[]=red&color[]=blue`, `activity[]=running`
- [ ] **Scraper güncelleme:** Mevcut scraper'lar (Maraton, Provitanya, Compex, vs.) ürün varyantlarından gender/size/color çekmiyor → her scraper'a attribute extraction eklenmeli (Shopify/Ideasoft/OpenCart JSON-LD'de bu bilgi var ama parse edilmiyor)
- [ ] **Frontend FilterSidebar:** 4 yeni bölüm:
  - Cinsiyet (radio: Kadın/Erkek/Unisex)
  - Beden (checkbox grid)
  - Renk (color swatch dots)
  - Aktivite (multi-select)
- [ ] **Migration veri backfill:** Mevcut ~12.000 ürünün attribute'larını doldurma (manuel/script — büyük iş)

**Faz:** Faz 2 (taxonomi restruktur). Migration + scraper update + backfill = 1-2 hafta iş.

## 🆕 Header topbar non-sticky + wrapper kontrol — ÇEKLİST (2026-05-25)

> Bugün topbar'dan tekrar eden linkler (Tüm Ürünler, Kuponlar) kaldırıldı, Blog linki eklendi. Sıradaki iş: topbar'ı scroll edince gizle (non-sticky).

**Mevcut durum:** [header-variant-1.tsx:200-240](customer-web-nextjs/src/components/layout/header-variant-1.tsx#L200-L240) topbar `<div className="hidden lg:block">` sticky bir parent altında. Scroll'da hep görünüyor.

**Yapılacaklar:**
- [ ] Topbar'ı scroll Y > 50px olduğunda `translate-y-[-100%]` ile gizle (smooth transition)
- [ ] Geri çıkarken (scroll up) tekrar göster
- [ ] State management: `useScrollDirection()` custom hook veya basit `useEffect` + scroll listener
- [ ] **DİKKAT:** Topbar gizlendiğinde altındaki ana header'ın sticky pozisyonu / üstten boşluk kayıyor — content jump olabilir.
- [ ] **Wrapper kontrolü gerekli sayfalar:**
  - `/tr` ana sayfa
  - `/tr/kategori/[slug]` kategori
  - `/tr/urun/[slug]` ürün detay (sticky add-to-cart bar var)
  - `/tr/magaza/[slug]` mağaza
  - `/tr/sepet`, `/tr/odeme` checkout flow (form scroll davranışı kritik)
  - `/tr/hesabim` + alt sayfaları (sidebar layout)
  - `/tr/destek`, `/tr/blog`, `/tr/hakkimizda` (basit içerik)
- [ ] **Layout file:** [src/app/[locale]/layout.tsx](customer-web-nextjs/src/app/[locale]/layout.tsx) — ana header + body padding-top değeri
- [ ] Mobil: topbar zaten gizli (`hidden lg:block`), sadece masaüstü etkilenir
- [ ] Test: her sayfa için top scroll davranışı + back-to-top button konumu

**Faz:** Faz 3 UX iyileştirme

## 🆕 Arama çubuğu Trendyol tarzı dropdown — REFERANS GÖRSEL (2026-05-25)

> Kullanıcı Trendyol arama UI screenshot'unu paylaştı (focus alınca açılan dropdown). Aşağıdaki PLANLAMA bölümüyle birlikte uygulanacak — bu sadece görsel referans + spesifik elementler.

**Trendyol pattern (referans):**
- **Input genişliği:** Sayfanın 60-70%'i, ortalanmış, turuncu border on focus (bizde primary yeşil olacak)
- **Dropdown:** Input'tan AŞAĞIYA doğru açılır, input'tan biraz daha geniş (taşar), shadow + rounded
- **Boş input + focus = dropdown direkt açılır** (sadece type-ahead değil, **passive discovery**)
- **Bölüm 1: "Popüler Aramalar"** — yatay sarılı **pill/chip butonlar** (rounded-full border, hover'da arka plan değişir). Trendyol'da 10 chip görünüyor (weste, hemd, modest, dilvin kleid, vb.).
- **Bölüm 2: "Popüler Ürünler"** — başlığın yanında sağ üstte **"Tümünü göster →"** linki (primary renkte). Altta yatay scroll'lu ürün kartları:
  - Sol: 80x80 thumbnail
  - Sağ: ürün adı (2 satır truncate), fiyat (primary renkte bold)
  - Opsiyonel: kampanya rozeti (örn. "Tiefstpreis 7 Tage", bizde "Yeni Geldi", "Çok Satan", "Indirim %X")
- **Kart shadow + hover'da hafif yukarı kalkma**
- **Sağ scroll button** (chevron) — yatay scroll için
- **Mobile:** dropdown yerine tam ekran modal

**Trendyol'da OLMAYAN ama biz ekleyebileceğimiz:**
- Kullanıcı yazmaya başlayınca chip/ürün listesi anlık filtrelenir (autocomplete combine)
- "Son Aramalarınız" bölümü (login'li veya localStorage)
- Sesli arama mikrofon ikonu (input içinde sağda)
- Kategori önerileri (örn. "kosu" yazdırınca → "Koşu kategorisi" link)

**Backend gerekenler (mevcut plan ile aynı):**
- `GET /api/v1/search/popular?limit=10` — son 7 günün en çok aranan terimleri
- `GET /api/v1/search/trending-products?limit=8` — son 24 saatte en çok tıklanan ürünler
- `GET /api/v1/search/suggest?q={term}` — type-ahead
- `POST /api/v1/search/track` — kullanıcı aramasını + tıklamasını logla

## 🆕 Arama çubuğu yeniden tasarım + sesli arama — PLANLAMA (2026-05-25)

> İki iş, hemen uygulanmayacak — planlamaya alındı, sonra uygulanacak.

### 1. Arama çubuğu UI yenileme
**Mevcut durum:** [header-variant-1.tsx:168-173](customer-web-nextjs/src/components/layout/header-variant-1.tsx#L168-L173) `<form onSubmit>` → `router.push(SEARCH?q=...)`. Tek input + yeşil arama butonu. Placeholder "Ne arıyorsunuz?".
- Klavye odağı (focus state) zayıf
- Otomatik tamamlama (autocomplete) YOK
- Son aramalar / popüler aramalar YOK
- Trend ürün önerisi YOK

**Önerilen yenileme (öncelik sırası):**
- [ ] **Type-ahead autocomplete** — kullanıcı yazdıkça `GET /api/v1/search/suggest?q=` backend endpoint'i lazım. Dropdown'da:
  - Ürün önerileri (3-5 ürün, thumbnail + isim + fiyat)
  - Kategori önerileri (eşleşen kategoriler)
  - Marka önerileri
- [ ] **Son aramalar** — localStorage'da saklı son 5 arama, input boşken göster
- [ ] **Popüler aramalar** — admin paneldeki + auto-track (en çok aranan 5 terim)
- [ ] **Trending products** — input boşken "Şu an trend olan" 4-5 ürün
- [ ] **Klavye navigasyon** — ↑↓ ile öneriler arasında, Enter ile seç, Esc ile kapat
- [ ] **Focus state iyileştir** — daha belirgin ring, glow effect
- [ ] **Mobil tam ekran arama** — mobilde input'a tıklayınca tam ekran modal (autocomplete + son aramalar)
- [ ] **Highlight matched** — sonuçlarda eşleşen karakter bold/renkli
- [ ] **Search history sync** — login'li kullanıcı için DB'de saklı (cross-device)
- [ ] **Empty state** — sonuç yoksa "Aradığınız ürün bulunamadı, popüler ürünler"

**Backend endpoint hazırlık:**
- [ ] `GET /api/v1/search/suggest?q={term}&limit=10` — products + categories + brands
- [ ] `POST /api/v1/search/track` — kullanıcı aramasını logla (popüler aramalar için)
- [ ] Frontend debounce 250ms, min 2 karakter

### 2. Sesli arama
**Tech:** Web Speech API (browser native, ek kütüphane yok). Chrome/Edge/Safari destek var, Firefox sınırlı.

**Yapılacaklar:**
- [ ] Arama input'unun yanında 🎤 mikrofon ikonu (lucide-react `Mic`)
- [ ] Tıklayınca tarayıcı mikrofon izni iste
- [ ] `SpeechRecognition` API ile dinleme başlat (Türkçe `tr-TR`)
- [ ] Dinleme sırasında pulse animasyonu (kırmızı dot)
- [ ] Tanınan metin input'a otomatik yazılsın, 1s bekleyip auto-submit
- [ ] Browser support yoksa ikon gizle (`navigator.mediaDevices` check)
- [ ] Hata durumları: izin reddedildi, mikrofon yok, ses algılanamadı → toast bildirim
- [ ] (Opsiyonel) Cümle bittikten sonra "Olimp whey isolate 2kg arıyorum" gibi natural language → keyword extract

**Test:** Türkçe transcript accuracy, accent/dialect testi

**Faz:** Faz 3 (UX iyileştirme) — kategori taxonomi tamamlandıktan sonra, çünkü autocomplete kategori önerisi için temiz taxonomi gerek.

## 🆕 Kategori sayfası filtre genişletme — ÇEKLİST (2026-05-25)

> Mevcut filtreler: Fiyat (min/max), Değerlendirme, (saklı: Marka, Alt Kategori).
> Kullanıcı isteği: filtre seçeneklerini artıralım. Bu çekliste yazıldı, sonra düzenleyecek.

**Eklenebilir filtre seçenekleri (öncelikli):**
- [ ] **Stok durumu** — Stokta (varsayılan) / Tümü (stoksuz dahil göster)
- [ ] **Sıralama gelişmiş** — En Yeni, En Çok Satan, En Yüksek Puan, A-Z, Z-A (mevcut "varsayılan" yetersiz)
- [ ] **Sadece indirimli** — `special_price > 0 AND special_price < price` ürünleri filtrele
- [ ] **Mağaza / Satıcı** — Provitanya, Compex, Sports Nutrition vb. dropdown (mevcut store_id backend zaten destekliyor)
- [ ] **Kargo durumu** — Hızlı teslimat (1-3 gün), normal teslimat
- [ ] **Cinsiyet** (giyim kategorileri için) — Kadın / Erkek / Unisex
- [ ] **Beden** (giyim için) — XS, S, M, L, XL, XXL, sayısal (38, 40 vb.)
- [ ] **Renk** (giyim için) — color swatch (variant.color attribute backend'de var mı kontrol)

**Sport-specific (sportoonline marka):**
- [ ] **Aktivite** — Koşu, Fitness, Futbol, Outdoor (kategori cross-reference)
- [ ] **Yaş grubu** — Çocuk, Yetişkin

**Ürün özelliği bazlı:**
- [ ] **Ağırlık / Hacim** — Sporcu besinleri için: 300gr, 1kg, 2kg, vs. (variant.weight)
- [ ] **Marka tipi** — Premium / Ekonomik (manuel etiketleme)

**UI iyileştirme:**
- [X] ✅ Marka listesi: arama + kaydırılabilir (zaten var: brandSearch + max-h-48 overflow)
- [X] ✅ Filtreler toggle default açık (categories, brands, price; stores/rating kapali — UX odakli) — 2026-05-26
- [X] ✅ Aktif filtreleri sayfa başında chip gösterimi ("Provitanya × | 100-500 TL × | Tümünü Temizle") — 2026-05-26
- [ ] Mobilde "Filtre" bottom-sheet (şu an sidebar yok mobilde, basit dropdown) — orta iş, Shadcn Sheet ile

**İptal (çelişkili):**
- ~~Stok durumu — Stokta (varsayılan) / Tümü (stoksuz dahil göster)~~ — Codex Görev 6 ile çelişiyor: o görev "stoksuz tamamen gizlensin" yaklaşımını uygulamış (publiclySellable scope `stock_quantity > 0`). "Tümünü göster" toggle o kararla ters. **Madde kaldırıldı.**

**Faz:** Faz 2 (taxonomi restruktur) ile birlikte ele alınmalı çünkü:
- "Aktivite", "Cinsiyet", "Yaş grubu" yeni taxonomy attribute'lar gerektirir
- Backend product_variants tablosunda color/size attribute'ları kontrol edilmeli
- Eksik attribute'lar için scraper güncellemesi

## 🆕 Provitanya kozmetik düzeltme — 131 ürün (2026-05-25)

- Kullanıcı raporu: <https://sportoonline.com/tr/urun/akat-sac-kopugu-conditioning-200-ml> "Sporcu Besinleri" kategorisinde.
- Kök neden: Provitanya scraper tüm 1854 ürünü tek kategori (Sağlık & Sporcu Besinleri #863) altında topluyordu. Biz #863 → #711 merge ettik, kozmetik ürünler de "Sporcu Besinleri" altında kaldı.
- Düzeltme: marka/keyword bazlı tarama — Akat, Splat, Marvis, Curaprox, Batiste, Dalan d'Olive, Old Spice, Signal, Gillette, Esemmat vb. + saç köpüğü/şampuan/diş macunu/duş jeli/parfüm/deodorant/tıraş köpüğü içeren tüm Provitanya ürünleri **131 ürün** → Kişisel Bakım #1070 taşındı.
- Sayım: Sporcu Besinleri #711: 4111 → 3980. Kişisel Bakım #1070: 89 → 220.
- Yöntem: `/tmp/fix_akat.php` (DB-only, kod değişikliği yok).
- **Bekleyen:** Provitanya'daki tüm 1854 ürünü tek tek kategorize etmek için Faz 2 (taxonomi restrukt) yapılmalı; mevcut script sadece kesin kozmetik kelimeler için temizledi.

## 🆕 Kategori taxonomy refactor — Faz 1 + Faz 3 TAMAM (2026-05-24)

- Ana sayfa kategori link: **138 → 85** (38% azaldi); navigasyon temizlendi.
- **32 kategori silindi** (garbage `?Brand=`, `?S=`, ECO double-suffix + 24 duplicate'in non-canonical kopyalari).
- **77 slug normalize** (Türkçe karakter ASCII, `>` ve diger özel karakter temizligi).
- **24 duplicate grup merge** edildi (Whey Protein 3×, Aksesuarlar 3×, Üst Giyim 3×, vb.) — ürünler kanonik ID'ye taşindi.
- **#863 'Sağlık & Sporcu Besinleri' → #711 'Sporcu Besinleri' merge** (1854 ürün). Sporcu Besinleri kanonik root, **3570 ürün** toplam.
- **96 root kategori** spor disi (Nano/batarya/mum/screen protector/ECO) **'Diğer (Arşiv)' #1084 altina** alındı (`status=0`, navigasyon'da gizli, direkt URL ile erisilebilir).
- **Display order set:**
  1. Sporcu Besinleri (3570)
  2. Spor Aletleri (694)
  3. Erkek (337 alt+direkt)
  4. Kadın (284)
  5. Outdoor Giyim (211)
- **Backup CSV:** VPS-sportoonline `/tmp/cat_cleanup_20260524_235606/` (categories_before, categories_after, product_movements 1855 satir).
- **Yanlis pozitif düzeltme:** #678 'Sağlık Çorabı' yanlislikla Diger'e gitti ('çorap' Türkçe çekim `çorabı` ile eşleşemedi), geri root yapıldı.
- **Bekleyen / kullanici aksiyonu:**
  - Admin paneldeki "Egzersiz Ürünlerini Gör" banner CTA `button_url=/kategori/fitness-egzersiz` artık var olmayan kategoriye yonlendiriyor — banner URL guncellenmeli.
  - Faz 2 (taxonomi restrukt): top-level 137 → 12-15 ana root için kullanıcı kararı bekleniyor.

## 🆕 Compex resim 140/161 OK + kalan 21 SOFT-DELETED (2026-05-24)

- 140 ürün gerçek resimle canlı.
- 21 ürün (CF agresif blok, çekilemedi) **soft-deleted** edildi. Frontend'de placeholder gösterilmiyor, mağaza sayfası temiz.
- Backup CSV (Codex Görev 10 bitince restore icin): VPS-sportoonline `/tmp/compex_removed_20260524_230202.csv`
- Restore: `Product::onlyTrashed()->whereIn('id', [4668, 4673, 4677, ...])->restore()` (ID'ler CSV'de).
- VPS-sportoonline'a kurulan Scrapling+Patchright+Chromium-1223 sistemde bırakildi (gelecek scraper işleri için hazır, `scraperuser` user'ı altında `/home/scraperuser/.cache/ms-playwright/`).

## 🆕 Compex resim CORP — KISMEN COZULDU + KURAL IHLALI ALINDI (2026-05-24)

- **Sorun:** Compex (compexturkiye.com) Cloudflare hotlink korumasi cok agresif: browser de 403, VPS de 403, public proxy'ler de 403, Scrapling sync mode 524 timeout.
- **Hizli fix CANLIDA (commit `af973944`):** ProductCard + product-detail-client onError + SSR `BLOCKED_IMAGE_DOMAINS` listesi. Compex URL'leri SSR'da direkt placeholder'a yonlendiriliyor.
- **Resim cekme — 140/161 OK (commit pending):** Scrapling Stealthy ile 140 ana resim indirildi, sportoonline VPS storage'ina taşindi, Media kayitlari (#39348+) olusturuldu, Product.image local Media ID'ye gecirildi. Test URL `/tr/urun/compex-sp6-0-...` artik gercek resimle aciliyor. Kategori `/tr/kategori/compex-spor-sp` da gercek resimler.
- **KRITIK OLAY — yanlis VPS kullanildi:** Scrapling fetch isi `guezelwebdesign` canli musteri VPS'inde container icinde calistirildi; load 11.8'e cikti, zombie chrome process'ler birikti. UYARI: [`UYARI_2026-05-24_compex_yanlis_vps.md`](UYARI_2026-05-24_compex_yanlis_vps.md). Kural: **guezelwebdesign'da CF arkasi scraping ASLA**. Dogru yer: scraper-service endpoint veya VPS-sportoonline.
- **Kalan 21 urun:** Resimleri henuz indirilmedi (placeholder gosteriyor). Codex Gorev 10'da kalici cozum: scraper-service'e binary fetch endpoint + Artisan `images:cache-remote` komutu.

## 🚧 BEKLEYEN UNCOMMITTED DEĞİŞİKLİKLER (2026-05-24)

> Codex perf + scraper işleri commit edildi (`7d9a29e3`, `f50687b0`). Bunlar **bilinçli commit dışında bırakıldı** — yeni oturumda kullanıcıyla karar verilecek. `git status` ile gör.

### E-Fatura backend (13 yeni dosya + 3 modified)
- **Untracked:** `backend-laravel/app/Http/Controllers/Api/V1/Customer/EInvoiceDownloadController.php`, `backend-laravel/app/Http/Controllers/Api/V1/Webhooks/EinvoiceWebhookController.php`, `app/Jobs/{Cancel,Create,PollEInvoiceStatus}Job.php`, `app/Models/EInvoice.php`, `app/Observers/OrderInvoiceObserver.php`, `app/Services/EInvoice/`, `database/migrations/2026_05_16_120000_create_e_invoices_table.php`, `scripts/einvoice-local-{env.sh,smoke.php}`, `tests/Unit/EInvoice{Client,PayloadBuilder,WebhookVerifier}Test.php`
- **Modified:** `app/Providers/AppServiceProvider.php` (OrderInvoiceObserver register), `config/services.php` (einvoice config block)
- **Neden bekletildi:** Nilvera entegrasyonu kullanıcı tarafında bitmemiş (CLAUDE.md "nilvera haric" notu). `Order::observe(OrderInvoiceObserver::class)` canlıya çıkarsa her siparişte e-fatura Job tetiklenir; mock/credential yoksa kuyruk hata yığar. Önce Nilvera credential + test ortamı, sonra commit + deploy.

### Admin-panel değişiklikleri (5 dosya, içerik bilinmiyor)
- `admin-panel/public/firebase-env.js`
- `admin-panel/public/locales/{en,tr}.json`
- `admin-panel/src/components/blocks/admin-section/products/request/ProductDetailsPage/ProductDetailsFormPage.tsx`
- `admin-panel/src/components/blocks/admin-section/products/request/ProductDetailsPage/components/TabComponent.tsx`
- `admin-panel/src/modules/common/brand/brand.action.ts`
- **Neden bekletildi:** Hangi feature için olduğu belirsiz, test edilmedi. `git diff` ile incele, sahibini hatırla, gerekirse commit et veya `git restore` ile sil.

### Eski raporlar — silinmiş (D), commit edilmedi
- GEO raporları (sportoonline GEO audit, yol haritası — 2 md + 4 pdf)
- `google.md`, `googlec78a9bfe93e092fc.html` (eski Google Search Console verification)
- `maraton_scraper_v2.py` (kök seviyesinde, artık `scrapers/` altında)
- **Neden bekletildi:** Bilinçli temizlik mi yoksa kazara mı belirsiz. `git restore` ile geri al veya `git rm` ile commitle.

### Diğer minor
- `.claude/settings.json` (M) — Claude Code ayarları
- `README.md` (M) — diff'i kontrol et
- `backend-laravel/.phpunit.result.cache` (M) — `.gitignore`'a eklenmeli, repo'da olmamalı
- `YAPILACAKLAR.md` (bu dosya — sen bunu edit ediyorsun)

## 🆕 GZL Teknoloji — Sosyal Medya Yonetim Paneli (Urun Ekleme) — 2026-05-23

- **Brief:** [`docs/notes/gzl-teknoloji-sosyal-medya-paneli.md`](docs/notes/gzl-teknoloji-sosyal-medya-paneli.md)
- **Antigravity briefi:** [`ANTIGRAVITY.md`](ANTIGRAVITY.md) → Gorev 1
- **Baglam:** Tanitio SaaS'in ilk paying tenant'i (sozial.wirubu.de) 2026-05-23'te canli oldu. Artik SaaS sportoonline magazasinda satilik bir urun/hizmet olarak listelenebilir.

### Claude Code (Orhan adina urun ekleyici rolu) — TAMAM
- [X] **2026-05-24:** DB'ye **product #15365** eklendi.
- [X] **2026-05-24 (gorsel deploy):** 9 Antigravity gorseli (`main` + 5 dashboard galeri + 3 carousel slide) Media tablosuna kaydedildi (#39348-39356), product.image + gallery_images set, **status=approved**.
  - **Main image:** banner kullanildi (Sportoonline branded, Türkçe — "Sosyal Medya Yönetimini Otomatiğe Bağla"). Antigravity'nin "main" cikan dashboard'unda farkli SaaS markasi (ApexSocial) gözüküyordu, mevcut #3644 GZL stiline gore tutarsizdi.
  - **Galeri (8 görsel):** Antigravity gallery-1..5 (farkli markali dashboard mockup'lari) + 3 carousel slide ("Ne Yapar / Kimler Için / Nasil Baslarim", Sportoonline branded).
  - **Description'a not eklendi:** "Görsellerdeki dashboard mockup'lari örnek/referans amaclidir; gercek panel kurulumu kendi marka kimliğinizle yapilandirilir." — marka tutarsizligini telafi için.
  - Canli URL: <https://sportoonline.com/tr/urun/sosyal-medya-yonetim-paneli-icerik-otomasyon-altyapisi> (HTTP 200, TTFB 0.37s, 9 görsel render).
  - GZL store sayfasi: `/tr/magaza/gzl-teknoloji` total_product **3** (önce 2 idi).
  - **Onemli ders (yeni urun eklerken):** `is_featured=1` set edilmeli — `store-detail-client.tsx:48` mağaza sayfası default olarak "Öne Çıkan" tab'ında açılıyor (`featured_products.length > 0` ise). Bu tab sadece `is_featured=1` ürünleri gösterir. `is_featured=0` ile eklenen ürün varsayılan tab'da görünmez. Bu sefer ilk eklerken atlamiştim, sonradan duzeltildi.
- [ ] **2026-05-29 sonrasi:** Fiyat netlestir, `product_variants.price` guncelle (su an placeholder 12.900 TL).

### Antigravity (gorsel uretici — TAMAMLANDI 2026-05-24)
- [`ANTIGRAVITY.md`](ANTIGRAVITY.md) Gorev 1 — Tüm gorsel ve UI ciktilari hazirlandi.
- **Marka uyari (yeni oturum farkindaligi):** Antigravity'nin urettiği 5 dashboard mockup'inda **farkli SaaS markalari** (ApexSocial, PulseFlow, AetherFlow AI, PreviewPro, prevora.com) gözüküyor. Banner + carousel slide'lari Sportoonline branded Türkçe. Mevcut GZL Teknoloji ürünleri (#3644, #3645) ise "GZL Teknoloji" markali özel mockup ile. Gelecekte GZL için tutarli mockup serisi istenirse Antigravity'ye "GZL Teknoloji markali, #3644 stiliyle" notu eklenmeli.

### Codex
- Gorev YOK. Ozel "hizmet/SaaS urun tipi" gerekirse acilir.

---

## 🎯 Ana İşler

- [X] **1. E-Fatura sistemi adapte** — kod TAMAM, canlı geçiş ops/muhasebe ön koşullu
  - **Karar verildi:** Entegratör **Nilvera**, senaryo **e-Arşiv** (B2C). Tek tek app
    içine değil → **merkezi `e-fatura-service` mikroservisi** (ayrı repo,
    Fastify+Bun+Drizzle, sportoonline + diğer projeler ortak tüketir).
  - **Yapılanlar (2026-05-16):**

    - [X] `e-fatura-service` Faz 1-4: şema/auth (AES-256-GCM credential, X-Api-Key),
      provider soyutlama + Nilvera adapter + tutar builder (BigInt, KDV/indirim/
      kargo/çoklu kur→TL), BullMQ kuyruk, webhook (HMAC imza)+retry+status-sync,
      iptal/iade + admin API. 43 test yeşil.
    - [X] Faz 6 deploy → **CANLI**: `https://efatura.guezelwebdesign.com`
      (Docker: api+redis+mysql, Nginx+TLS, kök→/admin panel). `EFATURA_NILVERA_MOCK=true`
      (gerçek GİB'e gitmiyor — güvenli).
    - [X] sportoonline ince istemci (Faz 5): `App\Services\EInvoice\EInvoiceClient`,
      `OrderInvoiceObserver` (payment_status=paid→fatura), `CreateEInvoiceJob`,
      `EinvoiceWebhookController` (HMAC doğrulama), `EInvoicePayloadBuilder`,
      `e_invoices` özet tablo migration, `config/services.php` einvoice bloğu.
      10 test/28 assertion yeşil. Branch: `codex/faz5-einvoice-client`.
    - [X] VKN/TCKN kararı: sportoonline saf B2C, vergi-no toplamıyor →
      GİB **nihai tüketici `11111111111`** (doğru davranış, ek alan gerekmez).
    - [X] Eski admin `InvoiceModal` PDF yerine: müşteri "Faturayı indir" →
      `EInvoiceDownloadController` (servisteki gerçek e-Arşiv PDF/ETTN'e proxy).
  - **Kod dışı canlı geçiş ön koşulları:**

    - [X] Faz 5 dosyalarını `codex/faz5-einvoice-client`'a **seçmeli** commit
      edildi (`8cff2108`, 21 dosya/+1175; ~205 unrelated değişiklik alınmadı,
      working tree'de korundu). PDF redirect defekti `fetchPdf` stream ile giderildi.
    - [ ] Nilvera **PROD** credential + mali mühür + muhasebe teyidi
      (KDV oranları/istisna/iade politikası) — **bloke edici ön koşul**.
    - [ ] Sunucuda `.env` `EFATURA_NILVERA_MOCK=false` + tenant prod credential
      → **canlı tek gerçek fatura** teyidi (muhasebe ile).
    - [ ] (ops.) Feature testi: sipariş paid → job → `e_invoices` kaydı.
  - **Kod harici ön koşullar (üyelik / API / mali / muhasebe — firma + mali müşavir):**

    - [ ] **Nilvera**'ya üye ol + ticari sözleşme → https://www.nilvera.com
      - [ ] Sandbox/TEST API anahtarı (apitest.nilvera.com) — önce bununla test
      - [ ] PROD API anahtarı (sözleşme + mükellefiyet sonrası)
      - [ ] **Nilvera'ya SOR:** entegratör mührüyle mi imzalıyor, kendi mali mühür şart mı?
    - [ ] **Mali Mühür** (yalnız Nilvera "kendi mührün" derse) → Kamu SM
      https://mportal.kamusm.gov.tr (VKN ile, **birkaç hafta sürer, erken başlat**)
    - [ ] **GİB e-Arşiv mükellefiyeti** (mali müşavir + Nilvera halleder)
    - [ ] **Mali müşavir yazılı teyit:** KDV oranları (spor ürünü %20?), istisna,
      iade/iptal politikası (pencere kaç gün?), fatura serisi, nihai tüketici onayı
    - [ ] **Firma bilgileri** (tenant'a girilecek): ünvan, VKN, vergi dairesi,
      MERSİS, ticaret sicil, resmî adres, logo/branding
    - [ ] PROD geçiş: sunucu `.env` `EFATURA_NILVERA_MOCK=false` + Nilvera PROD
      credential; sportoonline `EINVOICE_*` prod + `EINVOICE_ENABLED=true`
    - [ ] Güvenlik: sudo parolası SCHEMA.md'ye yazılmıştı → **rotate et**

    - 👉 Tam liste/sıra: `e-fatura-service/docs/FAZ-0-ONKOSULLAR.md`
  - Detay/mimari: `e-fatura-service/docs/` (WORK-PLAN, REVIEW-FAZ1..5, FAZ-0-ONKOSULLAR),
    `quickecommerce/docs/EARSIV-FATURA-ENTEGRASYON-PLANI.md`.

- [X] **2. Geliver gönderici = satıcının kendi adresi** → Kod **CANLI DEPLOY** (2026-05-23 22:55 UTC, commit 8d0d973c). Geliver dashboard/store ID üzerinden gerçek satıcı testi bekliyor.

  - Kargolar her **satıcının kendi adresinden** alınacak.
  - `GdeliveryService::buildShipmentData` zaten `store->geliver_sender_address_id ?? global` sırasını destekliyor.
  - Yapılacak: her satıcının Geliver'da kayıtlı **sender address ID**'si olmalı (şu an tek global adres `8ba4a825-…`).
  - Admin/seller panelinde satıcı adresi → Geliver sender address oluşturma/eşleme akışı.
- [X] **3. yesilmarka.com scraper — AYRI MAĞAZAYA TAŞINDI**
  - Scraper var: `scrapers/yesilmarka_scraper.py` (6329 B), VPS root'ta deploy, cron'da.
  - Mevcut durum: `yesilmarka_products.json` 4 ürün, source mapping 4 kayıt.
  - **Codex 2026-05-24:** Kullanıcı kararı: ayrı mağaza olacak. Canlıda `Yeşilmarka` store #73 oluşturuldu (`slug=yesilmarka`, `store_type=sports`, aktif/commission). 4 ürün ve 4 `source_name=yesilmarka` mapping store #73'e taşındı; eski store #33 altında Yeşilmarka mapping kalmadı. Scraper bilinçli olarak sadece breadcrumb'da `Sporcu Besinleri` geçen 4 ürünü alıyor.
- [X] **4. Elle yüklenmiş mağazalar — TAMAM**
  - **Tamamlanan akış:** kaynak site → scraper yaz (15) → JSON → her site için
    yeni mağaza aç (#56-70) → `import:products --status=approved --skip-images` →
    7 eski elle mağaza soft-delete + status=0.
  - **A. Eski elle-mağazalar (2026-05-23 SOFT-DELETED + status=0):**

    | Store          | ID  | Eski Ürün | Durum |
    | -------------- | --- | --------- | ----- |
    | multiprice     | #41 | 843       | ✅ silindi |
    | Organiks       | #40 | 181       | ✅ silindi |
    | Spor Merkezi   | #35 | 125       | ✅ silindi |
    | EğlenceParkı | #43 | 31        | ✅ silindi |
    | Kendini Sev    | #44 | 22        | ✅ silindi |
    | Doğalız      | #42 | 20        | ✅ silindi |
    | Tarladan       | #38 | 1         | ✅ silindi |
    | Orcamp         | #36 | 0         | korunan (kullanıcı kararı) |
    | GZL Teknoloji  | #54 | 2         | korunan (yazılım mağazası, manuel) |

    Toplam **1223 ürün soft-delete** (deleted_at set, geçmiş siparişler korunur),
    7 mağaza status=0. Canlı API'de listelenmiyor.
  - **B. Scraper VAR ama mapping YOK — site aramaya gerek yok, sadece backfill:**

    - [X] **Everlast** (#50, 549 ürün) — 2026-05-22: backfill+sync yapıldı,
      2307 mapping, 205 fiyat/stok güncellendi. Günlük cron artık otomatik.
    - [X] **Dropick** (#48, 73 ürün) — 2026-05-22: `sync:source-prices`'a
      `--backfill-by-name` flag'i eklendi (birebir ad eşleşmesi, aynı ad birden
      fazlaysa atlar). Dropick 57 mapping (slug'la yalnız 23 idi), 4 güncelleme.
      Günlük cron artık otomatik. Kalan ~16 ürün isimle de tutmuyor (elle).
  - Not: scraper JSON çıktı şeması = `everlast_scraper.py` (slug, original_price,
    discounted_price, variants[available,price,compare_at_price]). Anti-bot kontrol et.
  - **C. Kaynak siteler bulundu (2026-05-22, kullanıcı verdi) — scraper yazılacak**

    1. Akış: her site için scraper → `*_products.json` → `import:products` (yeni ürün)
       / `sync:source-prices` (fiyat-stok) → `run-all.sh` + günlük cron'a eklenecek.
    1. Platformlar curl ile tespit edildi (2026-05-22):

       | #  | Site                    | Platform           | Anti-bot                | Scrape yöntemi           | Zorluk |
       | -- | ----------------------- | ------------------ | ----------------------- | ------------------------- | ------ |
       | 1  | eyb.com.tr              | T-Soft             | Yok                     | custom HTML (T-Soft)      | Orta   |
       | 2  | proteinmax.com.tr       | OpenCart           | Yok                     | custom (ayakkabi paterni) | Kolay  |
       | 3  | proteinavm.com          | CF arkasında      | **VAR (sert CF)** | Scrapling stealth         | Zor    |
       | 4  | ceysport.com            | WooCommerce        | VAR (WAF 403)           | HTML scraper (API kapalı) | Orta   |
       | 5  | eprotein.com.tr         | CF arkasında      | **VAR (sert CF)** | Scrapling stealth         | Zor    |
       | 6  | herbinatura.com         | IdeaSoft           | Yok                     | custom HTML (IdeaSoft)    | Orta   |
       | 7  | maskotmeyvepresleri.com | WooCommerce        | Yok                     | WC Store API              | Kolay  |
       | 8  | musullu.com             | ikas               | CF (geçilir)           | ikas storefront / custom  | Orta   |
       | 9  | speedwa.com.tr          | WooCommerce        | CF (geçilir)           | HTML scraper (API kapalı) | Orta   |
       | 10 | rovabatarya.com         | OpenCart           | CF (geçilir)           | custom OpenCart           | Orta   |
       | 11 | linktech.com.tr         | Odoo               | Yok                     | custom HTML (Odoo shop)   | Orta   |
       | 12 | powertec.com.tr         | Ticimax            | Yok                     | custom HTML (Ticimax)     | Orta   |
       | 13 | provitanya.com          | OpenCart           | Yok                     | custom OpenCart           | Kolay  |
       | 14 | bodyfitshop.com.tr      | AKINSOFT e-Ticaret | CF (geçilir)           | AKINSOFT API / custom     | Orta   |
       | 15 | crestaofficial.com      | bilinmiyor (CF)    | CF (geçilir)           | önce HTML incele         | Orta   |
       | 16 | compexturkiye.com       | CF arkasında      | **VAR (sert CF)** | Scrapling stealth         | Zor    |
    1. **Özel kurallar:**

       -  **bodyfitshop.com.tr (#14):** SADECE `BioTechUSA` ve `TNT` markalı ürünler
         çekilecek — tüm site değil.
       -  **eyb.com.tr (#1):** kullanıcı `/K285,saat.htm` (saat kategorisi) URL'i verdi;
         Victorinox resmi distribütörü. Tüm site mi yoksa sadece bu kategori mi → netleştir.
       -  **proteinavm.com (#3):** kullanıcı `/protein-tozu` kategorisini işaret etti.
       -  WooCommerce siteleri (4, 7, 9) tek **generic WC scraper** ile çözülebilir
         (`grandgiftstore_scraper.py` WC Store API paternine benzer).
       -  OpenCart siteleri (2, 10, 13) `ayakkabi_scraper.py` paterniyle.
       -  CF duvarlı 3, 5, 16 → maraton gibi `scraper.guezelwebdesign.com` (Scrapling) ister.
    1. **Kapsam dışı / korunacak (kullanıcı kararı):**

       -  **GZL Teknoloji (#54):** kaynak site YOK; elle/manuel takip edilecek, stok
         kontrolü yok (yazılım mağazası, ayrı tutuluyor). Bu listeye DAHİL DEĞİL.
       -  torqnutrition.com.tr, orcamp.com.tr (#36), nurgazshop.com.tr, raketspor.com.tr
         → ürünler zaten yüklenmiş; **korunacak, silinmeyecek**.
    1. **KARAR (2026-05-22):** Her kaynak site **kendi YENİ mağazasına** açılacak
       (16 yeni mağaza). Eski elle-mağazalar (multiprice #41, Organiks #40 …)
       sonradan boşaltılıp kapatılacak. Her site için yeni store oluşturulup
       `import:products JSON STORE_ID` ile yüklenecek. "Elle gireni sil" EN SON.
    1. Not: kullanıcı "şimdilik bunlar, aklımıza geldikçe ekleriz" dedi — liste açık.
    1. **YAPILDI (2026-05-22/23) — 14 site canlı, eski mağazalar silindi:**

       - **Generic çekirdek modüller** (yeni): `scrapers/woocommerce_scraper.py`
         (WC Store API), `scrapers/opencart_scraper.py` (OpenCart, JSON-LD + HTML
         fallback), `scrapers/ideasoft_scraper.py` (IdeaSoft + Scrapling). Çıktı
         şeması everlast/shopify ile aynı → `sync`/`import` değişmeden çalışır.
       - **✓ CANLI yeni mağazalar (16/16 site, toplam 11165 ürün):**

         | Mağaza | ID | Ürün | Site | Yöntem |
         |---|---|---|---|---|
         | Maskot Meyve Presleri | #56 | 45 | maskotmeyvepresleri.com | WC Store API |
         | Provitanya | #57 | 1854 | provitanya.com | OpenCart JSON-LD |
         | ProteinMax | #58 | 548 | proteinmax.com.tr | OpenCart HTML |
         | Ceysport | #59 | 894 | ceysport.com | WC HTML (API 403) |
         | Speedwa | #60 | 272 | speedwa.com.tr | custom PHP kategori |
         | Herbinatura | #61 | 45 | herbinatura.com | IdeaSoft microdata |
         | Rova Batarya | #62 | 528 | rovabatarya.com | OpenCart HTML |
         | EYB | #63 | 2886 | eyb.com.tr | T-Soft JSON-LD |
         | Linktech | #64 | 1740 | linktech.com.tr | Odoo microdata |
         | Musullu | #65 | 183 | musullu.com | ikas JSON-LD |
         | BodyFit Shop | #66 | 858 | bodyfitshop.com.tr | AKINSOFT microdata |
         | Cresta | #67 | 211 | crestaofficial.com | custom Laravel OG meta |
         | eProtein | #69 | 572 | eprotein.com.tr | IdeaSoft+CF (Scrapling) |
         | Compex Türkiye | #70 | 161 | compexturkiye.com | WC API+CF (Scrapling) |
         | ProteinAVM | #68 | 279 | proteinavm.com | IdeaSoft+CF (Scrapling) |
         | Powertec | #71 | 89 | powertecshop.com | Ticimax+CF (Scrapling, UA fix 2026-05-24) |

       - **✅ Çözülen sorunlar (2026-05-24):**
         - **proteinavm #68:** retry v2 başarıyla bitti — **279 ürün canlı**
           (350 scrape + 44 duplicate + 27 hata). SCRAPER_TIMEOUT=90 + incremental
           write (her 50 üründe checkpoint) + AggregateOffer.highPrice fix uygulandı.
         - **powertec #71 (CF bypass açıldı!):** `powertec_scraper.py`'da
           `scrape_via_service()` Python-urllib varsayılan UA gönderiyordu,
           Scrapling önündeki CF 403'lüyordu. UA: `Mozilla/5.0` header eklenince
           **bypass çalışıyor** (commit 2733cb37). Incremental write de eklendi
           (commit 4d164ace). 91 URL → 90 scrape → **89 ürün canlı**. Eski subagent
           "ASN bloklu, çözümsüz" yargısı yanlışmış.

       - **🐛 Bug fix'leri (2026-05-23):**
         - **Description CSS kirliliği:** `shopify_scraper.py`'a `clean_description_html()`
           eklendi (`<style>/<script>` bloklarını + baştaki orphan CSS `.cls{}` /
           `/* */` / `@media{}` nested temizler). Tüm yeni mağazalarda toplu DB
           cleanup → **1418 ürün güncellendi, 387KB CSS silindi**.
         - **Hardline sidebar-price-leak (provitanya):** `opencart_scraper.py`
           HTML `.price-new`/`.price-old` unscoped seçtiği için sayfadaki ilgili
           ürünün fiyatını kapıyordu. Fix: JSON-LD `offer.price` kanonik kabul
           edildi, HTML indirim ancak `.price-new` JSON-LD price'a ±1 TL içinde
           tutuyorsa kabul. provitanya **335 fiyat güncellendi + 286 yanlış
           special_price NULL'a çekildi** (re-scrape + sync).
         - **AggregateOffer fallback (ideasoft):** çoklu-varyant ürünlerde
           `offer.price` yokken `lowPrice` yerine `highPrice` alınıyor (under-
           pricing önlemi). proteinavm v2 retry bu fix'le çalışıyor.
         - **Scrapling timeout:** `SCRAPER_TIMEOUT` 60→90 (proteinavm sitemap
           timeout race condition'i çözdü).

       - **Notlar:** eyb sitemap'i ~%75 kategori URL'i (full run gerekli, geçildi);
         IdeaSoft/CF scraper'ları ürün başına ~20-50sn (proteinavm ~5sa, eprotein
         ~3.5sa) → ayrı cron zaman dilimi gerek. eprotein source şu an CF blok
         atıyor → daily sync için bekle/test gerek. `maraton_scraper_v2.py`'de
         Scrapling User-Agent bug'ı not edildi (ileride 403 alırsa UA header).

       - **Kalan:**
         - [X] proteinavm bitince import doğrulama
           - **Codex 2026-05-24:** Canlı read-only doğrulama: store #68 ProteinAVM `products=279`, `approved=279`, `with_image=279`, `variants=279`, `in_stock_variants=177`, `source_mappings=279`. Mapping status dağılımı: `imported=279`.
         - [X] 14 yeni scraper'ı `run-all.sh` + günlük cron'a ekle (VPS, fiyat/
           stok otomatik güncelleme)
           - **Codex 2026-05-24:** `scrapers/run-all.sh` yeni kaynakları sync zincirine ekliyor: maskotmeyvepresleri, provitanya, proteinmax, ceysport, speedwa, herbinatura, rovabatarya, eyb, linktech, musullu, bodyfitshop, crestaofficial, compexturkiye, proteinavm, eprotein, powertec, raketspor. Script hem VPS kök layout'undaki JSON'ları hem repo layout'undaki `data/source-products/*.json` çıktılarını çözüyor; executable bit verildi. Canlı deploy yapıldı; crontab `0 2 * * * /var/www/quikecommerce/scrapers/run-all.sh` aktif. Canlı doğrulama: `bash -n`, Python compile ve `ImportDropickProducts.php` lint temiz.
         - [ ] 703 ürünün boş description'ı admin paneli üzerinden manuel
           doldurulacak (kullanıcı kararı 2026-05-23)
         - [X] powertec için Cloudflare bypass stratejisi (whitelist ya da farklı IP)
           - **Durum:** `powertec_scraper.py` Mozilla UA + Scrapling ile çalışıyor; Powertec #71 için 89 ürün canlı. Alt bölümdeki "Powertec Cloudflare bypass araştırıldı" maddesiyle aynı kapsam.
  - [X] **D. Maraton full catalog — haftalık cron eklendi (2026-05-23)**

    - **`run-maraton-full.sh`** yazıldı + VPS'e deploy: `--urls-from` flag'siz,
      sitemap discovery yapar (~16sa), `maraton_full_products.json`'a yazar
      (günlük outlet'in `maraton_products.json`'una dokunmaz),
      `import:products STORE_ID=47 --status=approved --skip-images --no-interaction`
      ile yeni ürünleri ekler (duplicate'lar slug bazlı atlanır, mevcut 401
      outlet bozulmaz).
    - **Cron entry:** `0 6 * * 0 /var/www/quikecommerce/scrapers/run-maraton-full.sh`
      → Pazar 06:00 UTC = 09:00 TR (günlük cron 05:00 TR'de bitiyor, 1sa boşluk).
    - **Codex 2026-05-24:** Canlı cron logunda script eksikliği görüldü (`run-maraton-full.sh: not found`). Wrapper repo'ya eklendi, VPS'e deploy edildi ve canlıda `bash -n` temiz. Bir sonraki Pazar cron'u bu dosyayı çalıştıracak.
    - **İlk çalışma:** Pazar 2026-05-24 09:00 TR.
    - Bkz. `CLAUDE.md` "BEKLEYEN: Maraton sitemap full scrape" hatırlatması — kapanmıştır.
- [X] **5. Grand Gift Store (#45) — ÇÖZÜLDÜ, USD→TL kural tabanlı fiyatlandırma**

  - **Durum (2026-05-22):** Aktif. Kaynak WooCommerce API
    (`grandapi.tasarimhizmetim.com/wp-json/wc/store/v1`) fiyatları **USD**.
    `grandgiftstore_scraper.py` artık her çalıştığında `exchangerate-api.com`'dan
    USD/TRY kuru çeker ve **`TL = USD × kur × 1.05`** uygular (kâr marjı YOK —
    "kâr kaynak fiyatın içinde", kullanıcı kararı; `%5` kur farkı payı).
  - Kur alınamazsa scraper **abort** eder (exit 1) → run-all.sh sync'i atlar,
    eski fiyatlar korunur.
  - İlk düzeltme: 30 mapping (`--backfill-by-name`), guard geçici kaldırılarak
    (`--max-change-percent=100000`) 30 ürün yeni fiyatlara çekildi (medyan ~2x;
    eski elle-girilmiş fiyatlar kur artışına göre bayatmıştı). Bundan sonra
    günlük cron normal `%30` guard ile devam eder (günlük kur oynamaları küçük).
  - Not: kalan ~5 API ürünü `type=variable` varyant eşleşmesi tutmadığı için
    mapping'siz; istenirse ayrıca ele alınır.

## 🆕 2026-05-24 Yeni İşler — Buglar + İyileştirmeler

> Kullanıcı raporu (canlı sitede gezerken). Codex + Claude Code birlikte tamamlayacak.

### 🐛 Veri/Sync sorunları (Claude Code — investigation + fix)

- [X] **6. Compex + ProteinMax image NULL — BACKFILL TAMAM**
  - **Compex ilk bulgu:** Image URL'leri **Cloudflare korumalı (HTTP 403)**.
    `ImportDropickProducts::importImageFromUrl` PHP `file_get_contents` ile
    çekiyor → CF reddediyor → 0 image record. Düzeltme: `--skip-images` flag
    semantiği değil, **image download'ı da Scrapling service üzerinden** yapan
    fallback gerek. Veya: Media kaydını local file yerine remote URL olarak tut.
  - **ProteinMax (44% NULL):** URL'lerde **escape edilmemiş boşluk** var
    (`https://.../WhatsApp Image 2023-04-11 at 14.04.18-1000x1000.jpeg`).
    `file_get_contents` HTTP 000 dönüyor. Düzeltme: `opencart_scraper`'da
    image URL collection sırasında `urllib.parse.quote` ile escape, veya
    `importImageFromUrl`'de URL normalize.
  - Diğerleri: Provitanya 36/1854 (%1.9), EYB 22/2886 (%0.8) — minor, sonraya.
  - **Toplam etkilenen: 463/11164 ürün (%4.1).**
  - **Codex 2026-05-24:** `ImportDropickProducts::importImageFromUrl` URL path encode + browser header/referrer + invalid image guard ile güçlendirildi. İndirme yine başarısızsa media ID yerine normalize remote URL ürün `image`/`gallery_images` alanına yazılıyor (helper external URL destekliyor). `opencart_scraper.py` image URL normalize ediyor.
  - **Codex 2026-05-24 canlı backfill:** `source-images:backfill` Artisan komutu eklendi ve ProteinMax #58 için uygulandı. Sonuç: ProteinMax `image NULL` **241 → 3**, `gallery_images` dolu ürün **172**. Compex #70 kontrolde zaten **0 NULL**. Kalan 3 ProteinMax üründe kaynak JSON'da kullanılabilir image yok (`Bigjoy Iso Clear ...` 2 ürün + `Fit Bites Protein Bar Muz`).

- [X] **7. Stok uyumsuzlukları — SANMARCO CANLIDA DÜZELDİ**
  - **Provitanya Sanmarco:** kaynakta stok yok, bizde 100 (default) görünüyor.
  - **Linktech:** stok uyumsuzluğu için somut ürün URL/isim örneği gelmedi; toplu DB müdahalesi yapılmadı.
  - Kök neden 1: Sync path bug (FIXED 2026-05-24) — yarınki cron'da otomatik düzelir.
  - Kök neden 2: Scraper'lar `stock_quantity` için kaynak gerçek sayısı yerine
    default 100 atıyor (in_stock true→100, false→0). Sanmarco gibi sources
    `availability=OutOfStock` ataşmamış olabilir. ideasoft_scraper availability
    detection mantığı revize gerek.
  - **Not:** Linktech için kullanıcıdan somut ürün URL/isim örneği gelirse
    kaynak HTML + canlı stok birebir kontrol edilecek.
  - **Codex 2026-05-24:** `opencart_scraper.py` ve `ideasoft_scraper.py` HTML stok metni kontrolü ekledi (`stokta yok`, `stok yok`, `tükendi`, `out of stock`, `sold out`, `gelince haber ver`). `opencart_scraper.py` stok önceliği düzeltildi: HTML'de `tükendi` varsa JSON-LD `InStock` yanlış olsa bile `available=false`.
  - **Codex 2026-05-24 canlı düzeltme:** Provitanya #57 Sanmarco kaynak HTML'inde `tukendi_dty` doğrulandı; 24 Sanmarco ürünün varyant stoğu **100 → 0** çekildi. Doğrulama: `sanmarco_100=0`, `sanmarco_zero=24`. Linktech için somut ürün örneği olmadan toplu DB müdahalesi yapılmadı.

- [X] **8. Rova: kategori mapping sorunu — CANLI BACKFILL TAMAM**
  - Sitemap'te non-batarya ürünler VAR (USAMS kulaklık, vb.), DB'ye yansımamış.
  - rovabatarya_scraper.py'nin filtreleme/parse mantığını incele,
    eksik kategorileri yakala.
  - **Codex 2026-05-24:** Eksik ürün değil kategori mapping sorunu bulundu. `rovabatarya_scraper.py` her ürünü sabit `Telefon Bataryasi & Aksesuar` kategorisine yazıyordu; GA4 `item_category` alanından gerçek kategori okunacak şekilde düzeltildi.
  - **Codex 2026-05-24 canlı backfill:** Rova full re-scrape tamamlandı (**528 ürün**, 434 stokta). Store #62 ürünleri kaynak kategoriye göre güncellendi: Samsung Batarya 149, Xiaomi Batarya 106, Huawei Batarya 80, Telefon Bataryaları 61, iPhone Batarya 58, Honor Batarya 30, Tablet Bataryası 26, General Mobile Batarya 12, Lg Batarya 2, Aksesuarlar 1, Akıllı Saatler 1, Sony Batarya 1, Lenovo Batarya 1. `Usams XD19 Bluetooth Kablosuz Kulaklık` artık `Aksesuarlar` kategorisinde.

- [X] **9. Raketspor mağaza — CODEX KAPSAMI TAMAM, CLOUDFLARE BLOKER DOKÜMANTE**
  - `raketspor.com.tr` CF arkasında (403 homepage), sitemap 200.
  - Powertec ile aynı pattern: Scrapling stealth + Mozilla UA bypass çalışmalı.
  - Yeni `raketspor_scraper.py` (Ticimax veya benzeri), store oluştur, import,
    cron'a ekle. 16. site → 17. site olur (powertec 16'ydı).
  - **Claude Code 2026-05-24:** scraper yazıldı (`raketspor_scraper.py`, powertec
    pattern), store #72 açıldı, full scrape arka planda başlatıldı (~15-20sa,
    3468 ürün), weekly cron eklendi (Pazar 04:00 UTC = 07:00 TR).
  - **Codex 2026-05-24 canlı durum:** Store #72 mevcut fakat ürün/mapping **0**. Full scrape işi durduruldu; tüm ürün detayları scraper-service üzerinden HTTP 524'e düşüyor. Scraper-service sağlıklı (`/health ok`), fakat Raketspor ürün sayfaları ve feed adayları (`google.xml`, `googlebase.xml`, `akakce.xml`, `cimri.xml`) Cloudflare managed challenge/403 veriyor. `raketspor_scraper.py` ilk 30 detay sayfası tamamen bloklanırsa erken çıkacak şekilde güncellendi ve canlıya deploy edildi. Codex tarafında yapılacak kod işi kalmadı; import için Raketspor tarafında whitelist/farklı IP/CF bypass gerekiyor.

- [X] **14. Description'da relatif `<img src="/...">` 404 — DB + SCRAPER FIX TAMAM**
  - Bulgu: Dropick Optimo-40 + 112 ürün description'ında relatif
    `<img src="/image/data/...">` browser sportoonline.com kökü diye yorumluyor → 404.
  - **DB cleanup** (`backend-laravel/scripts/fix_relative_imgs.php`, commit
    `2a92f2a1`): ProductSourceMapping'den source domain parse → 113 ürün
    absolute URL'e çevrildi (Dropick 40 + Linktech 73). 11 mapping'siz atlandı.
  - **Scraper fix (Codex 2026-05-24):** `shopify_scraper.py`'a `resolve_relative_urls(html, base_url)`
    yardımcı fonksiyon eklendi ve tüm aktif scraper'ların description akışına bağlandı.
    `img/src`, `data-src`, `srcset`, `source/src`, `a/href` relatif URL'leri kaynak domain'e
    çevriliyor; `data:`, `mailto:`, `tel:`, `#` korunuyor. Canlı deploy + Python compile temiz.

### 🚨 PERFORMANS — KRİTİK (Codex'e atandı: AGENTS.md Görev 9)

- [X] **15. Site yavaş — BACKEND/API DARBOĞAZI TEMİZLENDİ**
  - **9a TAMAM (commit `89a63d39`):** `StoreDetailsPublicResource.php` `all_products` + `featured_products` `take(20)` eklendi. Sonuç:
    - API store-details: TTFB **6.5s → 0.43s** (15x)
    - Payload: **12.6 MB → 22 KB** (560x)
    - Next.js mağaza sayfası: TTFB **7.4s → 0.45s** (16x)
  - **Önceki kalan hedefler:** Ana sayfa API beklemesi, kategori endpoint'i,
    DB composite index + N+1 audit.
  - Test script: `scripts/perf_test.sh` (commit'li, tekrar ölçüm için).
  - **Codex 2026-05-24:** Public catalog index migration eklendi ve canlıda çalıştırıldı
    (`products_public_catalog_idx`, `products_store_status_idx`,
    `product_variants_public_sellable_idx`, `product_category_public_idx`,
    `stores_customer_view_idx`). `productCategoryList` correlated subquery yerine
    aggregate join + 10 dk Laravel cache kullanıyor.
  - **Canlı ölçüm (VPS, 2026-05-24):** `product-list?per_page=10` **170ms**,
    `store-details/provitanya` **264ms**, `product-category/list` sıcak cache
    **279ms**. Ana sayfa `/tr` **~2.3s TTFB**; önceki 15s/timeout API
    darboğazı temizlendi, kalan süre Next.js SSR/payload optimizasyonu olarak
    ayrı ele alınabilir.

### ✋ Codex'e atanan (AGENTS.md Görev 5-9)

- [X] **10. Ürün detay galeri — duplicate + tıklama** (AGENTS.md Görev 5)
  - `customer-web-nextjs/.../urun/[slug]/product-detail-client.tsx:803`:
    ana görsele tıklayınca lightbox açıyor → istenen: bir sonraki görsele geç
    (`selectedImage = (selectedImage + 1) % allImages.length`).
  - Lines 503-507: `allImages = [variant.image, product.image, ...galleryUrls]`
    → galeri ana görseli içeriyorsa duplicate. URL bazında dedupe gerek.
  - **Codex 2026-05-24:** URL bazında dedupe eklendi; ana görsele tıklama galeri içinde döngüsel ilerliyor. Lightbox ayrı büyütme butonuna taşındı.

- [X] **11. Stoğu tükenenleri gizle + 6 ay yenilenmeyenleri sil** (AGENTS.md Görev 6)
  - Public catalog query'lerinde `stock_quantity > 0` filtresi (zaten
    "resimsizleri gizle" pattern'i commit 6d9b6c31'de var, benzer yaklaşım).
  - Scheduled command: `products.updated_at < NOW() - 6 months` olanları
    soft-delete (deleted_at set). Manuel review için admin'de "stale" filtresi.
  - **Codex 2026-05-24:** `ProductVariant::publiclySellable()` artık `stock_quantity > 0` istiyor; public ürün/kategori/store detay kapsamları buna göre daraldı. `products:prune-stale` komutu ve Pazar 03:00 Europe/Istanbul schedule eklendi. Canlı dry-run: `No stale products older than 6 month(s) found.`

- [X] **12. Header kategori click performansı** (AGENTS.md Görev 7)
  - Üst bar kategori tıklamaları geç tepki veriyor. Profil:
    Next.js route cache, React lazy load, kategori list API'sinin yanıt süresi.
  - Olası fix: kategori meta'yı SSG/ISR ile cache, client navigation prefetch.
  - **Codex 2026-05-24:** header kategori/menu linklerine explicit `prefetch` eklendi; kategori API sorgusu aggregate join + 10 dk backend cache ile hızlandırıldı. Canlı ölçüm: sıcak `product-category/list` **262-315ms**.
  - **Codex 2026-08-13 CANLI:** frontend kategori limiti 500 → 1000; kategori filtreleri tüm derinliklerde descendant-aware; mobil drawer gerçek kategori ağacına geçirildi. 75 yanlış root kanonik spor ağacına bağlandı, 14 `&gt;` adı temizlendi, duplicate `kadin-giyim` pasife alındı. Root sayısı 147 → 72. Kategori cache HIT TTFB **0.238 sn**; `/tr/kategori/spor-beslenmesi` API/UI toplamı **2.940** olarak eşitlendi. Canlı doğrudan deploy edildi (PR yok).

- [X] **13. Tüm Ürünler section: kategori rotation random** (AGENTS.md Görev 8)
  - "Tüm ürünler" listesinde her sayfa yüklemesinde **farklı kategoriyle başla**
    (random seed ya da rotating cursor).
  - Hedef: kullanıcı her gelişte farklı içerik görsün, "hep aynı ürünler"
    hissi gitsin. Kategoriler içinde de hafif shuffle olabilir.
  - **Codex 2026-05-24:** anasayfa all-products infinite query saatlik deterministic kategori seed'i ile başlıyor; aynı saat içinde SEO/cache stabil, saat değişince öne çıkan kategori değişiyor.

## 🧹 Kapanmayan Teknik Borç

- [X] **Arama + katalog güvenlik paketi canlı (Codex 2026-08-13).**
  - 14.996 ürün Türkçe karakterlerden bağımsız `search_text` alanına yeniden indekslendi; `dambil/dumbbell/dumbell`, `kreatin/creatine`, `nutrent/nutrend` gibi sorgular eşleniyor.
  - Sıfır sonuç ekranı mobil/masaüstünde popüler ürün öneriyor; tekrar eden boş aramalar günlük olarak birincil site yöneticisi Engin Eser'e raporlanıyor, Orhan Güzel'e yönlendirilmiyor.
  - Canlı smoke: `dumbell` 50 sonuç, `koşu bandı` ve `kosu bandi` 9 sonuç, `kreatin` ve `creatine` 122 sonuç.
  - 6.410 düşük kaliteli kayıt vitrin/reklam kalite kapısından geçirildi; mevcut 10 ana sayfa vitrini etkilenmedi.

- [~] **Scraper fail-closed ve üç kaynak kurtarma (Codex 2026-08-13).**
  - Bayat kaynak stokları otomatik sıfırlanıyor; pasif/soft-delete kaynakların tarihsel varyant stoğunu yanlışlıkla karantinaya alma açığı dry-run'da yakalanıp giderildi.
  - Compex düzeldi: 163 ürün, 138 stokta; 160 mapping güncellendi ve kaynak yeniden açıldı.
  - ProteinAVM ve eProtein tam taraması canlı arka planda devam ediyor; tamamlanana kadar eski 774 stok kaydı satışa kapalı kalıyor.
  - Kök neden: tarayıcı servisinde `network_idle=true` analitik/socket istekleri nedeniyle sahte 500 üretiyordu. `false` + üç deneme/backoff yapıldı.
  - Protein7 ve Swan pasif/soft-delete mağaza oldukları için gereksiz günlük cron'dan çıkarıldı; fail-closed stok okuyan Herbinatura yeniden günlük zincire alındı.

- [X] **Ödeme ve sepet işletme denetimi canlı (Codex 2026-08-13).**
  - Son 30 gün: 7 ücretli sipariş; eksik işlem referansı, mükerrer referans, sıfır tutar ve paket/tutar uyuşmazlığı 0.
  - Iyzico/stok/session/runtime ödeme başarısızlıkları sunucu funnel'ına neden koduyla yazılıyor.
  - Son 30 gün terk sepet kapsamı: 66 e-posta eksik, 14 pazarlama izni yok, 1 misafir kimliği yok; izinsiz müşteriye otomatik mesaj gönderilmiyor.
  - 73 ürün canlı çekirdek/kahraman katalog seçildi. Piyasa fiyat verisi olmadığı için reklam uygunluğu güvenli biçimde 0 bırakıldı.

- [~] **Büyüme ve dönüşüm raporu — kodlanabilir altyapı tamamlandı (2026-08-13)**
  - Sipariş atribüsyonu, test satış izolasyonu, doğrulanmış/dedupe purchase, cihaz funnel'ı ve ölçüm sağlık raporu eklendi.
  - Kahraman katalog, katalog/mağaza kalite skoru, piyasa fiyat endeksi, reklam uygunluk kapısı ve admin ticaret panosu eklendi.
  - Public response cache + invalidation, store eager-load kaldırma ve flash ürün sellability filtresi eklendi.
  - Kargo SLA/admin alarmı, ödeme mutabakat alarmı, güvenli terk sepet A/B/frequency-cap ve yenileme e-postası eklendi.
  - Test müşteri/cüzdan işlemi exact-email + dry-run komutuyla güvenli hale getirildi; canlı finansal veri otomatik değiştirilmedi.
  - Test: PHP Unit 10/10, iki Next.js production build, TypeScript, migration `--pretend`, Playwright desktop/mobile render geçti.
  - **Codex 2026-08-13 CANLI:** iki migration batch #32 olarak yedek + `--pretend` sonrası uygulandı; migration ve kategoriye bağlı backend/frontend kodu canlıya alındı. DB yedeği 11.07 MB ve kategori geri dönüş yedeği `storage/app/category-taxonomy-backups/category-taxonomy-20260813-175533.json`.
  - **Kalan:** piyasa fiyat CSV'si, test hesap e-postası ve reklam/operasyon kararları.
  - Ayrıntılı teslim ve canlı kapı: `docs/Sportoonline_90_Gunluk_Detayli_Checklist_2026-08-13.md`.

- [X] Checkout harita akışı: Places hatasını sessiz yutuyor + city/district zorunlu değil (D adımı). → Codex: UI uyarı + city/district zorunluluk + backend 422 eklendi.
- [X] admin-POS / seller / seller-POS fatura+detay bileşenlerinde adres hâlâ eski dağınık formatta. → Codex: ortak tek satır adres formatı uygulandı.
- [X] `InvoiceResource.php:23` `round(null)` DEPRECATED notice. → Codex: nullable tutarlar güvenli round edildi.
- [X] **Stok iadesi fail-open açığı kapatıldı (Codex 2026-08-13 CANLI).**
  - Denetimde checkout + ödeme + 30 dk post-order kontrol zincirinin çalıştığı,
    ancak `timeout/no_signal` sonucunun satışa izin verdiği doğrulandı. Compex
    order #192 ürünü kaynakta doğrulanamadan geçmiş ve sonradan stok 0 olmuştu.
  - `CheckoutStockVerifier` artık kaynak mapping'i olan üründe stok sinyali
    kesin değilse `ok=false` döndürüyor; frontend, Iyzico ödeme başlatma ve admin
    approval altyapı hatasında da fail-closed. Canlı test: Compex product #4694
    `no_signal → bloke`, Ceysport product #6216 `in_stock → geçti`.
- [X] **Her scraper için zorunlu kategori sözlüğü (Codex 2026-08-13 CANLI).**
  - `ScraperSourceRegistry` içindeki 31/31 kaynak `source_category_mappings.php`
    ile kanonik kategoriye bağlandı. Registry dışı/politikasız kaynak importu
    başlamadan duruyor; scraper metninden yeni kategori/root oluşturma kaldırıldı.
  - Compex 163 ürün dry-run: 8 kaynak etiketi `Fitness & Egzersiz` / `Fizik
    Tedavi` dallarına eşlendi; root sayısı **72 → 72**, yeni kategori yok.
- [X] `.gitignore` + `CLAUDE.md` (mail log hatırlatması) commit (commit 6069eda8).

> **2026-05-23 22:55 UTC — Tüm teknik borç ve Codex 4 görevi CANLI DEPLOY:**
> 7 commit `origin/main` 8d0d973c'ye push'landı. VPS: `git pull` + `php artisan
> migrate` (Geliver column) + cache clear. Admin-panel rsync deploy + PM2
> restart. Customer-web npm build + PM2 restart (sitemap force-dynamic fix dahil).
> Smoke test: ana sayfa 200, checkout 200, ürün 200, Geliver endpoint 401 (auth).

## 🏗️ Claude Code (mimar) Devam Eden

- [X] **Maraton full catalog haftalık cron** — `run-maraton-full.sh` + cron Pazar 06:00 UTC = 09:00 TR.
- [X] **Powertec Cloudflare bypass araştırıldı** — VPS IP de 403 (CF challenge), site sahibinden whitelist gerek. Açık not.
- [X] **proteinavm retry bitiş + import** — Canlı doğrulama: store #68 için 279 approved ürün, 279 mapping, 279 görsel.
- [X] **Yarın 05:00 TR ilk full cron run takibi** — 27 scraper günlük + Pazar 09:00 TR Maraton full.
  - **Codex 2026-05-24:** Günlük cron çalışıyor; 2026-05-24 logunda EYB sync temiz (`2886 unchanged`, hata yok), ProteinAVM uzun koşu devam ediyor. Maraton weekly cron script eksikliği düzeltildi ve deploy edildi.
- [X] **yesilmarka 4 ürün incelemesi** — dedicated mağaza mı / musclepump altında mı (kullanıcı kararı).
  - **Codex 2026-05-24:** Scraper bilinçli olarak sadece breadcrumb'da `Sporcu Besinleri` geçen ürünleri alıyor. Canlı JSON 4 ürün içeriyor: Creatine, Protein Shaker 400ml, Whey Protein Tozu, BCAA 4:1:1. Mapping `source_name=yesilmarka` store #33 `Sporcu Besinleri` altında 4 kayıt. Teknik sorun görünmüyor; kalan karar ürünlerin ayrı `Yeşilmarka` mağazasına taşınıp taşınmayacağı.
  - **Karar uygulandı:** Yeşilmarka ayrı mağaza oldu: store #73. 4 ürün ve mapping yeni store'a taşındı; customer-visible store scope doğrulaması `1`.

## 🔔 Tarihli Hatırlatma

- [X] ~2026-05-22: sipariş mail logları okundu. Tek hata: 2026-05-15'te
  `createOrderNotification` — iptal edilen Order #105 için mağaza bildirimi
  insert'i `notifiable_id` null patlamış. **Düzeltildi**:
  `OrderManageNotificationService::notifyStore` artık `store?->seller?->id`
  null ise bildirim oluşturmuyor. SMTP/mail gönderimi sağlıklı.

## Blog yazarı profilleri ve eşleştirme (Codex 2026-10-03)

- [~] Ürün yazarı kaydını blog yazısına `author_id` ile bağlama, mevcut Engin Eser atfını migration ile taşıma, yazar menüsünü Blog > Blogs altına alma ve profil/sosyal alanlarını ekleme. Kod ve SQLite migration testi hazır; PR: eklenecek. Canlı migration, deploy ve tarayıcı kabulü henüz yapılmadı.

## Sadakat yönetimini birleştirme — 2026-11-09

- [X] `/admin/loyalty` altında ortak başlık ve iki sekme: Sadakat Puanları / Ayarlar.
- [X] Ayarlar sekmesi `/admin/loyalty/settings`; eski `/admin/system-management/loyalty-settings` locale korunarak yönlenir.
- [X] Menü tek Sadakat Yönetimi bağlantısına indirildi; puan işlemleri ve ayar formu korundu.
- [~] Üretim derlemesi, canlı yayın, masaüstü/mobil sekme ve eski adres kontrolü.
