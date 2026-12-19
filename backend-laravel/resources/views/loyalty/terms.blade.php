@php
    $points = fn ($value) => number_format($value, 0, ',', '.');
    $money = fn ($value) => number_format($value, 2, ',', '.') . ' TL';
@endphp

<h2>Puan kazanma</h2>
@if ($rules['active'])
    @if ($rules['earn_per_currency'] > 0)
        <p>Uygun sipariş teslim edildiğinde her 1 TL alışveriş
            <strong>{{ rtrim(rtrim(number_format($rules['earn_per_currency'], 8, ',', '.'), '0'), ',') }} puan</strong> kazandırır.</p>
    @endif
    @if ($rules['review_bonus_with_image'] > 0 || $rules['review_bonus_no_image'] > 0)
        <ul>
            @if ($rules['review_bonus_with_image'] > 0)
                <li>Onaylanan fotoğraflı değerlendirme <strong>{{ $points($rules['review_bonus_with_image']) }} puan</strong> kazandırır.</li>
            @endif
            @if ($rules['review_bonus_no_image'] > 0)
                <li>Onaylanan fotoğrafsız değerlendirme <strong>{{ $points($rules['review_bonus_no_image']) }} puan</strong> kazandırır.</li>
            @endif
        </ul>
        <p>Değerlendirme puanı yıldız sayısından bağımsızdır. Her ürün bir kez, her sipariş
            en fazla {{ $points($rules['max_per_order']) }} ürün için değerlendirme puanı kazandırır.
            Ödül verilen değerlendirmeler ürün sayfasında belirtilir.</p>
    @endif
    <p><strong>{{ $rules['discounted_order_rule'] }}</strong></p>
    @if ($rules['hold_days'] > 0)
        <p>Puanlar teslimat veya değerlendirme onayından {{ $points($rules['hold_days']) }} gün sonra kullanılabilir.</p>
    @endif
@else
    <p>Yeni puan kazanımı şu anda kapalı.</p>
@endif

<h2>Puanları kullanma</h2>
@if ($rules['redeem_enabled'])
    <p><strong>{{ $points($rules['redeem_points_per_unit']) }} puan = {{ $money($rules['redeem_value']) }} indirim çeki.</strong>
        Çek oluşturmak için en az <strong>{{ $points($rules['min_redeem_points']) }} kullanılabilir puan</strong> gerekir
        ({{ $money($rules['min_redeem_value']) }} indirim çeki).</p>
    <p>Her çek hesaba özeldir ve bir kez kullanılabilir. Oluşturulduğu tarihten itibaren
        {{ $points($rules['voucher_valid_days']) }} gün geçerlidir.
        @if ($rules['voucher_min_order'] > 0)
            Çekler {{ $money($rules['voucher_min_order']) }} ve üzeri sepetlerde kullanılabilir.
        @endif
    </p>
    <p><strong>{{ $rules['voucher_combination_rule'] }}</strong> Bir sepette tek kupon kullanılabilir.</p>
@else
    <p>Puanların çeke dönüştürülmesi şu anda kapalı.</p>
@endif
<p>Puan hareketlerini ve çekleri Hesabım içindeki Puanlarım bölümünde görebilirsiniz.</p>

<h2>Puanların geçerlilik süresi</h2>
<p>Puanlar kullanıma açıldıkları tarihten itibaren {{ $points($rules['points_expire_days']) }}
    gün geçerlidir. Bekleme süresi bu süreye dahil değildir.</p>

<h2>İptal ve iade</h2>
<p>İptal veya iade edilen siparişlerden kazanılan alışveriş ve değerlendirme puanları geri alınır.
    Bekleyen puanlar iptal edilir. Kullanıma açılmış puanlar, mevcut kullanılabilir bakiye
    tutarını aşmayacak şekilde geri alınır.</p>

<h2>Programda değişiklik ve sonlandırma</h2>
<p>Sportoonline kazanım ve kullanım oranlarını değiştirebilir veya programı sonlandırabilir.
    Program sonlandırılırsa biriken puanlar duyurulan tarihe kadar kullanılabilir. Oluşturulmuş
    çekler kendi geçerlilik süreleri boyunca kullanılabilir.</p>

<h2>Kötüye kullanım ve iletişim</h2>
<p>Sahte değerlendirme veya sipariş tespit edildiğinde kazanılan puanlar iptal edilebilir ve hesap
    programdan çıkarılabilir. Programla ilgili sorularınız için müşteri hizmetlerine ulaşabilirsiniz.</p>
