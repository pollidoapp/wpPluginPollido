=== Pollido ===
Contributors: pollido
Tags: popup, marketing, campaign, personalization, analytics
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress sitelerinde Pollido popup kampanyalarını gösterir, gösterim ve etkileşimleri ölçer.

== Description ==

Pollido eklentisi, Pollido panelinde yayınlanan popup kampanyalarını WordPress sitenize bağlar.

Kampanya içeriği, A/B testleri, onay ve yayınlama iş akışı mevcut Pollido panelinde yürütülür. WordPress tarafında API bağlantısını, otomatik gösterim kurallarını, kullanıcı kapsamını, gecikmeyi, snooze ayarını ve yol istisnalarını yönetirsiniz.

Özellikler:

* Public API anahtarını WordPress sunucusunda güvenli biçimde saklar
* Sayfa yüklendikten sonra taze HMAC imzalı sayfa bağlamı üretir
* Sayfa görüntüleme, impression, click ve close olaylarını backend'e bildirir
* `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page` ve `Pollido.close` JavaScript API'si
* SPA rota değişimlerinde otomatik sayfa görüntüleme takibi
* WooCommerce siparişlerini teşekkür sayfasında otomatik olarak satış olayı olarak bildirir
* İsteğe bağlı Google Analytics 4 / Meta Pixel olay köprüsü ve JSON-LD Product Viewed yedeği
* Atomik veritabanı tablosunda hız sınırı ve tekrar oynatma koruması
* Güvenilir reverse proxy CIDR listesiyle istemci IP çözümlemesi
* Kampanya HTML'sini katı CSP'li sandboxed iframe içinde, tema CSS'inden yalıtarak gösterir
* Giriş yapmış ve giriş yapmamış ziyaretçileri ayrı hedefler
* URL joker karakterli yol istisnaları
* İmzalı ve `HttpOnly` anonim ziyaretçi cookie'si
* Manuel kampanya tetikleme için shortcode
* Programatik olarak üretilen eklenti ikonu ve WordPress yönetim menüsü ikonu

== Screenshots ==

1. Pollido genel bakış sayfası: kampanya yönetimi ve manuel tetikleme shortcode'u.
2. Pollido ayarları: API adresi, public API anahtarı, kullanıcı kapsamı, yol istisnaları, güvenilir proxy CIDR listesi ve bağlantı testi.
3. Eklentiler ekranında Pollido'nun etkin durumda listelenmesi.

== Installation ==

1. `pollido` klasörünü `/wp-content/plugins/` dizinine yükleyin veya ZIP dosyasını WordPress yönetim ekranından kurun.
2. **Pollido > Ayarlar** bölümünü açın.
3. API adresini doğrulayın (varsayılan: `https://api.pollido.com`).
4. Pollido panelinde oluşturduğunuz **public (`pk_`)** API anahtarını girin.
5. **Bağlantıyı test et** düğmesiyle API anahtarını doğrulayın.
6. Otomatik gösterim ve kullanıcı kapsamı seçeneklerini kaydedin.
7. Site reverse proxy arkasındaysa yalnızca gerçek proxy CIDR aralıklarını güvenilir proxy listesine ekleyin.
8. Pollido panelinde (`https://pollido.com/app/dashboard`) bir Web uygulaması oluşturup development ortamında bir test kampanyası yayınlayın; kurala uyan bir sayfayı ziyaret ederek popup'ın göründüğünü ve gösterim sayacının arttığını doğrulayın.
9. Test sonrası canlı `pk_live_` anahtarına geçin. Olay ve satış atıfları gerekiyorsa **Otomatik olay takibi** veya **WooCommerce satış takibi** seçeneklerini etkinleştirin.

