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

Pollido eklentisi, Pollido yönetim panelinde yayınlanan popup kampanyalarını WordPress sitenize bağlar.

Kampanya içeriği, A/B testleri, onay ve yayınlama süreçleri mevcut Pollido panelinde yürütülür. WordPress tarafında API bağlantısı, otomatik gösterim kuralları, kullanıcı kapsamı, gecikme, snooze ve yol istisnaları yönetilir.

Özellikler:

* Public API anahtarını WordPress sunucusunda güvenli biçimde saklama
* Sayfa yüklendikten sonra taze HMAC imzalı sayfa bağlamı üretme
* Sayfa görüntüleme, impression, click ve close olaylarını backend'e gönderme
* `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page` ve `Pollido.close` JavaScript API'si
* SPA rota değişimlerinde otomatik sayfa görüntüleme takibi
* WooCommerce siparişlerini teşekkür sayfasında otomatik satış olayı olarak bildirme
* Google Analytics 4 / Meta Pixel olay köprüsü ve JSON-LD Product Viewed yedeği (isteğe bağlı)
* Atomik veritabanı tablosunda hız sınırı ve tekrar oynatma kontrolleri
* Güvenilir reverse proxy CIDR listesiyle istemci IP çözümlemesi
* Kampanya HTML'sini sandboxed iframe ve katı CSP içinde, tema CSS'inden yalıtarak gösterme
* Giriş yapmış ve giriş yapmamış ziyaretçileri ayrı hedefleme
* URL joker karakterli yol istisnaları
* İmzalı ve `HttpOnly` anonim ziyaretçi cookie'si
* Manuel kampanya tetikleme shortcode'u
* Programatik olarak üretilen eklenti ikonu ve WordPress yönetim menüsü ikonu

== Screenshots ==

1. Pollido genel bakış paneli: kampanya yönetimi ve manuel tetikleme shortcode'u.
2. Pollido ayarları: API adresi, public API anahtarı, kullanıcı kapsamı, yol istisnaları, güvenilir proxy CIDR listesi ve bağlantı testi.
3. Eklentiler ekranında Pollido'nun etkin durumda görünmesi.

== Installation ==

1. `pollido` klasörünü `/wp-content/plugins/` dizinine yükleyin veya ZIP dosyasını WordPress yönetim ekranından kurun.
2. **Pollido > Ayarlar** bölümünü açın.
3. API adresini (varsayılan: `https://api.pollido.com`) doğrulayın.
4. Pollido panelinden oluşturduğunuz **public (`pk_`)** API anahtarını girin.
5. **Bağlantıyı test et** düğmesini kullanarak API anahtarını doğrulayın.
6. Otomatik gösterim ve kullanıcı kapsamı seçeneklerini kaydedin.
7. Site reverse proxy arkasındaysa yalnızca gerçek proxy CIDR aralıklarını güvenilir proxy listesine ekleyin.
8. Pollido panelinde (`https://pollido.com/app/dashboard`) Web uygulaması oluşturup development ortamında bir test kampanyası yayınlayın; sayfa kuralına uyan sayfayı ziyaret ederek popup'ı ve gösterim sayacını doğrulayın.
9. Test tamamlandıktan sonra canlı `pk_live_` anahtarına geçin. Olay, satış ve kullanıcı takibi için gerekirse **Otomatik olay takibi** veya **WooCommerce satış takibi** seçeneklerini açın.

Kampanya oluşturma ve yayınlama işlemleri `https://pollido.com/app/dashboard` adresindeki Pollido panelinde yapılır. Giriş yapan WordPress kullanıcıları `wp_<id>` kimliğiyle otomatik tanıtılır. Kendi kodunuzdan `Pollido.track("Add To Cart", { productId: "123" })`, `Pollido.purchase({ orderId: "SIPARIS-123" })`, `Pollido.identify("MUSTERI-123")`, `Pollido.reset()` veya `Pollido.page()` çağrılarını kullanabilirsiniz. Çağrılar `window.Pollido._q` kuyruğu üzerinden script yüklenmeden önce de yapılabilir.

