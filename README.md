# Pollido WordPress Eklentisi

Pollido kampanyalarını WordPress sitelerinde göstermek için hazırlanmış hibrit entegrasyon eklentisi. Kampanya yönetimi mevcut [Pollido panelinde](https://pollido.com/app/dashboard) kalır; WordPress tarafında bağlantı, otomatik gösterim ve temel kullanıcı kapsamı ayarları bulunur.

## Özellikler

- `pk_` public API anahtarını WordPress veritabanında, sunucu tarafında saklama
- Aynı origin üzerinden çalışan `pollido/v1` REST proxy uçları
- Sayfa yüklendikten sonra taze HMAC imzalı bağlam üreten `context` akışı
- `evaluate`, `impression`, `click` ve `close` akışları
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
```

CI yapılandırması `.github/workflows/ci.yml` içindedir; PHP 7.4, 8.2 ve 8.3 sürümlerinde lint, PHPCS, uyumluluk ve birim testlerini, ayrıca JavaScript sözdizimi ve minify dosyaların güncelliğini kontrol eder.

## Paketleme

```bash
cd ..
mkdir -p build/pollido
cp -R wpPluginPollido/* build/pollido/
cd build && zip -r ../pollido.zip pollido
```

Arşiv, üst düzeyde `pollido/` klasörü içermelidir; aksi halde WordPress klasörü ZIP dosya adından türetir ve eklenti klasörü yanlış adla kurulur. WordPress.org için ekran görüntüleri ve eklenti ikonu ayrıca hazırlanmalıdır; GPL-2.0 lisans metni pakete dahildir.

## Gizlilik

- Anonim ziyaretçiler için rastgele ve imzalı `pollido_anonymous_id` cookie'si oluşturulur; cookie `HttpOnly` olarak tutulur.
- Hız sınırı sayaçları, tekrar oynatma kayıtları ve kısa ömürlü değerlendirme sonuçları WordPress veritabanındaki `wp_pollido_guards` tablosunda saklanır; anahtarlar karma olarak tutulur ve süreleri dolduğunda temizlenir.
- Giriş yapmış WordPress kullanıcılarında kararlı ve pseudonym (`wp_<id>`) kimlik gönderilir. Bu değer doğrudan kişisel veri değilse de hesap sahibiyle ilişkilendirilebilir.
- Sayfa URL'si/yolu, dil, oturum durumu ve etkileşim türü Pollido backend'ine gönderilir.
- E-posta, ad, telefon veya diğer kişisel iletişim bilgileri gönderilmez.
- Site sahibi, ziyaretçi verisinin üçüncü taraf bir işlemciye aktarılması için geçerli rıza ve gizlilik metni sağlamaktan sorumludur.
- Eklenti kaldırıldığında ayarlar, site token'ı, koruma tablosu ve anonim cookie silinir.