Kampanyalar `https://pollido.com/app/dashboard` adresindeki Pollido panelinde oluşturulur ve yayınlanır. Giriş yapan WordPress kullanıcıları `wp_<id>` kimliğiyle otomatik tanıtılır. Kendi kodunuzdan `Pollido.track("Add To Cart", { productId: "123" })`, `Pollido.purchase({ orderId: "ORDER-123" })`, `Pollido.identify("CUSTOMER-123")`, `Pollido.reset()` veya `Pollido.page()` çağırabilirsiniz. Çağrılar script yüklenmeden önce `window.Pollido._q` üzerinden kuyruğa alınabilir.

== External Services ==

Bu eklenti varsayılan olarak `https://api.pollido.com` adresine bağlanır. Bağlantı testi `/sdk/v1/config` uç noktasını kullanır ve analytics verisi üretmez. Kampanya değerlendirme, olay takibi ve etkileşim takibi sırasında anonim ziyaretçi kimliği, sayfa URL'si/yolu, sayfa dili, oturum durumu, kampanya/deneyim kimlikleri, özel olay adları/öznitelikleri, satış sipariş kimlikleri ve impression/click/close olay türü Pollido backend'ine gönderilir. Giriş yapmış kullanıcılarda WordPress kullanıcı kimliği `wp_<id>` biçiminde veya `Pollido.identify()` ile sağladığınız sözde kimlik olarak gönderilebilir. Otomatik olay takibi etkinse Google Analytics 4 veya Meta Pixel kaynaklı e-ticaret olayları (ve JSON-LD ürün verisi) de Pollido olayları olarak iletilir. Bu veriler kampanya hedefleme, sıklık sınırlama, atıf ve etkileşim analitiği için kullanılır.

Ziyaretçi verisi üçüncü taraf bir işlemciyle paylaşıldığında site sahibi geçerli rıza sağlamaktan, gizlilik bildirimi sunmaktan ve uygun çerez yönetimi uygulamaktan sorumludur. Gizlilik ve çerez uygulamaları için lütfen Pollido'nun güncel gizlilik ve çerez politikalarını inceleyin.

Hız sınırı sayaçları, tekrar oynatma kayıtları ve kısa ömürlü değerlendirme sonuçları WordPress veritabanındaki `wp_pollido_guards` tablosunda saklanır. Anahtar değerleri karma olarak tutulur ve süreleri dolduğunda kayıtlar temizlenir. Tablo, eklenti kaldırıldığında silinir.

== Frequently Asked Questions ==

= WordPress shortcode ile kampanya gösterebilir miyim? =

Evet. İçeriğinize `[pollido_button text="Kampanyayı göster"]` ekleyin. Butonu temaya uydurmak için `class` parametresini kullanabilirsiniz:

`[pollido_button text="Fırsatı keşfet" class="my-button"]`

= Shortcode otomatik değerlendirme tetikler mi? =

Otomatik gösterim kapalıyken kampanya yalnızca shortcode butonuna basıldıktan sonra değerlendirilir.

= API anahtarı tarayıcıya açığa çıkıyor mu? =

Hayır. `pk_` anahtarı sunucuda saklanır ve yalnızca WordPress REST proxy uç noktaları üzerinden kullanılır. Siteye özel istek token'ı yalnızca aynı origin'deki proxy isteklerini sınırlamak için kullanılır.

= Eklenti ziyaretçi kişisel verisi topluyor mu? =

Ziyaretçiler için rastgele, imzalı ve `HttpOnly` bir anonim kimlik oluşturulur. WordPress kullanıcısı giriş yapmışsa hesapla ilişkilendirilebilen sözde kimlik (`wp_<id>`) backend'e gönderilir. Sayfa URL'si/yolu, dil, oturum durumu ve etkileşim türü de gönderilir; e-posta adresi, ad veya telefon numarası iletilmez. Ziyaretçi verisi üçüncü taraf bir işlemciyle paylaşıldığında site sahibi geçerli rıza ve gizlilik bildirimi sağlamaktan sorumludur.

= Kampanya içeriğinde hangi HTML etiketleri destekleniyor? =

