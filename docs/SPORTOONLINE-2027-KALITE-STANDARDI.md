# Sportoonline 2027 — Kurumsal Kalite ve Dijital Mükemmellik Standardı

> **Kapsam:** Bu belge, Sportoonline (`quickecommerce`) ekosistemindeki tüm yeni geliştirme, tasarım, entegrasyon ve operasyon görevleri için bağlayıcı kalite standardını ve yayın öncesi kabul kapılarını tanımlar. Mevcut Laravel uygulaması, MySQL şeması, aktif satıcı/müşteri verileri ve canlı ödeme entegrasyonları korunur; paralel sistem kurulmaz.

## 1. Zorunlu 4 Görev Sorusu

Her yeni geliştirme veya tasarım görevine başlamadan önce şu 4 sorunun yanıtı yazılı olarak tanımlanır:
1. **Mevcut sistemin hangi eksiği gideriliyor?** (Ölçüm, hata kaydı veya denetim maddesi)
2. **Müşteri veya satıcı deneyimi nasıl iyileşiyor?** (Somut kullanıcı akışı)
3. **Güvenlik, performans ve ölçeklenebilirliğe etkisi nedir?** (Yetki, KVKK, sorgu maliyeti, önbellek)
4. **Başarı hangi ölçülebilir kriterle doğrulanacak?** (Test, HTTP durumu, KPI eşiği)

## 2. Sekiz Kalite Alanı ve Ölçülebilir Kabul Kriterleri

| Alan | Ölçülebilir Kabul Kriteri |
| --- | --- |
| **1. Görsel Tasarım & UX** | Mobilde (`375px`) yatay taşma `0`; erişilebilirlik kontrastı ≥ `4.5:1`; Lighthouse Accessibility ≥ `90`; tutarlı çok satıcılı pazaryeri marka dili. |
| **2. Güven & Şeffaflık** | Canlı ödeme geçitleri yalnız `status=1 AND is_test_mode=0`; tüm Footer/yasal linkler `HTTP 200` (veya tek kanonik `301 → 200`); ETBİS yalnız resmî `etbis.ticaret.gov.tr/tr/SiteSorgulama` linki (02.09.2025 sonrası karekod yasak); kanıtsız rozet/sayı `0`. |
| **3. Müşteri Deneyimi** | Ödeme öncesi kargo + iade + sözleşme bağlantıları açık; sipariş sonrası takip bağlantısı otomatik; tek kanonik politika URL'leri. |
| **4. Satıcı Deneyimi** | Yeni satıcı onaylarında kimlik/iletişim/vergi bilgisi eksiksiz (`%100`); "Doğrulanmış Satıcı" rozeti yalnız belge onaylı mağazalarda. |
| **5. Kurumsal Operasyon** | Kritik admin eylemleri denetim kayıtlı; MCP yazma yetkisi açık onay olmadan kapalı; kurumsal iletişim ve bildirim hatları izlenir. |
| **6. Teknik Kalite** | Tek kaynak `origin/main` = canlı `REVISION`; kırık sembolik link `0`; yerel NVMe derleme hatasız; `php -l` + ilgili PHPUnit testleri yeşil. |
| **7. Veri & Entegrasyon** | Ödeme, kargo ve scraper akışları idempotent ve izlenebilir; taksit/vade bilgisi yalnız canlı ödeme sağlayıcısının gerçek sorgusuna dayanır. |
| **8. Marka & Büyüme** | "Doğrulanmış Alışveriş" yorum rozeti yalnız `reviews.order_id IS NOT NULL` kayıtlarında; yapay metrik/yorum üretimi yasak. |

## 3. Kanıt Olmadan Kullanılamayacak İfade ve Rozetler

- Pasif (`status=0`) veya test modundaki (`is_test_mode=1`) ödeme yöntemleri (ör. kapıda ödeme, havale, test modundaki sanal POS logoları).
- ETBİS QR / karekod görseli.
- Belge onayı bulunmayan satıcıya "Doğrulanmış / Yetkili Satıcı" rozeti.
- Gerçek `order_id` eşleşmesi olmayan yoruma "Doğrulanmış Alışveriş" etiketi.
- Ölçülmemiş müşteri/satıcı sayıları, yapay garanti veya doğrulanmamış sertifika/ödül rozetleri.

## 4. Yayın Öncesi Zorunlu Kontrol Listesi (Release Gate)

- [ ] Değişiklikler temiz dalda geliştirildi ve `origin/main` üzerine alındı.
- [ ] Yerel NVMe üzerinde `customer-web-nextjs` ve (değiştiyse) `admin-panel` sıfır hatayla derlendi.
- [ ] `backend-laravel` için `php -l` ve etkilenen PHPUnit testleri geçti.
- [ ] Canlı `/api/v1/payment-gateways` yanıtında `is_test_mode=1` kayıt yok.
- [ ] Tüm Footer, yasal sayfa ve KVKK/Çerez bağlantıları `HTTP 200` (veya tek kanonik `301 → 200`) döndü.
- [ ] Mobil ve masaüstü görünümde konsol hatası ve `404` statik dosya yok.
- [ ] `REVISION` güncel, `php8.5-fpm`, PM2 ve Nginx sağlıklı.