== External Services ==

Bu eklenti, varsayılan olarak `https://api.pollido.com` adresine bağlanır. Bağlantı testi `/sdk/v1/config` uç noktasını kullanır ve analytics verisi üretmez. Kampanya değerlendirme, olay ve etkileşim takibi sırasında anonim ziyaretçi kimliği, sayfa URL'si/yolu, sayfa dili, oturum durumu, kampanya/deneyim kimlikleri, özel olay adları/alanları, satış sipariş kimlikleri ve impression/click/close olay türü Pollido backend'ine gönderilir. Giriş yapmış kullanıcılarda WordPress kullanıcı kimliği `wp_<id>` biçiminde veya `Pollido.identify()` ile verdiğiniz sözde kimlik gönderilebilir. Otomatik olay takibi açıksa Google Analytics 4 veya Meta Pixel e-ticaret olayları (ve JSON-LD ürün verisi) Pollido olayları olarak iletilir. Bu veriler kampanya hedefleme, sıklık sınırı, atıf ve etkileşim analitiği için kullanılır.

Verilerin üçüncü taraf bir işlemciye aktarılması için site sahibi geçerli rıza, gizlilik bildirimi ve uygun çerez yönetimi sağlamaktan sorumludur. Gizlilik ve çerez uygulamaları için Pollido'nun güncel gizlilik ve çerez politikaları incelenmelidir.

Hız sınırı sayaçları, tekrar oynatma kayıtları ve kısa ömürlü değerlendirme sonuçları WordPress veritabanındaki `wp_pollido_guards` tablosunda saklanır. Anahtar değerleri karma olarak tutulur ve kayıtların süresi dolduğunda temizlenir. Eklenti kaldırıldığında bu tablo da silinir.

== Frequently Asked Questions ==

= WordPress shortcode kullanarak kampanyayı gösterebilir miyim? =

Evet. İçeriğe `[pollido_button text="Kampanyayı göster"]` ekleyin. Butonu temaya uyarlamak için `class` parametresini kullanabilirsiniz:

`[pollido_button text="Fırsatı keşfet" class="my-button"]`

= Shortcode kullanılırsa otomatik değerlendirme yapılır mı? =

Otomatik gösterim ayarı kapalıysa yalnızca shortcode butonu basıldığında kampanya değerlendirilir.

= API anahtarı tarayıcıya gösteriliyor mu? =

Hayır. `pk_` anahtarı sunucu tarafında saklanır ve WordPress REST proxy uçları üzerinden kullanılır. Siteye özel istek token'ı yalnızca aynı origin'deki proxy isteklerini sınırlamak için kullanılır.

= Eklenti ziyaretçi kişisel verisi topluyor mu? =

Ziyaretçiler için rastgele, imzalı ve `HttpOnly` bir anonim kimlik oluşturulur. WordPress kullanıcısı giriş yapmışsa hesapla ilişkilendirilebilen sözde-kimlik (`wp_<id>`) backend'e gönderilir. Sayfa URL'si/yolu, dil, oturum durumu ve etkileşim türü de gönderilir; e-posta adresi, ad veya telefon gönderilmez. Ziyaretçi verisinin üçüncü taraf bir işlemciye aktarılması için site sahibi geçerli rıza ve gizlilik metni sağlamaktan sorumludur.

= Kampanya HTML'inde hangi etiketler destekleniyor? =

Kampanya HTML'i istemci tarafında bir allowlist ile temizlenir ve yalnızca
listede yer alan etiket ve öznitelikler korunur. Desteklenenler: metin ve
başlık etiketleri (`p`, `h1`-`h6`, `strong`, `em`, `ul`, `ol`, `li`, `dl`,
`blockquote`, `code`, `pre` vb.), tablo etiketleri (`table`, `thead`, `tbody`,
`tr`, `th`, `td`), `figure`, `details`/`summary`, `img`, `a`, `button` ve
`time`. `aria-*` ve `data-pollido-*` / `data-mh-*` öznitelikleri de korunur.

