<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Sportoonline yönetim panelini ChatGPT veya Claude'a OAuth ile bağlayın.">
  <title>ChatGPT ve Claude MCP bağlantısı | Sportoonline</title>
  <link rel="icon" type="image/png" href="/storage/uploads/media-uploader/default/favicon-256x2561771750422.png">
  <style>
    :root{color:#15213b;background:#f5f7fb;font:16px/1.6 system-ui,sans-serif}
    *{box-sizing:border-box}body{margin:0}header{background:#20294a;color:#fff}
    header div,main{max-width:1180px;margin:auto;padding:16px 24px}
    header div{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
    header a{color:inherit;text-decoration:none}header strong{color:#7eef43;letter-spacing:.025em}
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
    figure img{display:block;width:min(100%,390px);height:auto;margin:auto}
    figcaption{text-align:center;font-size:.88rem;color:#495672}
    nav{display:flex;flex-wrap:wrap;gap:8px 16px;margin-top:16px;font-size:.92rem}small{color:#495672}
    @media(max-width:770px){.layout{grid-template-columns:1fr}.panel{position:static}main,header div{padding-inline:16px}.panel,section{padding:18px}}
  </style>
</head>
<body>
  <header><div>
    <a href="/tr"><strong>SPORTOONLINE</strong></a>
    <a href="{{ config('assistant_mcp.panel') }}/tr/admin/system-management/asistan">Asistan bağlantıları →</a>
  </div></header>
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
          <dt>Açıklama</dt><dd class="field"><span id="copy-description">Sportoonline yönetim kayıtlarını ve raporlarını panel yetkilerine göre görüntüler.</span><button type="button" data-copy="copy-description">Kopyala</button></dd>
          <dt>Sunucu URL’si</dt><dd class="field"><code id="copy-url">{{ \App\Services\AssistantMcp\OAuth::resource() }}</code><button type="button" data-copy="copy-url">Kopyala</button></dd>
          <dt>Kimlik doğrulama</dt><dd>OAuth. İstemci kaydı otomatik yapılır.</dd>
        </dl>
        <div class="icon-download">
          <img width="48" height="48" alt="Sportoonline simgesi" src="/storage/uploads/media-uploader/default/favicon-256x2561771750422.png">
          <a download="sportoonline-mcp.png" href="/storage/uploads/media-uploader/default/favicon-256x2561771750422.png">PNG simgeyi indir (256 × 256)</a>
        </div>
        <small id="copy-status" role="status"></small>
      </aside>

      <article>
        <section id="chatgpt">
          <h2>ChatGPT kurulumu</h2>
          <ol>
            <li><strong>Eklenti kataloğunu açın.</strong> ChatGPT web’de Ayarlar → Entegrasyonlar → Eklentiler bölümünden kataloğa gidin.</li>
            <li><strong>Özel MCP sunucusu ekleyin.</strong> Ekle menüsünden özel sunucu formunu açın. Adı ve sunucu URL’sini girin, OAuth’u seçin ve formu kaydedin.</li>
            <li><strong>Bağlan’ı seçin.</strong> Sportoonline panelinde oturum açın. Onay ekranında ChatGPT’yi ve mağazayı kontrol edin. Erişim kapsamlarını ve süreyi seçip onaylayın.</li>
            <li><strong>Yeni bir sohbette deneyin.</strong> @ menüsünden Sportoonline bağlantısını seçip aşağıdaki örneği gönderin.</li>
          </ol>
          <details>
            <summary>Sportoonline onay ekranı örneği</summary>
            <figure>
              <img src="/api/mcp/guide/onay-ekrani.png" width="390" height="844" loading="lazy"
                alt="Sportoonline onay ekranında ChatGPT, Örnek Mağaza, Ürünler kapsamı ve 7 günlük erişim seçili.">
              <figcaption>Mağazayı, okuma kapsamını ve bağlantı süresini onaylamadan önce kontrol edin.</figcaption>
            </figure>
          </details>
          <p class="example">Sportoonline bağlantısını kullan. Son 7 gündeki siparişleri durum ve ödeme durumuna göre özetle.</p>
          <nav aria-label="ChatGPT kaynakları"><a href="https://chatgpt.com/plugins">ChatGPT Eklentiler</a><a href="https://developers.openai.com/api/docs/guides/custom-mcp-server">OpenAI kurulum rehberi</a></nav>
        </section>
        <section id="claude">
          <h2>Claude kurulumu</h2>
          <ol>
            <li><strong>Özel bağlayıcı ekleyin.</strong> Claude web’de Customize → Connectors → Add custom connector bölümünü açın.</li>
            <li><strong>Sportoonline adını ve sunucu URL’sini girin.</strong> OAuth istemcisi bölümünde Register automatically seçeneğini kullanın.</li>
            <li><strong>Bağlantıyı onaylayın.</strong> Sportoonline ekranında Claude, mağaza, süre ve kapsamı kontrol edin. Yeni bir sohbette bağlayıcıyı seçin.</li>
          </ol>
          <p class="example">Sportoonline bağlantısını kullan. Adında “minder” geçen ilk 10 ürünü mağaza adlarıyla listele.</p>
          <nav aria-label="Claude kaynakları"><a href="https://claude.ai/settings/connectors">Claude bağlayıcı ayarları</a><a href="https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp">Claude kurulum rehberi</a></nav>
        </section>
        <section id="kapsamlar">
          <h2>Erişim kapsamları</h2>
          <ul>
            @foreach (\App\Services\AssistantMcp\Access::SCOPES as [$title, $description])
              <li><strong>{{ $title }}</strong> {{ $description }}</li>
            @endforeach
          </ul>
          <p>Bağlantılar okuma amaçlıdır. Her çağrıda paneldeki güncel rol izinleri denetlenir. Mağaza seçerseniz yalnız o mağazaya ait kayıtlar görünür. İşletme genelindeki raporlar için “Tüm mağazalar” kapsamıyla bağlanın.</p>
        </section>
        <section id="yonetim">
          <h2>Bağlantıyı yönetme</h2>
          <p>Sistem Araçları → Asistan Bağlantıları bölümünden son kullanım tarihini, kapsamı ve bitişi görün. Bağlantıyı test edin veya Kaldır ile erişimi iptal edin. Yeni kapsam ve süre için asistan üzerinden tekrar bağlanın.</p>
          <p>Bağlantıyı daha önce üç kapsamla açtıysanız ChatGPT veya Claude’da bağlantıyı kesin ve yeniden bağlanın. Yeni onay ekranında yönetici rolünüzün erişebildiği kapsamları seçin. ChatGPT’de eklenti ayrıntılarından araç listesini yenileyebilirsiniz.</p>
          <p>Onay ekranı açılmazsa özel bağlayıcı ekleme izninizi ve sunucu adresini doğrulayın. Bağlantıyı başlattığınız tarayıcıda tekrar deneyin.</p>
        </section>
      </article>
    </div>
  </main>
  <script>
    document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
      const field = document.getElementById(button.dataset.copy);
      const status = document.getElementById('copy-status');
      try { await navigator.clipboard.writeText(field.textContent.trim()); status.textContent = 'Kopyalandı.'; }
      catch { status.textContent = 'Metni seçerek kopyalayabilirsiniz.'; }
    }));
  </script>
</body>
</html>