Kampanya HTML'i istemci tarafında bir allowlist ile temizlenir ve yalnızca listelenen etiket ve öznitelikler korunur. Desteklenenler: metin ve başlık etiketleri (`p`, `h1`-`h6`, `strong`, `em`, `ul`, `ol`, `li`, `dl`, `blockquote`, `code`, `pre` vb.), tablo etiketleri (`table`, `thead`, `tbody`, `tr`, `th`, `td`), `figure`, `details`/`summary`, `img`, `a`, `button` ve `time`. `aria-*` ile `data-pollido-*` / `data-mh-*` öznitelikleri de korunur.

Bilinçli olarak **desteklenmeyenler**: `script`, `iframe`, `object`, `embed`, `form` ve `input`, `svg`, `video`, `audio`, `source` ile `srcset` özniteliği. Bu öğeler kampanya görselleri için gerekli olmadığından saldırı yüzeyini küçük tutmak adına temizleme sırasında kaldırılırlar. Görseller için yalnızca `https`, `http` ve `data:image/*` kaynakları kabul edilir. Google Fonts stil dosyaları (`https://fonts.googleapis.com`) `<link rel="stylesheet">` ile desteklenir.

== Upgrade Notice ==

= 0.3.4 =
Giriş yapmış kullanıcılarda olaylar artık daima sunucunun hesapladığı kimlikle (wp_<id>) işaretlenir; tarayıcının gönderdiği userId yok sayılır.

= 0.3.3 =
Klasik checkout'ta purchase olayı artık tam olarak bir kez gönderilir. Olay kuyruğu senkronize edildi; aynı istekte kuyruğa alınan olaylar kaybolmaz.

= 0.3.2 =
WooCommerce olay yönetimi düzeltildi ve purchase olayı artık blok ödeme sipariş onay sayfasında gönderiliyor. Kullanıcı tanımlama (identify) ve çıkış (reset) akışları sunucunun sağladığı kimlikle senkronize çalışıyor.

= 0.3.1 =
Standart olay takibi eklendi. GA4 veya Meta Pixel kullanıyorsanız **Otomatik olay takibi** ayarını açın.

= 0.3.0 =
Olay, satış, kullanıcı tanımlama ve SPA sayfa takibi eklendi. Yeni ayarlar için **Pollido > Ayarlar** ekranını kontrol edin.

= 0.2.4 =
`style` özniteliklerindeki ve `<style>` etiketlerindeki `http`/`https` görsel `url()` değerleri artık korunuyor; popup görselleri görünür.

= 0.2.3 =
Admin menü ikonu artık **her admin sayfasında** tam opak (inline style via `admin_head`). Önceki sürüm CSS'i yalnızca eklenti sayfalarında yüklüyordu; menü her yerde render ediliyor.

= 0.2.2 =
Admin menü ikonu passive durumda tam opak kalıyor (WP core `opacity: 0.6` geçersiz kılındı). Glow efekti tam opak yapıldı.

= 0.2.1 =
Eklenti ikonu Pollido markasıyla yenilendi (şeffaf arka plan + açık glif), menü ikonu boyutları WordPress standartlarına (20/40px) indirildi. Admin ekran başlıklarına marka logosu eklendi.

= 0.2.0 =
Güvenlik ve güvenilirlik iyileştirmeleri, çeviri desteği ve WordPress kod standartları uyumu eklendi. Yükseltme sonrası **Pollido > Ayarlar** ekranından bağlantı testini bir kez çalıştırın.

== Changelog ==

= 0.3.4 =
* Güvenlik: Giriş yapmış kullanıcılarda `create_page_context()` ve REST `event()` ucunda sunucunun hesapladığı `userId` tercih edilir. Tarayıcının gönderdiği `userId` yalnızca anonim ziyaretçilerde (manuel `Pollido.identify()` akışı) dikkate alınır; böylece olaylar sunucunun hesaplamadığı bir kimliğe asla atanamaz.
* `create_page_context()` kimlik kuralları için birim testleri eklendi (`tests/UserIdentityTest.php`).