Bilinçli olarak **desteklenmeyenler**: `script`, `iframe`, `object`, `embed`,
`form` ve `input`, `svg`, `video`, `audio`, `source` ile `srcset` özniteliği.
Bu etiketler kampanya görselleri için gerekli olmadığından saldırı yüzeyini
küçük tutmak adına temizleme sırasında kaldırılırlar. Görseller için yalnızca
`https`, `http` ve `data:image/*` kaynakları kabul edilir. Google Fonts stil dosyaları (`https://fonts.googleapis.com`) `<link rel="stylesheet">` etiketiyle kullanılabilir.

== Upgrade Notice ==

= 0.3.4 =
Giriş yapmış kullanıcılarda olaylar artık yalnızca sunucunun hesapladığı kimlikle (wp_<id>) işaretlenir; tarayıcının gönderdiği userId yok sayılır.

= 0.3.3 =
Klasik checkout'ta sipariş satışı artık tek sefer gönderilir. Olay kuyruğu, aynı istekte alınan olayları silmeyeceğinde senkronize edildi.

= 0.3.2 =
Alınan olaylarda WooCommerce hataları düzeltildi ve blok ödeme onay sayfasında sipariş satışı artık gönderiliyor. Kullanıcı tanımlama (identify) ve çıkış (reset) akışı artık sunucu kimliğiyle senkronize çalışıyor.

= 0.3.1 =
Standart olay takibi eklendi. GA4 veya Meta Pixel kullanıyorsanız **Otomatik olay takibi** ayarını açmayı unutmayın.

= 0.3.0 =
Olay, satış, kullanıcı tanımlama ve SPA sayfa takibi eklendi. Yeni ayarlar için **Pollido > Ayarlar** ekranını kontrol edin.

= 0.2.4 =
Kampanya içeriğindeki `style` özniteliklerinde ve `<style>` etiketlerinde `http`/`https` görsel `url()` değerleri artık korunuyor; popup görselleri görünür.

= 0.2.3 =
Admin menü ikonu artık **her admin sayfasında** tam opak (inline style via `admin_head`). Önceki versiyonda CSS sadece plugin sayfalarında yükleniyordu.

= 0.2.2 =
Admin menü ikonu passive durumda da tam opak görünüyor (WP core `opacity: 0.6` override eklendi). Glow efekti tam opak yapıldı.

= 0.2.1 =
Eklenti ikonu Pollido markasıyla yenilendi (şeffaf arka plan + parlak glif), menü ikonu boyutları WordPress standartlarına (20/40px) indirildi. Admin başlığında marka logosu eklendi.

= 0.2.0 =
Güvenlik ve güvenilirlik iyileştirmeleri, çeviri desteği ve WordPress kod standartlarına uyum eklendi. Yükseltme sonrası **Pollido > Ayarlar** ekranından bağlantı testini bir kez çalıştırmanız önerilir.

== Changelog ==

= 0.3.4 =
* Güvenlik: Giriş yapmış kullanıcılarda `create_page_context()` ve REST `event()` uçlarında sunucu tarafı `userId` tercih edilir. İstemcinin gönderdiği `userId` yalnızca anonim ziyaretçilerde (manuel `Pollido.identify()` akışı) geçerlidir; böylece olaylar sunucunun hesaplamadığı bir kimliğe atanamaz.
* `create_page_context()` kimlik davranışı için birim testleri eklendi (`tests/UserIdentityTest.php`).

