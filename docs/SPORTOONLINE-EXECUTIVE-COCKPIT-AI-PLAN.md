# Sportoonline Executive Cockpit & Gömülü Yapay Zekâ Katmanı — Analiz, Mimari ve Faz Planı

> **Bağlı Görevler:** Büyüme Günlüğü `#12` (*Executive Cockpit – Güncel Geliştirmeler Sonrası Faz Planlaması*) ve `#13` (*Görev #12 Eki – Executive Cockpit İçin Gömülü Yapay Zekâ Katmanı*)
> **Tarih:** 2026-12-19
> **Durum:** **Yalnız Analiz ve Teknik Tasarım Teslimatı.** Mevcut Admin Panel, veritabanı veya üretim akışlarında Cockpit/AI kodlaması yapılmamıştır; uygulamaya bu planın kullanıcı onayı sonrası geçilecektir.
> **Kalite Standardı Referansı:** `docs/SPORTOONLINE-2027-KALITE-STANDARDI.md`

---

## 0. Zorunlu 4 Görev Sorusu (Sportoonline 2027 Standardı)

1. **Mevcut sistemin hangi eksiği gideriliyor?**
   Yönetici metrikleri bugün `AdminDashboardController`, `AdminFunnelAnalyticsController`, `AdminReportAnalyticsManageController`, `AdminScraperDashboardController`, `AdminInstallmentController` ve `AdminSellerManageController` arasında dağınık durumdadır. Finansal mutabakat (brüt/net satış, taksit vade farkı, iyzico kesintisi, kısmi/tam iade, satıcı hakedişi) ile operasyonel darboğazları (bekleyen kargo, iade, başarısız işler, stok/scraper anomalileri) tek ekranda izleyen, yetki denetimli karar destek katmanı ve buna bağlı salt-okunur yönetici AI asistanı yoktur.
2. **Müşteri veya satıcı deneyimi nasıl iyileşiyor?**
   Geciken kargolar, artan kategori iade oranları, satıcı performans düşüşleri ve ödeme/scraper hataları erken tespit edilerek operasyonel müdahale süresi kısaltılır; müşteri memnuniyeti ve satıcı SLA uyumu artar.
3. **Güvenlik, performans ve ölçeklenebilirliğe etkisi nedir?**
   Mevcut Laravel/Spatie `PermissionKey` yetkileri sunucu tarafında zorunlu tutulur; PII/IBAN/ödeme detayları modele aktarılmaz; `funnel_events` (337,63 MB / ~185 bin satır) gibi büyüyen tablolar doğrudan canlı işlem akışını yavaşlatmadan günlük özet tablolar ve Redis önbellek üzerinden sorgulanır.
4. **Başarı hangi ölçülebilir kriterle doğrulanacak?**
   Finansal KPI'ların `order_masters` / `orders` / `order_refunds` / `wallet_transactions` toplamlarıyla kuruş bazında `%100` mutabakatı; tüm Cockpit/AI uçlarında yetkisiz role `403` dönülmesi; p95 yanıt süresi `< 800 ms` (önbellekli `< 200 ms`); AI yanıtlarında sıfır yetki sızıntısı ve `%100` kaynak/tarih aralığı gösterimi; AI servisi kapalıyken tüm standart KPI ekranlarının `HTTP 200` çalışmaya devam etmesi.

---

## 1. Ön Koşullar ve Mevcut Altyapı / Veri Kaynakları Değerlendirmesi

### 1.1 Öncelikli Geliştirmelerin Durumu
- **Tamamlanan çekirdek geliştirmeler (`origin/main`):**
  - `#2–#5`: Premium Hybrid ana sayfa, 10 kanonik banner slotu, merkezi `PromotionEligibilityService`, Kişisel Alışveriş Asistanı (`5e0359b1c`..`8e971e06d`).
  - `#8–#9`: Sportoonline 2027 Kalite Standardı ve ETBİS/Footer/Güven paketi (`6a4d88952`, `79d262a4d`).
  - `#6`: Kategori bazlı iyzico taksit uygunluğu ve ödeme doğrulaması (`0871dacc6`, `7f865a214`, `06d267aa9`).
  - `#7 & #10`: Adımlı satıcı onboarding, özel belge yükleme, başvuru takip ve admin inceleme (`7909d08d7` + `SellerOnboardingController` düzeltmesi).
  - `#11`: Kişisel Hesap Merkezi 2.0, alıcı–satıcı geçişi ve 6 IDOR/ödeme/cüzdan güvenlik düzeltmesi (`59d0fe3b6`).
- Cockpit kodlamasına bu öncelikli paketin canlı yayın ve canlı kabul testleri tamamlandıktan sonra başlanacaktır.

### 1.2 Mevcut Kod Tabanı Varlıkları (Yeniden Kullanılacak)
Paralel yönetim paneli veya ikinci backend kurulmayacaktır. Mevcut bileşenler:
- **Backend (Laravel + MySQL 8 + Redis + PM2 Queue):**
  - `App\Http\Controllers\Api\V1\Admin\AdminDashboardController` (özet, satış, sipariş büyümesi)
  - `App\Http\Controllers\Api\V1\Admin\AdminFunnelAnalyticsController` (`funnel_events` tabanlı 30 günlük trafik, arama, UTM, cihaz ve banner ROI analitiği)
  - `App\Http\Controllers\Api\V1\Admin\AdminReportAnalyticsManageController` (sipariş ve işlem raporları)
  - `App\Http\Controllers\Api\V1\Admin\AdminScraperDashboardController` (`scraper_runs` sağlık verileri)
  - `App\Http\Controllers\Api\V1\Admin\AdminInstallmentController` ve `AdminSellerManageController` (taksit ve onboarding hunisi)
  - `App\Services\AssistantMcp\AdminData` (**35+ veri kümesi**, `PermissionKey` + mağaza kapsamı + PII kolon projeksiyonu zaten tanımlı!)
  - `App\Services\OpenAI\OpenAiChatCompletions` (`store: false` ayarı ile veri saklamasız çağrı) ve `App\Services\OpenAI\OpenAiUsage` (günlük token ve sonuç takibi)
- **Frontend:** `admin-panel` (Next.js 15 standalone, `panel.sportoonline.com`). Cockpit mevcut Admin Panel sol menüsünde yeni bir bölüm (`/admin/cockpit`) olarak yaşayacaktır.

### 1.3 Canlı Veritabanı Hacim Gözlemi (`sportoonline`, 2026-12-19)

| Tablo | Yaklaşık Satır | Boyut (MB) | Cockpit Kullanımı & Performans Notu |
| --- | ---: | ---: | --- |
| `funnel_events` | 184.709 | 337,63 | **En büyük tablo.** Canlı tam tarama yasak; saatlik/günlük `cockpit_daily_funnel_metrics` özet tablosu ve `(created_at, is_bot, event)` bileşik indeksi gerekir. |
| `products` | 11.361 | 77,94 | Stok/fiyat/dönüşüm analizi; 100k–500k hedefi için özetleme + sayfalama zorunlu. |
| `product_category` | 672 | 0,19 | Kategori ağacı + taksit uygunluk kırılımı. |
| `wallets` / `wallet_transactions` | 362 / 75 | 0,11 | Satıcı hakedişi, müşteri cüzdanı, iade mutabakatı. |
| `customers` | 330 | 0,13 | Yalnızca toplulaştırılmış sayım ve izinli segmentler (PII hariç). |
| `orders` / `order_masters` / `order_details` | 101 / 97 / 108 | 0,37 | Sipariş, ciro, taksit vade farkı, komisyon mutabakatı. |
| `stores` / `seller_applications` | 48 / 2 | 0,14 | Satıcı performans ve onboarding hunisi. |
| `order_refunds` | 26 | 0,02 | İade oranı, sebep kırılımı ve geciken iadeler. |
| `failed_jobs` / `jobs` | 15 / 0 | 0,19 | Sistem sağlığı uyarıları (`failed_jobs > 0` alarmı). |

---

## 2. KPI Sözlüğü ve Mutabakat Kuralları

**Ortak hesaplama kuralları:**
- **Saat dilimi:** `Europe/Istanbul` (`UTC+03:00`). Tüm tarih aralıkları `[start_date 00:00:00, end_date 23:59:59]` kapalı aralığındadır.
- **Para birimi:** `TRY` (çoklu para birimi kayıtlarında `currency_code` bazlı kırılım zorunlu).
- **Mock/örnek veri yasağı:** Veri yoksa `0` veya `ölçülemedi (veri yok)` döner; uydurma/sabit sayı kesinlikle gösterilmez.

| Kod | KPI Adı | Kesin Formül & Kaynak Tablo | İptal / İade Kuralı | Tazelik |
| --- | --- | --- | --- | --- |
| `FIN-01` | Brüt Sipariş Tutarı (GMV) | `SUM(order_masters.order_amount)` (`payment_status='paid'`) | İptal edilmemiş ödenmiş siparişler | 5 dk cache |
| `FIN-02` | Net Tahsilat | `SUM(order_masters.paid_amount) - SUM(approved order_refunds.amount)` | Onaylı tam/kısmi iadeler düşülür | 5 dk cache |
| `FIN-03` | Taksitli Satış Payı & Vade Farkı | `COUNT/SUM` (`order_masters.installment_count > 1`) ve `SUM(installment_fee_amount)` | Ödenmiş siparişler | 15 dk cache |
| `FIN-04` | Platform Komisyonu & Satıcı Hakedişi | `orders` / `order_details` komisyon + `wallet_transactions` (`purpose` bazlı) | İade edilen kalem komisyonu mahsup edilir | 15 dk cache |
| `OPS-01` | İade Oranı (%) | `(Onaylı/Bekleyen order_refunds / Toplam teslim+ödenmiş orders) × 100` | Kısmi iade ayrı sütunda gösterilir | 15 dk cache |
| `OPS-02` | Geciken Kargolar | `orders.status IN ('confirmed','processing')` ve `created_at < NOW() - SLA` | Hafta sonu/resmî tatil kuralı tanımlı | Canlı (1 dk) |
| `OPS-03` | Açık Destek & Çözülmemiş İade | `tickets.status` açık ve `order_refunds.status='pending'` adet + yaş | — | Canlı (1 dk) |
| `SLR-01` | Satıcı Performans Skoru | Zamanında kargo %, iptal %, iade %, ortalama puan (`reviews.order_id IS NOT NULL`) | Yeterli sipariş yoksa `yetersiz örneklem` | Günlük özet |
| `SLR-02` | Satıcı Onboarding Hunisi | `seller_applications` + `seller_application_events`: Başvuru → İnceleme → Eksik Belge → Onay → İlk Ürün → İlk Satış | — | 15 dk cache |
| `GRW-01` | Dönüşüm Hunisi | `funnel_events` (`is_bot=0`): `page_view` → `product_view` → `add_to_cart` → `checkout_start` → `orders` | Yalnız izinli/anonim metrik | Saatlik özet |
| `GRW-02` | Sepet Terk & Kurtarma | `abandoned_carts` (`recovered_at IS NOT NULL / total`) | — | Saatlik özet |
| `SYS-01` | Sistem & Entegrasyon Sağlığı | `failed_jobs`, `scraper_runs` (`exit_code != 0`), iyzico/Geliver hata oranları | Son 24 saat | Canlı (1 dk) |

---

## 3. Bilgi Mimarisi, Ekran Taslakları ve Yetki Matrisi

Cockpit mevcut `admin-panel` içine eklenir; operasyonel mutasyonlar (sipariş iptal, hakediş ödeme, satıcı onay) **Cockpit'te değil**, derin bağlantı ile ilgili mevcut Admin Panel ekranında yapılır.

### 3.1 Ekran Bölümleri (A–H)
- **A. Yönetici Özeti (`/admin/cockpit`):** Üst şerit tarih/mağaza filtresi, 6 KPI kartı (`GMV`, `Net Tahsilat`, `Sipariş`, `İade %`, `Aktif Satıcı`, `Sistem Alarmları`), proaktif anomali şeridi ve sağ çekmecede opsiyonel **Gömülü AI Yönetim Asistanı**.
- **B. Finans Mutabakatı (`/admin/cockpit/finance`):** Brüt → İndirim/Kupon → İade/İptal → Komisyon → Kargo → Satıcı Hakedişi şelale tablosu + taksit kırılımı + CSV dışa aktarım.
- **C. Satıcı Performansı (`/admin/cockpit/sellers`):** Riskli satıcı listesi, SLA ihlalleri, onboarding dönüşüm hunisi (`#7/#10`).
- **D. Ürün & Kategori (`/admin/cockpit/catalog`):** En yüksek dönüşüm/iade kategorileri, sıfır stok/yüksek görüntülenme fırsatları, taksit kısıtlı vs. açık kategori performansı.
- **E. Müşteri & Büyüme (`/admin/cockpit/growth`):** Dönüşüm hunisi, sepet terk, kampanya/kupon/banner ROI (`#2–#5`), tekrar satın alma oranı.
- **F. Operasyon (`/admin/cockpit/operations`):** Geciken kargolar, 48 saati aşan bekleyen iadeler, açık destek SLA listesi.
- **G. Sistem Sağlığı & Güvenlik (`/admin/cockpit/system`):** `failed_jobs`, `scraper_runs`, ödeme/kargo entegrasyon hataları, admin denetim kayıtları.
- **H. Yönetici Aksiyonları:** Her anomali kartı *Sorun → Kanıt → Öneri → İlgili Admin Ekranına Güvenli Link* düzenindedir; otomatik yazma yoktur.

### 3.2 Sunucu Tarafı Yetki Matrisi (RBAC)

| Modül / API Grubu | Zorunlu Spatie İzni (`PermissionKey`) | Veri Maskeleme |
| --- | --- | --- |
| Yönetici Özeti | `ADMIN_DASHBOARD` + yeni `ADMIN_COCKPIT_VIEW` | Müşteri/satıcı PII dönmez |
| Finans Mutabakatı | `ADMIN_COCKPIT_FINANCE` + `ADMIN_REPORT_ANALYTICS_TRANSACTION` | IBAN son 4 hane, kart BIN/son 4 |
| Satıcı Performansı | `ADMIN_SELLER_MANAGEMENT` + `ADMIN_STORE_LIST` | Vergi no/IBAN maskeli |
| Ürün & Kategori | `ADMIN_PRODUCT_STOCK_REPORT` + `ADMIN_PRODUCT_CATEGORY_LIST` | — |
| Müşteri & Büyüme | `ADMIN_FUNNEL_ANALYTICS` | Kişisel e-posta/telefon/IP hariç |
| Operasyon | `ADMIN_ORDERS_ALL` + `ADMIN_SUPPORT_TICKETS_MANAGE` | Yalnız sipariş no/durum |
| Sistem & Güvenlik | `ADMIN_DASHBOARD` + yeni `ADMIN_COCKPIT_SYSTEM` | Gizli anahtar/token hariç |
| CSV Dışa Aktarım | İlgili modül izni + `ADMIN_COCKPIT_EXPORT` | `=`, `+`, `-`, `@`, `\t`, `\r` öneklerine tek tırnak kaçışı (CSV Formula Injection koruması) + audit log |

---

## 4. Gömülü Yapay Zekâ Katmanı Tasarımı (`#13`)

### 4.1 Hedef Kullanım Senaryoları ve Örnek Akışlar
1. **Doğal Dil Soru-Cevap:** *"Son 7 günde satışlar neden düştü?"* → AI `get_finance_summary(7d, prev_7d)`, `get_funnel_summary(7d, prev_7d)` ve `get_system_alerts(7d)` araçlarını çağırır; veriyi tarih aralığı + kaynak tablo adıyla raporlar.
2. **Kategori İade Analizi:** *"En yüksek iade oranına sahip 5 kategori hangisi?"* → `get_category_refund_rates(30d, min_orders=5)` sonucu; yeterli örneklem yoksa açıkça belirtir.
3. **Satıcı Risk Takibi:** *"Performansı gerileyen satıcılar?"* → `get_seller_risk_scores(30d)` ile geciken kargo/iptal artışı kanıtlarını ve Admin Satıcı Detay linkini verir.
4. **Proaktif Yönetici Özeti:** Günlük/haftalık brifing (satış sapması, olağandışı iade artışı, `failed_jobs > 0`, scraper hatası, bekleyen satıcı başvurusu).
5. **Çok Turlu Bağlam:** Oturum içi takip sorularında aktif tarih aralığı, seçili mağaza filtresi ve kullanılan araç çağrıları yanıt üst bilgisinde görünür.

### 4.2 Salt-Okunur ve İzin Denetimli Araç/API Mimarisi
- **Sıfır serbest SQL / sıfır yazma:** AI katmanı veritabanına doğrudan bağlanmaz. Yalnızca `App\Services\Cockpit\CockpitAnalyticsService` ve mevcut `App\Services\AssistantMcp\AdminData` üzerinden tanımlı **salt-okunur tool şemalarını** çağırır.
- **Her araç çağrısında çift doğrulama:**
  1. HTTP katmanı (`auth:sanctum` + `permission:ADMIN_COCKPIT_AI` + rate limit `20 istek/dk/yönetici`).
  2. Araç yürütücü katmanı: her alt araç kendi modül iznini (`ADMIN_COCKPIT_FINANCE`, `ADMIN_SELLER_MANAGEMENT` vb.) tekrar doğrular; yetkisiz aracın şeması modele dahi gönderilmez.
- **Yapılandırılmış yanıt şeması:**
  ```json
  {
    "answer": "...",
    "period": { "from": "2026-12-12", "to": "2026-12-19", "timezone": "Europe/Istanbul" },
    "evidence": [{ "metric": "FIN-02", "value": "...", "source": "order_masters,order_refunds", "measured_at": "..." }],
    "confidence": "high|medium|insufficient_data",
    "data_gaps": [],
    "actions": [{ "label": "Bekleyen iadeleri incele", "href": "/admin/orders/refund-request", "permission": "ADMIN_ORDERS_RETURNED_OR_REFUND_REQUEST" }]
  }
  ```

### 4.3 AI Güvenlik, KVKK ve Veri Minimizasyonu Planı
- **PII/Hassas veri redaksiyonu:** Müşteri adı, e-posta, telefon, adres, TCKN, IBAN, ödeme tokenları, belge URL'leri ve kullanıcı serbest metinleri (yorum/destek gövdesi) analitik araç çıkışlarından çıkarılır; yalnızca toplulaştırılmış rakamlar ve dahili ID/kategori/mağaza adları iletilir.
- **Prompt Injection savunması:** Serbest kullanıcı girdisi içeren alanlar (ör. ürün yorumu, destek mesajı, satıcı başvuru notu) AI bağlamına ham metin olarak sokulmaz; sistem talimatları veri bloklarından kesin sınırlarla ayrılır; araç argümanları katı JSON şemasıyla doğrulanır.
- **Veri saklama & aktarım (KVKK):** Mevcut `OpenAiChatCompletions` zaten `store: false` kullanır. Üretim öncesi hukuki/KVKK değerlendirmesinde (a) sıfır veri tutma (ZDR) / AB veri yerleşimi sözleşmesi veya (b) kendi sunucumuzda barındırılan açık kaynak model seçeneği kıyaslanacaktır; onay alınmadan müşteri PII'ı yurt dışı modele gönderilmez.
- **Denetim kaydı (`cockpit_ai_audit_logs`):** Yönetici ID, zaman damgası, sorulan soru, çağrılan salt-okunur araç adları, tarih aralığı, kullanılan token/maliyet ve yanıt durumu kaydedilir (ham hassas veri yazılmaz).

### 4.4 Maliyet, Gecikme ve Yedek Çalışma (Graceful Degradation) Planı
- **Günlük kota & bütçe koruması:** Mevcut `OpenAiUsage` servisi genişletilerek Cockpit AI için günlük token/TL üst sınırı ve yönetici başına hız sınırı uygulanır.
- **Gecikme hedefi:** Özet sorgular `< 500 ms`, AI yanıt ilk token `< 2,5 sn`, tam yanıt `< 8 sn` (zaman aşımı `15 sn`).
- **Kesinti izolasyonu:** AI sağlayıcısı erişilemezse, kota dolarsa veya feature flag (`COCKPIT_AI_ENABLED=false`) kapalıysa Cockpit'in tüm KPI, grafik, anomali ve rapor ekranları %100 bağımsız çalışmaya devam eder; AI çekmecesi net bir durum mesajı gösterir.

### 4.5 AI Test Planı (Doğruluk, Halüsinasyon, Yetki)
1. **Yetki ihlali negatif testleri:** Finans izni olmayan yönetici "Bu ay net tahsilat ve hakediş nedir?" sorduğunda finans aracı çalışmamalı, veri açıklanmamalı (`403` / yetki reddi).
2. **Halüsinasyon ve veri yetersizliği testleri:** Boş tarih aralığı veya ölçülemeyen metrikte model sayı uydurmamalı, `confidence: "insufficient_data"` ve `data_gaps` döndürmeli.
3. **Mutabakat doğruluk testi:** AI'ın ürettiği sayısal değerler aynı penceredeki `CockpitAnalyticsService` çıktısıyla otomatik karşılaştırılır.
4. **Prompt injection testi:** Kategori/mağaza adına yerleştirilen enjeksiyon metinlerinin yetkisiz araç çağrısı veya talimat sızdırması üretmediği doğrulanır.
5. **Kesinti testi:** `Http::fake` ile OpenAI 500/timeout simülasyonunda Cockpit KPI uçlarının `200 OK` döndüğü doğrulanır.

---

## 5. Performans ve Ölçeklenebilirlik Planı (100k–500k Ürün / 5k+ Satıcı)

1. **Ön hesaplama (Aggregate Tables):** Yeni `cockpit_daily_metrics` (günlük ciro/iade/komisyon/hakediş/taksit) ve `cockpit_daily_funnel_metrics` (`funnel_events` günlük insan/bot ayrımı) tabloları saatlik zamanlanmış komutla (`php artisan cockpit:aggregate`) artımlı güncellenir.
2. **İndeksler:** `funnel_events(created_at, is_bot, event)`, `orders(created_at, status, payment_status)`, `order_refunds(created_at, status)`, `order_masters(created_at, payment_status, installment_count)`.
3. **Önbellek:** Redis katmanında `cockpit:{module}:{hash}` (TTL 60–900 sn), sipariş/iade değişikliğinde seçici geçersizleştirme.
4. **Sorgu koruma:** Tüm liste uçlarında zorunlu sayfalama (`max per_page=100`), maksimum 365 gün pencere sınırı ve salt-okunur sorgu zaman aşımı (`MAX_EXECUTION_TIME`).

---

## 6. Fazlandırılmış Uygulama Yol Haritası ve Efor Tahmini

| Faz | Kapsam | Tahmini Efor | Çıkış / Kabul Kapısı |
| --- | --- | --- | --- |
| **Faz C1 — Veri & Finans Çekirdeği** | `CockpitAnalyticsService`, `cockpit_daily_metrics` + `cockpit_daily_funnel_metrics` migration/cron, RBAC izinleri, Finans & Özet API'leri | 4–5 gün | Finans KPI'ları canlı DB toplamlarıyla `%100` mutabık; PHPUnit + yetki testleri yeşil |
| **Faz C2 — Operasyon, Satıcı, Katalog & Sistem Ekranları** | `/admin/cockpit` Next.js ekranları (A–H), CSV güvenli export, anomali motoru | 4–5 gün | Masaüstü/mobil 0 taşma, 0 konsol hatası, p95 `< 800 ms`, audit log aktif |
| **Faz C3 — Gömülü Salt-Okunur AI Asistanı (`v1`)** | İzin denetimli araç katmanı, PII redaksiyonu, Cockpit AI çekmecesi, `cockpit_ai_audit_logs`, bütçe/hız sınırı, graceful degradation | 4–5 gün | Yetki/halüsinasyon/injection/kesinti testleri `%100` yeşil; KVKK/sağlayıcı onayı tamam |
| **Faz C4 — Kontrollü Aksiyon Önerileri (Opsiyonel `v2`)** | İnsan onaylı taslak aksiyonlar (kampanya/uyarı taslağı — otomatik yürütme yok) | 2–3 gün | Ayrı güvenlik ve CEO onayı ile açılır |

---

## 7. Sonraki Adım (Onay Kapısı)

Bu belge Görev `#12` ve `#13` kapsamındaki **analiz, mimari, güvenlik, KVKK, test ve faz planlaması ilk teslimatıdır**. Kodlama, migration veya AI sağlayıcı aktivasyonu için açık onay beklenmektedir.