= 0.3.3 =
* Klasik checkout'ta `purchase` artık tam olarak bir kez gönderiliyor: `maybe_render_order_received_purchase` yedeği ve `woocommerce_thankyou` kancası tarafından işaretlendikten sonra `render_woocommerce_purchase` atlanır.
* Olay kuyruğu, `setcookie` çerez değeriyle (`$_COOKIE`) senkron kalacak şekilde düzeltildi; aynı istekte kuyruğa alınan olaylar artık düşmüyor.

= 0.3.2 =
* `woocommerce_add_to_cart` parametre sırası düzeltildi: `product_id` artık miktardan önce gelir; `Add To Cart` olayları doğru ürün kimliği ve miktarıyla gönderilir.
* `woocommerce_cart_item_removed` artık `WC_Cart::removed_cart_contents` kaynağından okur; `Remove From Cart` olayları tetiklenir.
* Purchase olayı artık blok ödeme sipariş onay sayfasında (`order-received`) gönderiliyor: sipariş anahtarı doğrulandıktan sonra `purchase` olayı yayılır. Klasik teşekkür şablonuyla çift gönderilme koruması eklendi.
* `identify`/`reset` akışı düzeltildi: sunucunun sağladığı `userId` artık SDK tarafından okunur. Kullanıcılar girişte otomatik tanımlanır, çıkışta kimlik temizlenir (anonim ziyaretçi kimliği korunur).
* `PollidoWP` yapılandırmasına `userId` eklendi.

= 0.3.1 =
* `Pollido_Standard_Events` modülü eklendi: GA4'ün ve Meta Pixel'in hiç göndermediği standart olaylar (`Coupon Applied`, `Login`, `Sign Up`) otomatik bildirilir.
* Otomatik olay takibi kapalıyken `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed` ve `Begin Checkout` olayları da eklenti tarafından gönderilir.
* AJAX, REST ve giriş istekleri sırasında tetiklenen olaylar kısa ömürlü bir cookie'de kuyruğa alınır ve sonraki sayfa yüklemesinde aktarılır.
* Yeni ayar: **Pollido > Ayarlar > Standart olaylar** (varsayılan açık). Olay listesi `pollido_standard_events` filtresiyle özelleştirilebilir.

= 0.3.0 =
* `Pollido` JavaScript API'si eklendi: `init`, `identify`, `reset`, `track`, `purchase`, `page` ve `close`; script yüklenmeden önce yapılan çağrılar kuyruğa alınır.
* Public REST proxy'ye `/page` ve `/event` uç noktaları eklendi; olay adları ve öznitelikler backend SDK sınırlarına göre doğrulanır.
* `$purchase` olayları `orderId` ile gönderilir; WooCommerce siparişleri teşekkür sayfasında otomatik bildirilir.
* Sayfa görüntüleme ve kampanya değerlendirmesi SPA rota değişimlerinde çalışır; `track_page_views` ayarıyla kapatılabilir.
* Google Analytics 4 / Meta Pixel olay köprüsü ve JSON-LD Product Viewed yedeği `auto_track` ayarıyla etkinleştirilebilir.
* Giriş yapan WordPress kullanıcıları için otomatik `wp_<id>` kimliğine ek olarak `Pollido.identify()` ile özel kullanıcı tanımlama eklendi.
* Google Fonts stil bağlantıları popup iframe'i içinde güvenle korunur.
* Genel Bakış ekranı yeniden tasarlandı: durum özeti, kurulum ilerlemesi, adım adım kontrol listesi, dinamik "Sıradaki adım" yönlendirmesi ve entegrasyon durum kartları.
* Yönetim ekranlarına dokümantasyonla uyumlu test/canlı anahtar uyarısı, kopyalanabilir olay/satış örnekleri ve CSP rehberi eklendi.

= 0.2.4 =
* Popup görselleri düzeltildi: CSS `url()` temizleme artık `http`, `https` ve güvenli `data:image/*` kaynaklarına izin veriyor.
* Önceki sürümde HTTPS görsel URL'leri `none` ile değiştirildiğinden arka plan görselleri görüntülenmiyordu.

