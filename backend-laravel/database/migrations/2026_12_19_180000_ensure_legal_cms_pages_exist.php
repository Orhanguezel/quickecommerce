<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        $now = now();
        $pages = [
            [
                'slug' => 'cerez-politikasi',
                'title' => 'Çerez Politikası',
                'meta_title' => 'Çerez Politikası - Sportoonline',
                'meta_description' => 'Sportoonline çerez politikası, kullanılan çerez türleri ve tercih yönetimi',
                'content' => <<<'HTML'
<p>Bu çerez politikası, <strong>SPORTOONLİNE SPORTİF FAALİYETLER SANAYİ VE TİCARET LİMİTED ŞİRKETİ</strong> tarafından işletilen Sportoonline platformunda kullanılan çerez türlerini, kullanım amaçlarını ve tercihlerinizi nasıl yönetebileceğinizi açıklar.</p>
<h2>Kullanılan çerez türleri</h2>
<p><strong>Zorunlu çerezler:</strong> Oturum yönetimi, sepet, güvenlik ve temel site işlevlerinin çalışması için gereklidir; devre dışı bırakılamaz.</p>
<p><strong>Performans ve analitik çerezler:</strong> Açık onayınız bulunması hâlinde sayfa performansını ve kullanım eğilimlerini ölçmek için kullanılır.</p>
<p><strong>Tercih ve pazarlama çerezleri:</strong> Yalnızca onay verdiğinizde deneyiminizi kişiselleştirmek amacıyla kullanılır.</p>
<h2>Çerez tercihlerinizi yönetme</h2>
<p>Site alt bilgisindeki (Footer) <strong>Çerez Tercihleri</strong> bağlantısı üzerinden zorunlu olmayan çerezleri dilediğiniz zaman kabul edebilir, reddedebilir veya kategori bazında güncelleyebilirsiniz. Tarayıcı ayarlarınızdan da çerezleri silebilir veya engelleyebilirsiniz.</p>
<h2>İletişim ve KVKK hakları</h2>
<p>Kişisel verilerinizin işlenmesine ilişkin detaylı bilgi için <a href="/tr/aydinlatma-metni">Aydınlatma Metni</a> sayfamızı inceleyebilir, taleplerinizi iletişim kanallarımızdan iletebilirsiniz.</p>
HTML,
            ],
            [
                'slug' => 'on-bilgilendirme-formu',
                'title' => 'Ön Bilgilendirme Formu',
                'meta_title' => 'Ön Bilgilendirme Formu - Sportoonline',
                'meta_description' => 'Sportoonline mesafeli satış öncesi tüketici ön bilgilendirme formu',
                'content' => <<<'HTML'
<p>Bu Ön Bilgilendirme Formu, 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca, Sportoonline pazaryeri üzerinden verilecek siparişler öncesinde alıcıyı bilgilendirmek amacıyla hazırlanmıştır.</p>
<h2>Aracı hizmet sağlayıcı bilgileri</h2>
<p><strong>Unvan:</strong> SPORTOONLİNE SPORTİF FAALİYETLER SANAYİ VE TİCARET LİMİTED ŞİRKETİ<br /><strong>Adres:</strong> 1671 Sokak No: 151/C, Aksoy, Karşıyaka / İzmir<br /><strong>Web:</strong> https://sportoonline.com</p>
<h2>Satıcı, ürün ve fiyat bilgileri</h2>
<p>Sipariş konusu ürünün temel nitelikleri, satıcı mağaza bilgisi, vergiler dâhil toplam satış fiyatı ve kargo bedeli sipariş özeti ekranında ödeme öncesinde açıkça gösterilir.</p>
<h2>Ödeme ve teslimat</h2>
<p>Ödemeler, canlı ödeme ekranında sunulan güvenli ödeme kuruluşu üzerinden 3D Secure doğrulamasıyla gerçekleştirilir. Siparişler, ürün ve satıcı hazırlık süresine bağlı olarak kargoya teslim edilir ve kargo takip bilgisi hesabınızda paylaşılır.</p>
<h2>Cayma hakkı ve iade</h2>
<p>Alıcı, mevzuatta öngörülen istisnalar saklı kalmak üzere teslim tarihinden itibaren 14 gün içinde cayma hakkını kullanabilir. Ayrıntılar için <a href="/tr/iade-degisim">İade ve Değişim Koşulları</a> ile <a href="/tr/mesafeli-satis-sozlesmesi">Mesafeli Satış Sözleşmesi</a> sayfalarını inceleyebilirsiniz.</p>
HTML,
            ],
            [
                'slug' => 'satici-sozlesmesi',
                'title' => 'Satıcı Sözleşmesi',
                'meta_title' => 'Satıcı Sözleşmesi - Sportoonline',
                'meta_description' => 'Sportoonline pazaryeri satıcı sözleşmesi, başvuru ve mağaza yükümlülükleri',
                'content' => <<<'HTML'
<p>Bu Satıcı Sözleşmesi özeti, <strong>SPORTOONLİNE SPORTİF FAALİYETLER SANAYİ VE TİCARET LİMİTED ŞİRKETİ</strong> tarafından işletilen Sportoonline pazaryerinde mağaza açan ve ürün listeleyen satıcıların temel yükümlülüklerini çerçeveler.</p>
<h2>Başvuru ve kimlik doğrulama</h2>
<p>Satıcılar; ticari unvan, vergi kimlik bilgileri, geçerli iletişim ve gönderici adres bilgilerini doğru ve güncel biçimde sunmakla yükümlüdür. Doğrulama süreci tamamlanmadan mağaza aktif satışa açılmaz.</p>
<h2>Ürün, fiyat ve stok sorumluluğu</h2>
<p>Satıcı; listelediği ürünlerin orijinalliği, mevzuata uygunluğu, doğru fiyat ve stok bilgisi ile faturalandırma yükümlülüklerinden doğrudan sorumludur.</p>
<h2>Kargo, iptal ve iade süreçleri</h2>
<p>Satıcı, siparişleri taahhüt edilen hazırlık süresi içinde kargoya teslim etmek ve 6502 sayılı Kanun kapsamındaki tüketici iade/cayma haklarına uymakla yükümlüdür.</p>
<h2>Başvuru ve iletişim</h2>
<p>Mağaza başvurusu için <a href="/tr/satici-basvuru">Satıcı Başvuru</a> sayfasını kullanabilirsiniz. Sözleşmenin güncel tam metni satıcı onay sürecinde satıcıya sunulur.</p>
HTML,
            ],
            [
                'slug' => 'mesafeli-satis-sozlesmesi',
                'title' => 'Mesafeli Satış Sözleşmesi',
                'meta_title' => 'Mesafeli Satış Sözleşmesi - Sportoonline',
                'meta_description' => 'Sportoonline mesafeli satış sözleşmesi, cayma hakkı ve teslimat koşulları',
                'content' => <<<'HTML'
<p>Bu mesafeli satış sözleşmesi, Sportoonline üzerinden elektronik ortamda verilen siparişlerde alıcı ile satıcı arasındaki hak ve yükümlülükleri düzenler.</p>
<h2>Konu</h2>
<p>Sözleşmenin konusu, alıcının Sportoonline üzerinden sipariş verdiği ürünlerin satışı, teslimatı, cayma hakkı ve tarafların yükümlülükleridir.</p>
<h2>Ürün ve ödeme bilgileri</h2>
<p>Ürünün temel özellikleri, satış fiyatı, ödeme yöntemi, teslimat adresi ve kargo bilgileri sipariş özeti ve ürün sayfasında alıcıya sunulur. Alıcı siparişi onaylayarak bu bilgileri kabul etmiş sayılır.</p>
<h2>Cayma hakkı</h2>
<p>Alıcı, mevzuatta belirtilen istisnalar dışında teslim tarihinden itibaren 14 gün içinde cayma hakkını kullanabilir. Cayma hakkının kullanılması için talebin açık şekilde Sportoonline'a iletilmesi gerekir.</p>
<h2>Uyuşmazlık çözümü</h2>
<p>Taraflar, uyuşmazlıklarda yürürlükteki tüketici mevzuatı kapsamında yetkili tüketici hakem heyetleri ve mahkemelerine başvurabilir.</p>
HTML,
            ],
        ];

        $hasThemeName = Schema::hasColumn('pages', 'theme_name');
        $hasPageType = Schema::hasColumn('pages', 'page_type');
        $hasLayout = Schema::hasColumn('pages', 'layout');
        $hasEnableBuilder = Schema::hasColumn('pages', 'enable_builder');
        $hasShowBreadcrumb = Schema::hasColumn('pages', 'show_breadcrumb');
        $hasPageOrder = Schema::hasColumn('pages', 'page_order');

        foreach ($pages as $page) {
            if (DB::table('pages')->where('slug', $page['slug'])->exists()) {
                continue;
            }

            $row = [
                'title' => $page['title'],
                'slug' => $page['slug'],
                'content' => trim($page['content']),
                'meta_title' => $page['meta_title'],
                'meta_description' => $page['meta_description'],
                'meta_keywords' => null,
                'status' => 'publish',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasThemeName) {
                $row['theme_name'] = 'default';
            }
            if ($hasPageType) {
                $row['page_type'] = 'dynamic_page';
            }
            if ($hasLayout) {
                $row['layout'] = 'default';
            }
            if ($hasEnableBuilder) {
                $row['enable_builder'] = 0;
            }
            if ($hasShowBreadcrumb) {
                $row['show_breadcrumb'] = 1;
            }
            if ($hasPageOrder) {
                $row['page_order'] = 0;
            }

            DB::table('pages')->insert($row);
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: preserve published legal CMS pages.
    }
};
