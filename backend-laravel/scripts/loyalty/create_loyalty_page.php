<?php
// Koşullar sayfasının CMS kaydını hazırlar. Kurallar istek sırasında oluşturulur.

use App\Models\Page;
use App\Services\Loyalty\LoyaltyService;

$url = '/tr' . LoyaltyService::TERMS_PATH;
$content = '<p>Güncel kurallar, kayıtlı sadakat ayarlarından oluşturulur. '
    . '<a href="' . $url . '">Puan Programı Koşulları</a> sayfasını inceleyin.</p>';

// YAYIN DURUMUNA DOKUNMA. Bu script oranlar degistiginde TEKRAR
// calistirilmak icin var; sabit 'draft' yazmak, yayindaki kosullar sayfasini
// sessizce taslaga dusurur ve kampanya yine kosulsuz kalirdi. Durum yalnizca
// sayfa ILK kez olusturulurken belirlenir.
$existing = Page::where('slug', LoyaltyService::TERMS_SLUG)->first();

$page = Page::updateOrCreate(
    ['slug' => LoyaltyService::TERMS_SLUG],
    [
        'theme_name' => 'default',
        'page_type' => 'dynamic_page',
        'layout' => 'default',
        'enable_builder' => 0,
        'show_breadcrumb' => 1,
        'page_order' => 0,
        'title' => 'Puan Programı Koşulları',
        'content' => $content,
        'meta_title' => 'Puan Programı Koşulları | Sportoonline',
        'meta_description' => 'Sportoonline puan programı: alışveriş ve değerlendirmelerden puan kazanın, indirim çekine dönüştürün. Kazanım, kullanım ve geçerlilik koşulları.',
        // Yeni olusturuluyorsa taslak (hukuki metin gozden gecirilmeden
        // yayina cikmasin); mevcutsa yoneticinin belirledigi durum korunur.
        'status' => $existing->status ?? 'draft',
    ]
);

echo 'Sayfa ' . ($page->wasRecentlyCreated ? 'olusturuldu' : 'guncellendi') . ': #' . $page->id . ' /' . $page->slug . PHP_EOL;
echo 'Durum: ' . $page->status
    . ($page->status === 'publish' ? ' (korundu)' : ' — yayinlamak icin admin panelden publish yapin')
    . PHP_EOL;
echo 'content tipi: ' . gettype($page->content) . ', uzunluk: ' . strlen($page->content) . PHP_EOL;
