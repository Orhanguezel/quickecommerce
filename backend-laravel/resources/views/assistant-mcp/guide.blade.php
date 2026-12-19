<!doctype html>
<html lang="tr">
@php
    $faviconPath = '/uploads/media-uploader/default/favicon-256x2561771750422.png';
    $favicon = \App\Services\AssistantMcp\OAuth::issuer().'/storage'.$faviconPath;
    $guideImage = static function (string $file): ?string {
        $path = storage_path('app/assistant-mcp-guide/'.$file);
        return is_readable($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null;
    };
    $faviconDownload = $guideImage('sportoonline-mcp.png');
@endphp
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>ChatGPT ve Claude MCP bağlantısı | Sportoonline</title>
  <link rel="icon" type="image/png" href="{{ $favicon }}">
  <style>
    :root{color:#15213b;background:#f5f7fb;font:16px/1.6 system-ui,sans-serif}
    *{box-sizing:border-box}body{margin:0}
    main{max-width:1180px;margin:auto;padding:16px 24px}
    main{padding-block:36px 64px}h1,h2,h3,p{margin:0}h1{font-size:clamp(2rem,4vw,3rem);line-height:1.15;letter-spacing:-.04em}
    h2{line-height:1.25;font-size:1.35rem}h3{font-size:1rem}a{color:#155a39}
    .lead{margin-top:12px;max-width:63ch;color:#495672}
    .layout{display:grid;grid-template-columns:minmax(0,320px) minmax(0,1fr);gap:24px;margin-top:24px;align-items:start}
    .panel,section{background:white;border:1px solid #dfe5ef;border-radius:14px;padding:24px}
    .panel{position:sticky;top:24px}.panel dl,ol,ul{margin:0}.panel dt{font-weight:650;font-size:.86rem}
    .panel dd{margin:0 0 15px}.field{display:flex;gap:8px;align-items:center;justify-content:space-between}
    .field code{overflow-wrap:anywhere}button{border:1px solid #ccd7e6;border-radius:7px;background:white;padding:6px 9px;color:#15213b;cursor:pointer}
    button:focus-visible,a:focus-visible{outline:2px solid #16823f;outline-offset:3px}
    .icon-download{display:flex;align-items:center;gap:13px;font-size:.88rem}
    .icon-download img{border-radius:8px}article{display:grid;gap:16px}
    section{display:grid;gap:12px;scroll-margin-top:20px}li+li{margin-top:10px}
    .example{padding:12px;border-radius:9px;background:#eef5f1;color:#15462e;overflow-wrap:anywhere}
    details{border:1px solid #dfe5ef;border-radius:9px;padding:12px 14px}
    summary{cursor:pointer;font-weight:650}figure{margin:12px 0 0}
    figure img{display:block;width:100%;height:auto;margin:auto;border-radius:8px}
    figure.portrait img{max-width:390px}
    figcaption{margin-top:8px;font-size:.88rem;color:#495672}
    .guide-steps{display:grid;gap:20px;padding-inline-start:24px}
    .guide-steps>li{margin:0;padding-inline-start:4px}
    .guide-steps>li::marker{font-weight:700;color:#155a39}
    .guide-steps li p{margin-top:6px}
    .guide-steps code{overflow-wrap:anywhere}
    .guide-steps details{margin-top:12px}
    nav{display:flex;flex-wrap:wrap;gap:8px 16px;margin-top:16px;font-size:.92rem}small{color:#495672}
    @media(max-width:770px){.layout{grid-template-columns:1fr}.panel{position:static}main,header div{padding-inline:16px}.panel,section{padding:18px}}
  </style>
</head>
<body>
  <main>
    <h1>ChatGPT ve Claude ile Sportoonline’a bağlanın</h1>
    <p class="lead">Yetkiniz olan Sportoonline yönetim alanlarını sohbetten sorgulayın. Bağlantının kapsamını ve süresini Sportoonline’da seçersiniz.</p>
    <nav aria-label="Rehber bölümleri">
      <a href="#chatgpt">ChatGPT kurulumu</a><a href="#claude">Claude kurulumu</a><a href="#kapsamlar">Erişim kapsamları</a><a href="#yonetim">Bağlantıyı yönetme</a>
    </nav>
    <div class="layout">
      <aside class="panel" aria-labelledby="form-bilgileri">
        <h2 id="form-bilgileri">Bağlantı formu</h2>
        <dl>
          <dt>Ad</dt><dd class="field"><span id="copy-name">Sportoonline</span><button type="button" data-copy="copy-name">Kopyala</button></dd>
          <dt>Açıklama (isteğe bağlı)</dt><dd class="field"><span id="copy-description">Sportoonline ürünlerini, stoklarını, sipariş özetlerini ve yönetim raporlarını panel yetkilerine göre görüntüler.</span><button type="button" data-copy="copy-description">Kopyala</button></dd>
          <dt>Bağlantı · Sunucu URL’si</dt><dd class="field"><code id="copy-url">{{ \App\Services\AssistantMcp\OAuth::resource() }}</code><button type="button" data-copy="copy-url">Kopyala</button></dd>
          <dt>Kimlik doğrulama</dt><dd>OAuth. Gelişmiş ayarları varsayılan bırakın. İstemci kaydı otomatik yapılır.</dd>
        </dl>
        <div class="icon-download">
          <img width="48" height="48" alt="Sportoonline simgesi" src="{{ $faviconDownload ?? $favicon }}">
          @if ($faviconDownload)
            <a download="sportoonline-mcp.png" href="{{ $faviconDownload }}">PNG simgeyi indir (256 × 256, 10 KB altı)</a>
          @else
            <span>Simge isteğe bağlıdır.</span>
          @endif
        </div>
        <small id="copy-status" role="status"></small>
      </aside>

      <article>
        <section id="chatgpt">
          <h2>ChatGPT kurulumu</h2>
          <p class="example">Ücretsiz ChatGPT kullanıyorsanız <a href="#claude">Claude kurulumuna</a> geçin. ChatGPT’de özel MCP üzerinden görev yazmak için Business, Enterprise veya Edu çalışma alanı gerekir. <a href="https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt" target="_blank" rel="noopener noreferrer">ChatGPT plan koşulları</a></p>
          <ol class="guide-steps">
            <li>
              <h3>Eklenti kataloğunu açın</h3>
              <p>ChatGPT’nin web sürümünde <strong>Ayarlar → Entegrasyonlar → Eklentiler</strong> bölümüne gidin. Sağ üstteki <strong>Kataloğa göz at</strong> düğmesine basın.</p>
              <p>Bu sayfadaki <strong>Varsayılan izin</strong>, ChatGPT’nin araç çağrıları için ne zaman onay isteyeceğini belirler. Sportoonline’daki veri erişimini bağlantı onayında seçersiniz.</p>
              @if ($screenshot = $guideImage('chatgpt-eklentiler.png'))
                <figure>
                  <img src="{{ $screenshot }}" width="1680" height="937" loading="lazy" alt="ChatGPT Ayarlar sayfasında Eklentiler seçili ve Kataloğa göz at düğmesi sağ üstte.">
                  <figcaption>Eklentiler sayfasının sağ üstündeki Kataloğa göz at düğmesi.</figcaption>
                </figure>
              @endif
            </li>
            <li>
              <h3>Özel MCP sunucusu ekleyin</h3>
              <p>Kataloğun sağ üst köşesinde <strong>Ekle</strong> menüsünü açın ve <strong>Özel MCP sunucusu ekle</strong> seçeneğine basın.</p>
              @if ($screenshot = $guideImage('chatgpt-ozel-mcp.png'))
                <figure>
                  <img src="{{ $screenshot }}" width="1680" height="937" loading="lazy" alt="ChatGPT eklenti kataloğunda açık Ekle menüsünün altında Özel MCP sunucusu ekle seçeneği.">
                  <figcaption>Özel MCP sunucusu ekle seçeneği, Ekle menüsünün alt sırasında.</figcaption>
                </figure>
              @endif
            </li>
            <li>
              <h3>Formu Sportoonline bilgileriyle doldurun</h3>
              <p><strong>Ad</strong> alanına <strong>Sportoonline</strong> yazın. <strong>Bağlantı</strong> türü olarak <strong>Sunucu URL’si</strong> seçin ve <code>{{ \App\Services\AssistantMcp\OAuth::resource() }}</code> adresini girin. <strong>Kimlik doğrulama</strong> alanında <strong>OAuth</strong> seçili olsun.</p>
              <p>İsterseniz Bağlantı formu kutusundaki açıklamayı kopyalayın ve PNG simgesini yükleyin. Gelişmiş OAuth ayarlarını varsayılan bırakın. Adresi kontrol edip risk uyarısını okuduktan sonra <strong>Anladım ve devam etmek istiyorum</strong> kutusunu işaretleyin ve formu kaydedin.</p>
              @if ($screenshot = $guideImage('chatgpt-mcp-formu.png'))
                <figure>
                  <img src="{{ $screenshot }}" width="1680" height="937" loading="lazy" alt="Özel MCP sunucusu formunda Simge, Ad, Açıklama, Sunucu URL’si, OAuth ve onay kutusu.">
                  <figcaption>Formdaki Sunucu URL’si ve OAuth seçenekleri ile alt bölümdeki risk onayı.</figcaption>
                </figure>
              @endif
            </li>
            <li>
              <h3>Sportoonline erişimini onaylayın</h3>
              <p>Oluşturduğunuz Sportoonline eklentisini açıp <strong>Bağlan</strong>’a basın. Yönetici hesabınızla oturum açın ve onay ekranında istemci adının <strong>ChatGPT</strong> olduğunu kontrol edin.</p>
              <p>Mağaza seçimi sunuluyorsa erişim vereceğiniz mağazayı seçin. İlk ürün sorgusu için <strong>Ürünler</strong> kutusunu işaretleyin. Diğer kutuları ihtiyacınıza göre seçin ve <strong>7, 30 veya 90 gün</strong> süre belirleyin. <strong>Onayla ve bağlan</strong> düğmesiyle ChatGPT’ye dönün.</p>
              <details>
                <summary>Sportoonline onay ekranı örneği</summary>
                <figure class="portrait">
                  <img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path('images/assistant-mcp/onay-ekrani.png'))) }}" width="390" height="844" loading="lazy" alt="Sportoonline onay ekranında ChatGPT, Örnek Mağaza, Ürünler kapsamı ve 7 günlük erişim seçili.">
                  <figcaption>Ürünler işaretli. Örnek mağaza ve 7 günlük erişim seçili.</figcaption>
                </figure>
              </details>
              @if ($screenshot = $guideImage('erp-baglanti-onayi.png'))
                <details>
                  <summary>Sunplex ERP onay ekranı örneği</summary>
                  <figure class="portrait">
                    <img src="{{ $screenshot }}" width="1024" height="1698" loading="lazy" alt="Sunplex ERP bağlantı onayında Okuma seçili. Yazılımcı notu, Posta kutum, Yazma ve Dış iletişim boş.">
                    <figcaption>Sunplex ERP örneğinde yalnız Okuma seçili. Sportoonline, okuma erişimini Ürünler, Stok ve Sipariş özeti gibi ayrı kutularla verir.</figcaption>
                  </figure>
                </details>
              @endif
            </li>
            <li>
              <h3>Yeni bir sohbette bağlantıyı deneyin</h3>
              <p>Yeni sohbette eklenti listesinden Sportoonline’ı seçin. Sohbetinizde <strong>@</strong> menüsü varsa adıyla arayabilirsiniz. Ürünler kapsamını açtıysanız şu isteği gönderin.</p>
              <p class="example">Sportoonline bağlantısını kullan. Adında “minder” geçen ilk 10 ürünü mağaza adlarıyla listele.</p>
              <p>Sonuç geldikten sonra panelde <strong>Asistan Bağlantıları</strong> bölümünü açıp karttaki <strong>Son kullanım</strong> tarihini kontrol edin.</p>
            </li>
          </ol>
          <nav aria-label="ChatGPT kaynakları"><a href="https://chatgpt.com/plugins" target="_blank" rel="noopener noreferrer">ChatGPT Eklentiler</a><a href="https://developers.openai.com/api/docs/guides/custom-mcp-server" target="_blank" rel="noopener noreferrer">OpenAI kurulum rehberi</a></nav>
        </section>
        <section id="claude">
          <h2>Claude kurulumu</h2>
          <p>Claude’un ücretsiz planı bir özel bağlayıcıya izin verir.</p>
          <ol>
            <li><strong>Özel bağlayıcı ekleyin.</strong> Claude web’de Customize → Connectors → Add → Custom → Web yolunu izleyin.</li>
            <li><strong>Sportoonline adını ve sunucu URL’sini girin.</strong> Kimlik doğrulamada OAuth’u, OAuth istemcisinde Register automatically (DCR) seçeneğini kullanın.</li>
            <li><strong>Bağlantıyı onaylayın.</strong> Claude’da Bağlan’a basın ve açılan Sportoonline ekranında Google ile giriş yapın. Tüm mağazalar için sipariş durumlarını görmek istiyorsanız Sipariş özeti kapsamını seçin. Görev yazma izniniz varsa Büyüme Günlüğü yazma kapsamını ayrıca seçebilirsiniz.</li>
            <li><strong>Yeni sohbette Sportoonline’ı seçin.</strong> Sohbet kutusundaki + → Connectors menüsünden Sportoonline’ı açın.</li>
          </ol>
          <p class="example">Sportoonline bağlantısını kullan. Son 7 gündeki iptal edilen sipariş sayısını göster.</p>
          <nav aria-label="Claude kaynakları"><a href="https://claude.ai/settings/connectors" target="_blank" rel="noopener noreferrer">Claude bağlayıcı ayarları</a><a href="https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp" target="_blank" rel="noopener noreferrer">Claude kurulum rehberi</a></nav>
        </section>
        <section id="kapsamlar">
          <h2>Erişim kapsamları</h2>
          <ul>
            @foreach (\App\Services\AssistantMcp\Access::SCOPES as [$title, $description])
              <li><strong>{{ $title }}</strong> {{ $description }}</li>
            @endforeach
          </ul>
          <p>Okuma ve varsa yazma izinleri bağlantı onayında ayrı görünür. Her çağrıda paneldeki güncel rol izinleri denetlenir. Mağaza seçerseniz yalnız o mağazaya ait kayıtlar görünür. İşletme genelindeki raporlar için “Tüm mağazalar” kapsamıyla bağlanın.</p>
        </section>
        <section id="yonetim">
          <h2>Bağlantıyı yönetme</h2>
          <p>Sistem Araçları → Asistan Bağlantıları bölümünde Yetki matrisini aç düğmesine basın. Kutularla kapsamları seçin ve Kapsamları kaydet’e basın. Kaldırdığınız kapsamların erişimi hemen kapanır.</p>
          <p>İlk kez seçtiğiniz kapsamlar için ChatGPT veya Claude’da aynı bağlayıcıyı yeniden bağlayın. Sportoonline onay ekranında seçimlerinizi kontrol edip onaylayın. ChatGPT’de eklenti ayrıntılarından araç listesini yenileyebilirsiniz.</p>
          <p>Tüm erişimi iptal etmek için bağlantı kartındaki Kaldır düğmesini kullanın. Bağlantı süresini yenilemek için asistan üzerinden yeniden bağlanın.</p>
          <p>Onay ekranı açılmazsa özel bağlayıcı ekleme izninizi ve sunucu adresini doğrulayın. Bağlantıyı başlattığınız tarayıcıda tekrar deneyin.</p>
        </section>
      </article>
    </div>
  </main>
</body>
</html>