= 0.2.3 =
* Admin menü ikonu opaklık düzeltmesi — inline style via `admin_head` (her admin sayfasında çalışır).
* Önceki sürüm CSS'i yalnızca eklenti sayfalarında yüklüyordu; menü her sayfada render edilir.

= 0.2.2 =
* Admin menü ikonu passive durumda tam opak kalır (WP core `opacity: 0.6` geçersiz kılındı).
* Glow filtresi `flood-opacity` kaldırıldı, tam opak yapıldı.
* Menü ikonu için `opacity: 1` admin CSS geçersiz kılma eklendi.

= 0.2.1 =
* Eklenti ikonu Pollido markasıyla (`pollido-mark.svg`) tamamen yenilendi.
* İkon arka planı şeffaf yapıldı; glif passive menü durumunda görünür kalır.
* Menü ikonu boyutları WP standartlarına indirildi: 20px (normal) / 40px (retina).
* Admin sayfa başlıklarına marka logosu (20x20) eklendi.
* `icon-20.png`, `icon-40.png` eklendi; `icon-32.png` geriye uyumluluk için korundu.
* İkon üretimi headless Chrome + CDP ile vektör kaynaktan (tekrarlanabilir).
* Ekran görüntüleri yeni ikonla yeniden alındı.

= 0.2.0 =
* Aktivasyonu engelleyen PHP sözdizimi hatası düzeltildi (`isset()` bir fonksiyon çağrısına uygulanmıştı).
* API anahtarı ayar sayfası HTML'inden kaldırıldı; yalnızca maskeli bir ipucu gösteriliyor.
* Kullanılmayan "legacy context" REST dalı kaldırıldı.
* REST proxy istekleri için origin kontrolleri sıkılaştırıldı (`Sec-Fetch-Site: same-origin` zorunlu).
* Depolama şema kontrolü artık her istekte çalışmıyor; yalnızca aktivasyonda ve admin ekranlarında çalışır.
* Eşzamanlı değerlendirme bekleme süresi üstel geri çekilmeli polling ile sınırlandırıldı.
* Impression ve track istekleri geçici hatalarda otomatik yeniden denenir.
* Çeviri desteği eklendi (`load_plugin_textdomain`, `languages/pollido.pot`, Türkçe ve İngilizce kataloglar).
* Bağlantı testi sonucu URL yerine sunucu tarafında saklanır; isteğin sağladığı metinler artık yazdırılmıyor.
* WordPress kod standartlarına uyum sağlandı; PHPCS/PHPUnit/CI altyapısı eklendi.
* Kampanya HTML allowlist'i genişletildi ve desteklenen etiketler dokümante edildi.
* Minify edilmiş JavaScript dosyaları ve tekrarlanabilir build script'i eklendi.
* Programatik üretilen eklenti ikonu eklendi ve admin menüsü ikonu olarak kullanılmaya başlandı.
* Dağıtım ekran görüntüleri, WordPress.org ikon/ekran görüntüsü varlıkları ve tekrarlanabilir paketleme script'i eklendi.
* Eklenti ikonu Pollido markasıyla değiştirildi; ikonlar artık vektör kaynaktan üretiliyor (headless Chrome).
* WordPress.org dizin başvurusu için İngilizce readme (`readme.en_US.txt`) ve SVN dağıtım ağacı script'i eklendi.

= 0.1.1 =
* İlk hibrit WordPress entegrasyonu.
* API anahtarı ve bağlantı ayarları eklendi.
* Otomatik ve shortcode tabanlı kampanya gösterimi eklendi.
* Impression, click ve close takibi eklendi.
* Sandboxli iframe, katı CSP ve HTML temizleme eklendi.
* Önbellek dostu taze sayfa bağlamı bootstrap uç noktası eklendi.
* Atomik hız sınırı, değerlendirme idempotency ve takip olayı korumaları eklendi.
* Güvenilir reverse proxy CIDR yapılandırması eklendi.