= 0.3.3 =
* Klasik checkout'ta `purchase` artık tek sefer gönderiliyor: teslim paketi `maybe_render_order_received_purchase` ve `woocommerce_thankyou` çakıştığında `render_woocommerce_purchase` zaten işaretlediği için atlanır.
* Olay kuyruğu, aynı istekte `setcookie` ile güncellenen çerez değerinin takip edilmesini sağlayan `$_COOKIE` senkronizasyonu ile düzeltildi.

= 0.3.2 =
* `woocommerce_add_to_cart` parametre sırası düzeltildi: `product_id` artık miktarın önüne geçti, dolayısıyla `Add To Cart` olayları doğru ürün kimliği ve miktarı ile gönderiliyor.
* `woocommerce_cart_item_removed` artık `WC_Cart::removed_cart_contents` kaynağından okuyor; `Remove From Cart` olayları tetikleniyor.
* Blok ödeme onay sayfasında (`order-received`) sipariş satışı artık gönderiliyor: sipariş anahtarı doğrulandıktan sonra `purchase` olayını üretir. Klasik teşekkür şablonu ile çakışmaya karşı koruma eklendi.
* `identify`/`reset` akışı düzeltildi: sunucu tarafındaki `userId` artık SDK tarafından okunuyor; giriş yaparken kullanıcı otomatik tanımlanıyor, çıkış yapınca kimlik temizleniyor (anonim ziyaretçi kimliği korunuyor).
* `PollidoWP` yapılandırmasına `userId` eklendi.

= 0.3.1 =
* `Pollido_Standard_Events` modülü eklendi: GA4 ve Meta Pixel'in göndermediği standart olaylar (`Coupon Applied`, `Login`, `Sign Up`) otomatik olarak gönderilir.
* Otomatik olay takibi kapalıyken `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed` ve `Begin Checkout` olayları da eklentiden gönderilir.
* AJAX, REST ve oturum açma isteklerinde tetiklenen olaylar kısa ömürlü bir çerezle kuyruğa alınır ve sonraki sayfa yüklenişinde SDK'ya aktarılır.
* Yeni ayar: **Pollido > Ayarlar > Standart olaylar** (varsayılan açık). Olay listesi `pollido_standard_events` filtresiyle özelleştirilebilir.

= 0.3.0 =
* `Pollido` JavaScript API'si eklendi: `init`, `identify`, `reset`, `track`, `purchase`, `page`, `close`; script yüklenmeden önce çağrılar kuyruğa alınır.
* Public REST proxy'ye `/page` ve `/event` uç noktaları eklendi; olay adı ve alanları backend SDK sınırlarına göre doğrulanır.
* `$purchase` olayı `orderId` ile gönderilir; WooCommerce teşekkür sayfasında sipariş otomatik bildirilir.
* SPA rota değişimlerinde sayfa görüntüleme ve kampanya değerlendirmesi yapılır; `track_page_views` ayarıyla kapatılabilir.
* Google Analytics 4 / Meta Pixel olay köprüsü ve JSON-LD Product Viewed yedeği `auto_track` ayarıyla etkinleştirilir.
* Giriş yapan WordPress kullanıcıları için `wp_<id>` kimliği yanı sıra `Pollido.identify()` ile özel kullanıcı kimliği desteği eklendi.
* Google Fonts stil bağlantıları popup iframe'inde güvenli biçimde korunur.
* Genel Bakış ekranı yenilendi: durum özeti, kurulum ilerlemesi, adım adım kontrol listesi, dinamik "Sıradaki adım" yönlendirmesi ve entegrasyon durum kartları eklendi.
* Yönetim panelinde dokümanlarla uyumlu test/canlı anahtar uyarısı, kopyalanabilir olay/satış örnekleri ve CSP rehberi eklendi.

= 0.2.4 =
* Popup görselleri düzeltildi: CSS `url()` temizleme artık `http`, `https` ve güvenli `data:image/*` kaynaklarına izin veriyor.
* Önceki sürümde HTTPS görsel URL'leri `none` ile değiştirildiği için arka plan görselleri gösterilmiyordu.

