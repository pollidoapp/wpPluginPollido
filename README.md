# Pollido WordPress Eklentisi

Pollido kampanyalarını WordPress sitelerinde göstermek için hazırlanmış hibrit entegrasyon eklentisi. Kampanya yönetimi mevcut [Pollido panelinde](https://pollido.com/app/dashboard) kalır; WordPress tarafında bağlantı, otomatik gösterim ve temel kullanıcı kapsamı ayarları bulunur.

## Özellikler

- `pk_` public API anahtarını WordPress veritabanında, sunucu tarafında saklama
- Aynı origin üzerinden çalışan `pollido/v1` REST proxy uçları
- Sayfa yüklendikten sonra taze HMAC imzalı bağlam üreten `context` akışı
- `evaluate`, `impression`, `click` ve `close` akışları
- `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page`, `Pollido.close` JavaScript API'si ve çağrı kuyruğu (`window.Pollido._q`)
- SPA rota değişimlerinde otomatik sayfa görüntüleme ve kampanya değerlendirmesi
- WooCommerce teşekkür sayfasında otomatik `$purchase` bildirimi
- GA4 / Meta Pixel olay köprüsü ve JSON-LD Product Viewed yedeği (isteğe bağlı `auto_track`)
- `/pollido/v1/page` ve `/pollido/v1/event` REST proxy uç noktaları
- Atomik veritabanı tablosunda hız sınırı, tekrar oynatma ve idempotency kontrolleri
- Güvenilir reverse proxy CIDR listesiyle doğru istemci IP çözümlemesi
- Otomatik kampanya değerlendirme ve gösterim
- `[pollido_button]` shortcode ile manuel gösterim
- Giriş yapmış/giriş yapmamış kullanıcı kapsamı
- Joker karakterli yol istisnaları
- Gecikme ve tekrar gösterme (`snooze`) ayarları
- Sandboxlı iframe, CSS izolasyonu ve HTML temizleme
- İmzalı, `HttpOnly` anonim ziyaretçi cookie'si; oturum açmış kullanıcılar için `wp_<id>` kimliği

## Gereksinimler

- WordPress 6.4 veya üzeri
- PHP 7.4 veya üzeri
- Yayınlanmış bir Pollido web uygulaması ve `pk_` public API anahtarı

## Kurulum

1. Bu klasörü WordPress `wp-content/plugins/pollido` konumuna kopyalayın.
2. WordPress yönetim ekranından **Pollido** eklentisini etkinleştirin.
3. **Pollido > Ayarlar** bölümünde HTTPS API adresi ve `pk_` anahtarını girin.
4. **Bağlantıyı test et** düğmesini çalıştırın.
5. Otomatik gösterim, kullanıcı kapsamı ve istisna ayarlarını kaydedin.
6. Site reverse proxy arkasındaysa yalnızca proxy'ye ait CIDR aralıklarını **Güvenilir proxy CIDR listesi** alanına ekleyin.

### Manuel gösterim

```text
[pollido_button text="Kampanyayı göster"]
```

### Olay, satış ve kullanıcı takibi

```js
Pollido.track("Add To Cart", {
  productId: "12345",
  productName: "AirPods Pro",
  brand: "Apple",
  category: "Headphones",
  price: 8999,
  quantity: 1
});

Pollido.purchase({ orderId: "ORDER-2026-000123", itemCount: 1 });

Pollido.identify("USER-123"); // girişten sonra
Pollido.reset();              // çıkıştan sonra
Pollido.page();               // SPA rota değişiminde veya track_page_views kapalıyken
```

Tüm çağrılar `window.Pollido` üzerinden yapılabilir ve script yüklenmeden önce `window.Pollido._q` kuyruğuna alınır. WooCommerce kullanılıyorsa teşekkür sayfasında sipariş otomatik olarak `orderId` ile bildirilir. Giriş yapan WordPress kullanıcıları `wp_<id>` kimliğiyle otomatik tanıtılır.

### Cookie consent ile kullanım

Otomatik gösterimi kapatıp, izin yönetiminiz onay verdiğinde kampanyayı değerlendirebilirsiniz:

```js
window.dispatchEvent(new CustomEvent('pollido:open'));
```

Tema sınıcı eklemek için:

```text
[pollido_button text="Fırsatı keşfet" class="my-button"]
```

## Mimari

```text
WordPress frontend
  └─ assets/js/pollido.js
       ├─ POST /wp-json/pollido/v1/context
       ├─ POST /wp-json/pollido/v1/evaluate
       ├─ POST /wp-json/pollido/v1/impression
       └─ POST /wp-json/pollido/v1/track
            └─ WordPress REST proxy (PHP)
                 └─ https://api.pollido.com/sdk/v1/...
```

Tarayıcı API anahtarını görmez. `pk_` anahtarı yalnızca PHP tarafında tutulur ve `X-Api-Key` başlığıyla backend'e gönderilir. Sayfaya yerleştirilen değer, yalnızca aynı origin'deki proxy isteklerini sınırlamak için kullanılan site token'ıdır; API anahtarı değildir.

Süreli imzalı bağlam önbelleklenen HTML'e gömülmez. Sayfa yüklendikten sonra frontend aynı origin'deki `context` uç noktasından taze bir HMAC imzalı bağlam alır; bu uç nokta kullanıcı kapsamı, yol istisnası ve imzalı anonim ziyaretçi cookie'sini içerir. Böylece tam sayfa cache süresi bağlamın geçerlilik süresini etkilemez.

Aynı bağlam için yalnızca bir backend değerlendirmesi yapılır; sonuç kısa süreli atomik depoda saklanır ve tekrarlanan istekler aynı kampanya/takip yetkilerini döndürür. `evaluate` cevabındaki her kampanya için deterministik olarak imzalanan bir takip yetkisi oluşturulur. Impression/click/close istekleri özel bir WordPress veritabanı tablosunda atomik olarak işaretlenir; aynı etkileşim veya birbirine çelişen click/close olayları backend'e yeniden yazılmaz.

Kampanya HTML'si önce sayfadaki scriptler, event handler öznitelikleri ve tehlikeli URL'lerden arındırılır. Ardından `allow-scripts allow-popups allow-popups-to-escape-sandbox` sandbox'ı ve katı CSP içeren bir iframe içinde gösterilir. Kampanya iframe'i sandbox içinde kalır; yalnızca doğrulanmış CTA yönlendirmesi normal bir yeni sekmede açılabilir. İçerik, WordPress temasının CSS'iyle çakışmaz.

## Desteklenen kampanya HTML'i

Temizleme katmanı bir allowlist kullanır; listede olmayan her etiket ve öznitelik kaldırılır.

**Etiketler:** `html`, `head`, `body`, `title`, `meta`, `style`, `div`, `span`, `main`, `section`, `article`, `header`, `footer`, `nav`, `aside`, `figure`, `figcaption`, `address`, `h1`-`h6`, `p`, `a`, `button`, `img`, `br`, `hr`, `ul`, `ol`, `li`, `dl`, `dt`, `dd`, `blockquote`, `cite`, `q`, `strong`, `b`, `em`, `i`, `u`, `s`, `small`, `mark`, `sub`, `sup`, `code`, `pre`, `kbd`, `samp`, `var`, `table`, `thead`, `tbody`, `tfoot`, `tr`, `th`, `td`, `caption`, `colgroup`, `col`, `details`, `summary`, `label`, `time`.

**Öznitelikler:** `charset`, `name`, `content`, `class`, `id`, `title`, `alt`, `src`, `href`, `width`, `height`, `loading`, `decoding`, `data-href`, `data-end`, `style`, `role`, `type`, `tabindex`, `lang`, `dir`, `rel`, `cite`, `datetime`, `colspan`, `rowspan`, `scope`, `headers`, `start`, `reversed`, `value`, `open`; ayrıca `aria-*`, `data-pollido-*` ve `data-mh-*` öznitelikleri.

**Bilinçli olarak desteklenmeyenler:** `script`, `iframe`, `object`, `embed`, `form`, `input`, `svg`, `video`, `audio`, `source` ve `srcset`. Bu öğeler kampanya görselleri için gerekli olmadığından saldırı yüzeyini küçük tutmak adına kaldırılırlar. Görsel kaynaklarında yalnızca `http`, `https` ve `data:image/*` kabul edilir; `style` özniteliklerindeki `url()` ifadeleri de aynı kurallara tabidir.

## Backend sözleşmesi

| WordPress uç noktası | Pollido uç noktası |
|---|---|
| `POST /pollido/v1/context` | — |
| `POST /pollido/v1/evaluate` | `POST /sdk/v1/campaigns/evaluate` |
| `POST /pollido/v1/impression` | `POST /sdk/v1/campaigns/{campaignId}/impression` |
| `POST /pollido/v1/track` | `POST /sdk/v1/campaigns/{campaignId}/{click\|close}` |

Bir değerlendirme birden fazla uygun kampanya döndürürse eklenti aynı anda bir popup gösterir; bağlantı testi `/sdk/v1/config` üzerinden yapılır ve analytics verisi üretmez.

## Filtreler

```php
// API taban adresini değiştirmek için.
add_filter(
    'pollido_wp_api_base_url',
    function (string $baseUrl): string {
        return $baseUrl;
    }
);

// Etkin ayarları değiştirmek için.
add_filter(
    'pollido_wp_settings',
    function (array $settings): array {
        $settings['delay_ms'] = 1500;
        return $settings;
    }
);

// Güvenilir reverse proxy CIDR listesi.
add_filter(
    'pollido_wp_trusted_proxy_cidrs',
    function (array $cidrs): array {
        $cidrs[] = '10.0.0.0/8';
        return $cidrs;
    }
);
```

## Geliştirme

```bash
# PHP bağımlılıkları (PHPCS, PHPUnit, PHPCompatibility).
composer install

# Sözdizimi kontrolü, kod standartları, PHP uyumluluğu ve testler.
composer lint
composer phpcs
composer phpcbf   # otomatik düzeltilebilen ihlalleri düzeltir
composer compat   # PHP 7.4+ uyumluluk denetimi
composer test

# Minify edilmiş JavaScript dosyalarını üretir.
npm install
npm run build
npm run check

# Eklenti ikonlarını yeniden üretir (headless Chrome gerekir).
node tools/generate-icon.js

# Çeviri kataloglarını üretir (msgfmt gerekir).
php tools/build-translations.php
msgfmt -o languages/pollido-en_US.mo languages/pollido-en_US.po
msgfmt -o languages/pollido-tr_TR.mo languages/pollido-tr_TR.po

# Kurulabilir ZIP üretir (üst klasör: pollido/).
tools/build-package.sh

# WordPress.org SVN dağıtım ağacını üretir (assets/, trunk/, tags/).
tools/build-svn-release.sh

# WordPress.org dizin başvurusu için İngilizce readme ile dağıtım ağacı.
POLLIDO_README=readme.en_US.txt tools/build-svn-release.sh
```

CI yapılandırması `.github/workflows/ci.yml` içindedir; PHP 7.4, 8.2 ve 8.3 sürümlerinde lint, PHPCS, uyumluluk ve birim testlerini, ayrıca JavaScript sözdizimi, minify dosyalarının ve ikonun güncelliğini kontrol eder.

## Görseller

| Dosya | Kullanım |
|---|---|
| `assets/images/pollido-mark.svg` | Marka dosyasının kendisi (uygulamadaki `fePollidoApp/public/pollido-mark.svg` ile aynı) |
| `assets/images/icon-128x128.png` | WordPress.org eklenti ikonu (standart boyut) |
| `assets/images/icon-256x256.png` | WordPress.org yüksek çözünürlüklü ikon (Retina) |
| `assets/images/icon.svg` | WordPress.org vektör ikon (PNG yedek zorunludur) |
| `assets/images/icon-32.png` | WordPress yönetim menüsü ikonu |
| `assets/screenshots/screenshot-1.png` | Genel bakış paneli |
| `assets/screenshots/screenshot-2.png` | Ayarlar ekranı |
| `assets/screenshots/screenshot-3.png` | Eklentiler ekranı |

İkonlar `tools/generate-icon.js` ile üretilir: marka, WordPress eklenti ikonu düzenine uygun koyu renkli yuvarlak köşeli bir zemine ortalanarak yerleştirilir ve PNG çıktıları headless Chrome ile vektör kaynaktan rasterleştirilir. Böylece SVG ve PNG dosyaları her zaman birbiriyle tutarlı kalır.

Ekran görüntüleri headless Chrome üzerinden `tools/capture-screenshots.js` ile üretilir (CDP üzerinden 1200×900 @2x).

## WordPress.org dağıtımı

`tools/build-svn-release.sh` komutu, eklenti deposunun beklediği SVN düzenini üretir:

```text
build/svn/pollido/
  assets/            <- depo seviyesi varlıklar (trunk'in yanında)
    icon-128x128.png
    icon-256x256.png
    icon.svg
    screenshot-1.png
    screenshot-2.png
    screenshot-3.png
  trunk/             <- geliştirme sürümü
  tags/0.3.1/        <- yayınlanan sürüm
```

WordPress.org ikonu ve ekran görüntülerini `trunk/assets` içinden değil, **depo kökündeki `assets/`** klasöründen okur. Bu nedenle ikon ve ekran görüntüleri trunk kopyasında `assets/images` ve `assets/screenshots` altında tutulur, dağıtım ağacına ise yukarıdaki adlarla kopyalanır.

Yükleme sonrası MIME türleri bir kez tanımlanmalıdır:

```bash
svn propset svn:mime-type image/png assets/*.png
svn propset svn:mime-type image/svg+xml assets/*.svg
```

Sürüm yayını:

```bash
POLLIDO_README=readme.en_US.txt tools/build-svn-release.sh
svn import build/svn/pollido/trunk  https://plugins.svn.wordpress.org/pollido/trunk/ -m 'Pollido 0.3.1'
svn import build/svn/pollido/assets  https://plugins.svn.wordpress.org/pollido/assets/ -m 'Pollido 0.3.1 assets'
svn cp https://plugins.svn.wordpress.org/pollido/trunk \
    https://plugins.svn.wordpress.org/pollido/tags/0.3.1 -m 'Tag 0.3.1'
```

### Plugin header kararları

- **`Icon URI` eklenmedi.** WordPress.org ikonu depo kökündeki `assets/icon-256x256.png` ve `assets/icon.svg` dosyalarından sunar; uzak bir `Icon URI` eklemek kırık bağlantı riski taşır ve gereksizdir.
- **`Update URI` eklenmedi.** Bu başlık, eklenti kendi güncelleme sunucusunu bildirmek için kullanılır. WordPress.org dizininde barındırılan eklentilerde tanımlanırsa dizin güncellemeleri devre dışı kalır.
- **`Stable tag: 0.3.1`** `readme.txt` başlığında `pollido.php` içindeki `Version` değeriyle ve SVN `tags/0.3.1` etiketiyle eşleşir.

### Readme dili

Dizin başvurusu İngilizce `readme.txt` bekler. Depodaki `readme.txt` Türkçedir (ürünün birincil dili) ve Türkçe okuyucular için korunmuştur. İngilizce varyant `readme.en_US.txt` dosyasındadır ve dağıtım ağacı `POLLIDO_README=readme.en_US.txt` değişkeniyle üretilir.

## Çeviriler

Kaynak dil Türkçedir. `languages/pollido.pot` şablon dosyası, `pollido-tr_TR` ve `pollido-en_US` katalogları ise derlenmiş `.mo` dosyalarıdır. Yeni metin eklediğinizde:

```bash
xgettext --language=PHP --from-code=UTF-8 --package-name=Pollido --package-version=0.3.1 \
  --add-comments=translators --keyword=__ --keyword=_e --keyword=esc_html__ \
  --keyword=esc_html_e --keyword=esc_attr__ --keyword=esc_attr_e \
  -o languages/pollido.pot pollido.php includes/*.php uninstall.php
```

## Paketleme

```bash
tools/build-package.sh
```

Arşiv, üst düzeyde `pollido/` klasörü içermelidir; aksi halde WordPress klasörü ZIP dosya adından türetir ve eklenti klasörü yanlış adla kurulur. Paket yalnızca çalışma zamanı dosyalarını içerir (`tools/`, `vendor/` ve `node_modules/` dağıtıma dahil edilmez). WordPress.org için ekran görüntüleri ve eklenti ikonu ayrıca hazırlanmalıdır; GPL-2.0 lisans metni pakete dahildir.

## Gizlilik

- Anonim ziyaretçiler için rastgele ve imzalı `pollido_anonymous_id` cookie'si oluşturulur; cookie `HttpOnly` olarak tutulur.
- Hız sınırı sayaçları, tekrar oynatma kayıtları ve kısa ömürlü değerlendirme sonuçları WordPress veritabanındaki `wp_pollido_guards` tablosunda saklanır; anahtarlar karma olarak tutulur ve süreleri dolduğunda temizlenir.
- Giriş yapmış WordPress kullanıcılarında kararlı ve pseudonym (`wp_<id>`) kimlik gönderilir. Bu değer doğrudan kişisel veri değilse de hesap sahibiyle ilişkilendirilebilir.
- Sayfa URL'si/yolu, dil, oturum durumu ve etkileşim türü Pollido backend'ine gönderilir.
- E-posta, ad, telefon veya diğer kişisel iletişim bilgileri gönderilmez.
- Site sahibi, ziyaretçi verisinin üçüncü taraf bir işlemciye aktarılması için geçerli rıza ve gizlilik metni sağlamaktan sorumludur.
- Eklenti kaldırıldığında ayarlar, site token'ı, koruma tablosu ve anonim cookie silinir.
