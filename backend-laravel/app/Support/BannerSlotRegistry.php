<?php

namespace App\Support;

final class BannerSlotRegistry
{
    /**
     * Canonical homepage banner slots for Sportoonline Premium Hybrid layout.
     *
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     description: string,
     *     desktop_hint: string,
     *     mobile_hint: string,
     *     default_columns: int,
     *     max_columns: int,
     *     order: int
     * }>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'hero_side_cards',
                'label' => 'Hero Yanı Mini Kartlar',
                'description' => 'Ana slider yanında 2 dikey mini kampanya kartı (mobilde slider altında).',
                'desktop_hint' => '2 dikey kart (4:3)',
                'mobile_hint' => '2 sütun yatay şerit',
                'default_columns' => 1,
                'max_columns' => 2,
                'order' => 10,
            ],
            [
                'key' => 'above_categories',
                'label' => 'Kategori Kutuları Üstü',
                'description' => 'Hero slider ile kategori kutuları arasındaki ince duyuru/kampanya şeridi.',
                'desktop_hint' => '1-2 sütun (6:1)',
                'mobile_hint' => 'Tek sütun kompakt',
                'default_columns' => 1,
                'max_columns' => 2,
                'order' => 20,
            ],
            [
                'key' => 'below_categories',
                'label' => 'Kategori Kutuları Altı',
                'description' => 'Kategori keşif alanının hemen altındaki birincil banner satırı.',
                'desktop_hint' => '1-3 sütun (16:5 / 16:9)',
                'mobile_hint' => 'Yatay kaydırmalı kartlar',
                'default_columns' => 3,
                'max_columns' => 3,
                'order' => 30,
            ],
            [
                'key' => 'below_assistant',
                'label' => 'Alışveriş Asistanı Altı',
                'description' => 'Kişisel karşılama ve alışveriş asistanı bölümünün hemen altı.',
                'desktop_hint' => '1-2 sütun',
                'mobile_hint' => 'Tek sütun kompakt',
                'default_columns' => 2,
                'max_columns' => 2,
                'order' => 40,
            ],
            [
                'key' => 'above_personal_recs',
                'label' => 'Kişisel Öneriler Üstü',
                'description' => 'Öne çıkan ve kişiselleştirilmiş ürün önerilerinin üstü.',
                'desktop_hint' => '1-2 sütun',
                'mobile_hint' => 'Tek sütun',
                'default_columns' => 1,
                'max_columns' => 2,
                'order' => 50,
            ],
            [
                'key' => 'promo_showcase',
                'label' => 'Kampanya Vitrini',
                'description' => 'Flaş fırsatlar ve kupon vitrinindeki kampanya banner alanı.',
                'desktop_hint' => '2-3 sütun vitrin',
                'mobile_hint' => 'Yatay kaydırmalı vitrin',
                'default_columns' => 3,
                'max_columns' => 3,
                'order' => 60,
            ],
            [
                'key' => 'between_product_groups',
                'label' => 'Ürün Grupları Arası',
                'description' => 'Çok satanlar, yeni ürünler ve spor/outdoor koleksiyonları arası.',
                'desktop_hint' => '1-3 sütun',
                'mobile_hint' => 'Tek sütun / 2\'li kaydırma',
                'default_columns' => 3,
                'max_columns' => 3,
                'order' => 70,
            ],
            [
                'key' => 'before_brands_stores',
                'label' => 'Marka & Satıcı Vitrini Öncesi',
                'description' => 'Popüler mağazalar ve marka vitrininden hemen önce.',
                'desktop_hint' => '1-2 sütun',
                'mobile_hint' => 'Tek sütun',
                'default_columns' => 2,
                'max_columns' => 2,
                'order' => 80,
            ],
            [
                'key' => 'after_brands_stores',
                'label' => 'Marka & Satıcı Vitrini Sonrası',
                'description' => 'Popüler mağazalar ve marka vitrininden hemen sonra.',
                'desktop_hint' => '1-2 sütun',
                'mobile_hint' => 'Tek sütun',
                'default_columns' => 2,
                'max_columns' => 2,
                'order' => 90,
            ],
            [
                'key' => 'page_bottom',
                'label' => 'Sayfa Altı (Güvence Üstü)',
                'description' => 'Alışveriş güvencesi bloğunun hemen üstündeki tam genişlik şerit.',
                'desktop_hint' => 'Tam genişlik (1 sütun)',
                'mobile_hint' => 'Tam genişlik kompakt',
                'default_columns' => 1,
                'max_columns' => 2,
                'order' => 100,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    public static function isValid(?string $key): bool
    {
        return is_string($key) && in_array($key, self::keys(), true);
    }

    public static function defaultSlotForDesktopRow(?int $desktopRow): string
    {
        return match (true) {
            $desktopRow === null || $desktopRow <= 1 => 'below_categories',
            $desktopRow === 2 => 'between_product_groups',
            default => 'before_brands_stores',
        };
    }
}