= 0.2.3 =
* Admin menü ikonu opacity fix — inline style via `admin_head` (her admin sayfasında çalışır).
* Önceki versiyonda CSS sadece plugin sayfalarında yükleniyordu; menü her sayfada render edilirdi.

= 0.2.2 =
* Admin menü ikonu passive durumda tam opak (WP core `opacity: 0.6` override ile).
* Glow filtresi `flood-opacity` kaldırılarak tam opak yapıldı.
* Admin CSS'e menü ikonu için `opacity: 1` override eklendi.

= 0.2.1 =
* Eklenti ikonu Pollido markasıyla (`pollido-mark.svg`) tamamen yenilendi.
* İkon arka planı şeffaf bırakıldı; passive menü durumunda glif net kalıyor.
* Menü ikonu boyutları WP standartlarına indirildi: 20px (normal) / 40px (retina).
* Admin sayfa başlıklarında marka logosu (20x20) eklendi.
* `icon-20.png`, `icon-40.png` eklendi; `icon-32.png` geriye uyumluluk için korundu.
* İkon üretimi headless Chrome + CDP ile vektör kaynaktan (tekrarlanabilir).
* Ekran görüntüleri yeni ikonla yeniden alındı.

= 0.2.0 =
* Aktivasyonu engelleyen PHP sözdizimi hatası giderildi (`isset()` fonksiyon çağrısına uygulanmıştı).
* API anahtarı ayar sayfasının HTML'inden çıkarıldı; yalnızca maskeli ipucu gösteriliyor.
* Ölü "legacy context" REST dalı kaldırıldı.
* REST proxy istekleri için origin kontrolü sıkılaştırıldı (`Sec-Fetch-Site: same-origin` zorunlu).
* Depolama şema kontrolü her istekten alınıp yalnızca aktivasyon ve admin ekranlarında çalıştırılıyor.
* Eşzamanlı değerlendirme beklemesi üstel geri çekilmeli polling ile sınırlandırıldı.
* Impression ve track istekleri geçici hatalarda otomatik tekrar deniyor.
* Çeviri desteği eklendi (`load_plugin_textdomain`, `languages/pollido.pot`, Türkçe ve İngilizce kataloglar).
* Bağlantı testi sonucu URL yerine sunucu tarafında saklanıyor; istek kaynaklı metinler ekrana basılmıyor.
* WordPress kod standartlarına uyum sağlandı, PHPCS/PHPUnit/CI altyapısı eklendi.
* Kampanya HTML'i allowlist'i geniştirildi ve desteklenen etiketler dokümante edildi.
* Minify edilmiş JavaScript dosyaları ve tekrarlanabilir build script'i eklendi.
* Programatik üretilen eklenti ikonu eklendi ve yönetim menüsü ikonu olarak kullanılmaya başlandı.
* Dağıtım için ekran görüntüleri, WordPress.org ikon/ekran görüntüsü varlıkları ve tekrar üretilebilir paketleme script'i eklendi.
* Eklenti ikonu Pollido markasıyla değiştirildi; ikonlar artık vektör kaynaktan (headless Chrome) üretiliyor.
* WordPress.org dizin başvurusu için İngilizce readme (`readme.en_US.txt`) ve SVN dağıtım ağacı script'i eklendi.

= 0.1.1 =
* İlk hibrit WordPress entegrasyonu.
* API anahtarı ve bağlantı ayarları eklendi.
* Otomatik ve shortcode ile kampanya gösterimi eklendi.
* Impression, click ve close takibi eklendi.
* Sandboxli iframe, katı CSP ve HTML temizleme eklendi.
* Önbellek uyumlu taze sayfa bağlamı bootstrap uç noktası eklendi.
* Atomik hız sınırı, değerlendirme idempotency ve takip olayı korumaları eklendi.
* Güvenilir reverse proxy CIDR yapılandırması eklendi.
