<?php
/**
 * Builds the translation catalogs from the POT template.
 *
 * Usage:
 *   php tools/build-translations.php
 *
 * The English catalog mirrors the source strings, and the Turkish catalog is
 * built from the hand written Turkish translations. Both files are compiled
 * to .mo with msgfmt.
 *
 * @package Pollido
 */

$root = dirname( __DIR__ );
$pot  = $root . '/languages/pollido.pot';

/**
 * Unescapes a gettext string literal.
 *
 * @param string $value Escaped value.
 * @return string
 */
function pollido_unescape( $value ) {
	return strtr(
		$value,
		array(
			'\\n'  => "\n",
			'\\t'  => "\t",
			'\\r'  => "\r",
			'\\"'  => '"',
			'\\\\' => '\\',
		)
	);
}

/**
 * Escapes a string for a gettext catalog.
 *
 * @param string $value Raw value.
 * @return string
 */
function pollido_escape( $value ) {
	$value = str_replace( '\\', '\\\\', $value );
	$value = str_replace( '"', '\\"', $value );
	$value = str_replace( "\n", '\\n', $value );
	$value = str_replace( "\t", '\\t', $value );

	return $value;
}

/**
 * Parses a POT file into catalog entries.
 *
 * @param string $path POT file path.
 * @return array<int, array{references: string, flags: string, comments: string, msgid: string}>
 */
function pollido_parse_pot( $path ) {
	$lines   = file( $path, FILE_IGNORE_NEW_LINES );
	$entries = array();
	$block   = array();

	$flush = static function ( $block ) {
		if ( ! $block ) {
			return null;
		}

		$references = '';
		$flags      = '';
		$comments   = '';
		$msgid      = '';
		$mode       = '';
		$id_parts   = array();

		foreach ( $block as $line ) {
			if ( '#:' === substr( $line, 0, 2 ) ) {
				$references = trim( substr( $line, 2 ) );
				continue;
			}

			if ( '#,' === substr( $line, 0, 2 ) ) {
				$flags = trim( substr( $line, 2 ) );
				continue;
			}

			if ( '#.' === substr( $line, 0, 2 ) ) {
				$comments = trim( substr( $line, 2 ) );
				continue;
			}

			if ( 0 === strpos( $line, 'msgid ' ) ) {
				$mode     = 'id';
				$id_parts = array( trim( substr( $line, 6 ) ) );
				continue;
			}

			if ( 0 === strpos( $line, 'msgstr ' ) ) {
				$mode = 'str';
				continue;
			}

			if ( '"' === substr( $line, 0, 1 ) && 'id' === $mode ) {
				$id_parts[] = trim( $line );
				continue;
			}
		}

		$msgid = '';
		if ( $id_parts ) {
			$decoded = array();

			foreach ( $id_parts as $part ) {
				$decoded[] = pollido_unescape( trim( $part, '"' ) );
			}

			$msgid = implode( '', $decoded );
		}

		if ( '' === $msgid ) {
			return null;
		}

		return array(
			'references' => $references,
			'flags'      => $flags,
			'comments'   => $comments,
			'msgid'      => $msgid,
		);
	};

	foreach ( $lines as $line ) {
		if ( '' === trim( $line ) ) {
			$entry = $flush( $block );
			if ( $entry ) {
				$entries[] = $entry;
			}
			$block = array();
			continue;
		}

		$block[] = $line;
	}

	$entry = $flush( $block );
	if ( $entry ) {
		$entries[] = $entry;
	}

	return $entries;
}

/**
 * Turkish translations for every source string.
 *
 * @return array<string, string>
 */
function pollido_turkish_translations() {
	return array(
		'Pollido' => 'Pollido',
		'Pollido Overview' => 'Pollido Genel Bakış',
		'Overview' => 'Genel Bakış',
		'Pollido Settings' => 'Pollido Ayarları',
		'Settings' => 'Ayarlar',
		'The API address must be a valid HTTPS URL.' => 'API adresi geçerli bir HTTPS adresi olmalıdır.',
		'A public (pk_) API key is required for the WordPress integration.' => 'WordPress entegrasyonu için public (pk_) API anahtarı kullanılmalıdır.',
		'The trusted proxy CIDR list is invalid.' => 'Güvenilir proxy CIDR listesi geçersiz.',
		'The Pollido integration is disabled.' => 'Pollido entegrasyonu devre dışı bırakıldı.',
		'No public API key has been entered yet.' => 'Henüz bir public API anahtarı girilmedi.',
		'The API key was validated during the latest connection test.' => 'API anahtarı son bağlantı testinde doğrulandı.',
		'The API key is saved. The connection test has not been run yet.' => 'API anahtarı kaydedildi. Bağlantı testi henüz çalıştırılmadı.',
		'Campaign management' => 'Kampanya yönetimi',
		'Open Pollido dashboard' => 'Pollido panelini aç',
		'WordPress settings' => 'WordPress ayarları',
		'Manual campaign trigger' => 'Manuel kampanya tetikleyicisi',
		'Plugin' => 'Eklenti',
		'Enable the Pollido integration' => 'Pollido entegrasyonunu etkinleştir',
		'Automatic display' => 'Otomatik gösterim',
		'Evaluate matching campaigns automatically when the page loads' => 'Uygun kampanyaları sayfa yüklenince otomatik değerlendir',
		'Audience' => 'Kullanıcı kapsamı',
		'All visitors' => 'Tüm ziyaretçiler',
		'Logged-in users' => 'Giriş yapmış kullanıcılar',
		'Logged-out visitors' => 'Giriş yapmamış ziyaretçiler',
		'API address' => 'API adresi',
		'Default: https://api.pollido.com' => 'Varsayılan: https://api.pollido.com',
		'Public API key' => 'Public API anahtarı',
		'Clear the stored API key' => 'Kayıtlı API anahtarını temizle',
		'Dashboard URL' => 'Yönetim paneli URL\'si',
		'Display delay' => 'Gösterim gecikmesi',
		'ms' => 'ms',
		'Snooze duration' => 'Tekrar gösterme süresi',
		'hours' => 'saat',
		'Excluded paths' => 'Hariç tutulacak yollar',
		'Enter one path per line. The * and ? wildcards are supported.' => 'Her satıra bir yol yazın. * ve ? joker karakterleri kullanılabilir.',
		'Trusted proxy CIDR list' => 'Güvenilir proxy CIDR listesi',
		'CTA behaviour' => 'CTA davranışı',
		'Open CTA links in a new tab' => 'CTA bağlantısını yeni sekmede aç',
		'Debug' => 'Hata ayıklama',
		'Show detailed debug logs in the browser console' => 'Tarayıcı konsolunda ayrıntılı hata günlükleri göster',
		'Connection test' => 'Bağlantı testi',
		'Test connection' => 'Bağlantıyı test et',
		'You do not have permission to perform this action.' => 'Bu işlem için yetkiniz yok.',
		'Save a public API key first.' => 'Önce bir public API anahtarı kaydedin.',
		'The Pollido API address is invalid.' => 'Pollido API adresi geçersiz.',
		'The Pollido service could not be reached.' => 'Pollido servisine ulaşılamadı.',
		'Pollido rejected the connection test.' => 'Pollido bağlantı testini reddetti.',
		'Pollido returned an invalid response.' => 'Pollido geçersiz bir yanıt döndürdü.',
		'Connection successful. The API key was validated (%s environment).' => 'Bağlantı başarılı. API anahtarı doğrulandı (%s ortamı).',
		'Connection successful. The API key was validated.' => 'Bağlantı başarılı. API anahtarı doğrulandı.',
		'Show campaign' => 'Kampanyayı göster',
		'Invalid Pollido request.' => 'Geçersiz Pollido isteği.',
		'The Pollido request is too large.' => 'Pollido isteği çok büyük.',
		'The Pollido request cannot originate from a different origin.' => 'Pollido isteği farklı bir origin\'den gelemez.',
		'The Pollido request must be sent from the same origin.' => 'Pollido isteği aynı origin üzerinden gönderilmelidir.',
		'The Pollido API key is not configured.' => 'Pollido API anahtarı tanımlı değil.',
		'No context was provided.' => 'Bağlam belirtilmemiş.',
		'The Pollido page context is invalid.' => 'Pollido sayfa bağlamı geçersiz.',
		'The evaluation for this page context is still running.' => 'Bu sayfa bağlamının değerlendirmesi devam ediyor.',
		'The Pollido evaluation result could not be stored.' => 'Pollido değerlendirme sonucu kaydedilemedi.',
		'The event value must be click or close.' => 'event değeri click veya close olmalıdır.',
		'Invalid Pollido page context.' => 'Geçersiz Pollido sayfa bağlamı.',
		'No Pollido campaign is targeted at this visitor or page.' => 'Bu kullanıcı veya sayfa için Pollido kampanyası hedeflenmiyor.',
		'The Pollido context does not match the visitor state.' => 'Pollido bağlamı ziyaretçi durumuyla eşleşmiyor.',
		'Invalid Pollido tracking context.' => 'Geçersiz Pollido takip bağlamı.',
		'The Pollido service rejected the request.' => 'Pollido servisi isteği reddetti.',
		'The Pollido API key was rejected.' => 'Pollido API anahtarı reddedildi.',
		'The Pollido request limit was reached. Please try again later.' => 'Pollido istek sınırına ulaşıldı. Lütfen daha sonra tekrar deneyin.',
		'Too many Pollido requests were sent. Please try again in a moment.' => 'Çok fazla Pollido isteği gönderildi. Lütfen biraz sonra tekrar deneyin.',
		'Invalid Pollido signed token.' => 'Geçersiz Pollido imza token\'ı.',
		'The Pollido request context has expired.' => 'Pollido istek bağlamının süresi doldu.',
		'Stored key: %1$s••••%2$s. The key is never sent to the browser; enter a new key to replace it.' => 'Kayıtlı anahtar: %1$s••••%2$s. Anahtar tarayıcıya gönderilmez; değiştirmek için yeni anahtar girin.',
		'The latest connection test failed. Check the settings page for details.' => 'Son bağlantı testi başarısız oldu. Ayarlar sayfasından ayrıntıları inceleyin.',
		'Creating, approving and publishing campaigns and reviewing statistics are handled in the Pollido dashboard. This WordPress plugin connects the campaigns to your site and reports the interactions back.' => 'Popup oluşturma, onaylama, yayınlama ve istatistikler mevcut Pollido yönetim panelinde yürütülür. WordPress eklentisi kampanyaları siteye bağlar ve etkileşimleri geri gönderir.',
		'Add the shortcode below to your content to show the campaign only when the button is clicked:' => 'İçeriğe aşağıdaki kısa kodu ekleyerek kampanyayı yalnızca butona basıldığında gösterebilirsiniz:',
		'You can also add your own CSS class to the shortcode to match your theme buttons:' => 'Tema butonlarına uyum sağlamak için shortcode sınıfına kendi CSS sınıfınızı da ekleyebilirsiniz:',
		'These settings connect your WordPress site to the Pollido backend and make matching popup campaigns display.' => 'Bu ayarlar WordPress sitesinin Pollido backend\'ine bağlanmasını ve uygun popup kampanyalarının gösterilmesini sağlar.',
		'Only X-Forwarded-For or Forwarded headers coming from these reverse proxy ranges are trusted. Enter one CIDR range per line.' => 'Yalnızca bu aralardaki reverse proxy adreslerinden gelen X-Forwarded-For veya Forwarded başlıkları güvenilir kabul edilir. Her satıra bir CIDR aralığı yazın.',
		'The key is validated using the stored API key and API address.' => 'Kayıtlı API anahtarı ve API adresi kullanılarak anahtar doğrulaması yapılır.',
		'API key saved.' => 'Anahtar kayıtlı.',
		'Go to settings' => 'Ayarlara git',
		'Connection verified.' => 'Bağlantı doğrulandı.',
		'The connection test has not been run yet.' => 'Bağlantı testi henüz çalıştırılmadı.',
		'Run the connection test.' => 'Bağlantı testini çalıştırın.',
		'Open the CSP guide' => 'CSP rehberini aç',
		'A live environment key (pk_live_) is in use. We recommend running your pre-release tests with a pk_test_ key.' => 'Canlı ortam anahtarı (pk_live_) kullanılıyor. Yayın öncesi testlerinizi pk_test_ anahtarıyla yapmanız önerilir.',
		'Content Security Policy (CSP)' => 'Content Security Policy (CSP)',
		'Developer documentation' => 'Geliştirici dokümanları',
		'Developer usage' => 'Geliştirici kullanımı',
		'Logged-in WordPress users are identified automatically. Enable automatic tracking if you use Google Analytics 4 / Meta Pixel; WooCommerce orders are reported automatically on the thank-you page. Use Pollido.track and Pollido.purchase for other actions.' => 'Giriş yapan WordPress kullanıcıları otomatik olarak tanıtılır. Google Analytics 4 / Meta Pixel varsa otomatik takibi açın; WooCommerce siparişleri teşekkür sayfasında otomatik bildirilir. Diğer eylemler için Pollido.track ve Pollido.purchase kullanılabilir.',
		'Logged-in WordPress users are automatically identified with the wp_<id> pseudonym; after sign-out the visitor returns to an anonymous state. To use your own user identifier, use the pollido_wp_user_id filter or call Pollido.identify("USER-123") in JavaScript.' => 'Giriş yapan WordPress kullanıcıları wp_<id> sözde kimliğiyle otomatik tanıtılır; çıkış yapınca anonim ziyaretçiye dönülür. Kendi kullanıcı kimliğinizi kullanmak için pollido_wp_user_id filtresini veya JavaScript tarafında Pollido.identify("USER-123") çağrısını kullanabilirsiniz.',
		'Also send Google Analytics 4 and Meta Pixel events to Pollido' => 'Google Analytics 4 ve Meta Pixel olaylarını Pollido\'ya da gönder',
		'No API key has been entered yet.' => 'Henüz anahtar girilmedi.',
		'The key is validated using the stored API key and API address. Do not go live before the test succeeds.' => 'Kayıtlı API anahtarı ve API adresi kullanılarak anahtar doğrulaması yapılır. Test sonucu başarılı olmadan canlıya geçmeyin.',
		'Setup steps' => 'Kurulum adımları',
		'Setup checklist' => 'Kurulum kontrol listesi',
		'Events documentation' => 'Olay dokümanı',
		'Sending events and purchases' => 'Olay ve satış gönderme',
		'Complete event, purchase and user tracking.' => 'Olay, satış ve kullanıcı takibini tamamlayın.',
		'Automatic event tracking' => 'Otomatik olay takibi',
		'Standard events' => 'Standart olaylar',
		'Send standard events (Coupon Applied, Login, Sign Up)' => 'Standart olayları gönder (Coupon Applied, Login, Sign Up)',
		'Coupon, login and sign-up events are never sent by GA4 or Meta Pixel, so they always come from this plugin. When automatic event tracking is off, Product Viewed, Add To Cart, Remove From Cart, Search, Category Viewed and Begin Checkout events are added as well. No personal data is sent.' => 'Kupon, giriş ve kayıt olayları GA4 ve Meta Pixel\'e gönderilmediği için her zaman bu eklentiden gider. Otomatik olay takibi kapalıysa Product Viewed, Add To Cart, Remove From Cart, Search, Category Viewed ve Begin Checkout olayları da eklenir. Hiçbir kişisel bilgi gönderilmez.',
		'Create and approve a web popup campaign in the development environment in the dashboard; when you visit a page matching the page rule, the popup should appear and the impression count should increase.' => 'Panelde development ortamında bir Web popup kampanyası oluşturup onaylayın; sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır.',
		'The Pollido event name is invalid.' => 'Pollido olay adı geçersiz.',
		'A Pollido event property name is invalid.' => 'Pollido olay alan adı geçersiz.',
		'A Pollido event property value is invalid.' => 'Pollido olay alan değeri geçersiz.',
		'Pollido event properties must be an object.' => 'Pollido olay alanları bir nesne olmalıdır.',
		'Pollido event properties may only be strings, numbers, true/false or null.' => 'Pollido olay alanları yalnızca metin, sayı, true/false veya null olabilir.',
		'A Pollido event may contain at most 30 properties.' => 'Pollido olayı en fazla 30 alan içerebilir.',
		'The Pollido dashboard manages campaigns; this plugin connects your site, displays popups and sends page view, event, purchase and interaction data to Pollido.' => 'Pollido paneli kampanyaları yönetir; bu eklenti siteyi bağlar, popup\'ları gösterir ve sayfa görüntüleme, olay, satış ve etkileşim verilerini Pollido\'ya iletir.',
		'Create a Web application in the Pollido dashboard.' => 'Pollido panelinde Web uygulaması oluşturun.',
		'The Pollido page path is invalid.' => 'Pollido sayfa yolu geçersiz.',
		'Save the public API key and API address.' => 'Public API anahtarını ve API adresini kaydedin.',
		'Purchase tracking documentation' => 'Satış takibi dokümanı',
		'Page view tracking' => 'Sayfa görüntüleme takibi',
		'Send page views automatically (initial load and SPA route changes)' => 'Sayfa görüntülemelerini otomatik gönder (ilk açılış ve SPA rota değişimleri)',
		'Required for page-targeted campaigns and page-targeted conversions. If disabled, you must call Pollido.page() yourself.' => 'Sayfa hedefli kampanyalar ve sayfa hedefli dönüşümler için gereklidir. Kapatırsanız Pollido.page() fonksiyonunu kendiniz çağırmalısınız.',
		'Add a Web application under Settings > Projects, then create a test (pk_test_) or live (pk_live_) public key on the API Keys page.' => 'Settings > Projects altında Web uygulaması ekleyin, ardından API Keys sayfasından test (pk_test_) veya canlı (pk_live_) public anahtarı oluşturun.',
		'The order number is sent as orderId; the same order is not counted twice. This setting has no effect if WooCommerce is not active.' => 'Sipariş numarası orderId olarak gönderilir; aynı sipariş iki kez sayılmaz. WooCommerce yoksa bu ayarın etkisi olmaz.',
		'Calling purchase with the order number on the order confirmation page is required. If you use WooCommerce, this call is made automatically by the plugin on the thank-you page.' => 'Sipariş onay sayfasında sipariş numarasıyla purchase çağrısı yapmak zorunludur. WooCommerce kullanıyorsanız teşekkür sayfasında bu çağrı eklenti tarafından otomatik yapılır.',
		'If your site uses CSP, add these permissions for popups to work: style-src \'unsafe-inline\' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src https: data: (or the addresses of your campaign images). Plugin scripts are loaded from your own site\'s address.' => 'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin: style-src \'unsafe-inline\' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src https: data: (veya kampanya görsellerinizin adresleri). Eklenti scriptleri sitenizin kendi adresinden yüklenir.',
		'The latest test failed.' => 'Son test başarısız oldu.',
		'Standard event names and properties:' => 'Standart olay adları ve alanları:',
		'You can send events with standard event names from your theme or plugin code. Event names are case-sensitive; do not send personal data.' => 'Tema veya eklenti kodunuzdan standart olay adlarıyla olay gönderebilirsiniz. Olay adları büyük/küçük harfe duyarlıdır; kişisel veri göndermeyin.',
		'Publish a test campaign and open it on your site.' => 'Test kampanyasını yayınlayıp sitenizde açın.',
		'A test environment key (pk_test_) is in use. Only campaigns in the development environment are shown with this key.' => 'Test ortamı anahtarı (pk_test_) kullanılıyor. Bu anahtarla yalnızca development ortamındaki kampanyalar gösterilir.',
		'Testing guide' => 'Test rehberi',
		'Open the test' => 'Testi aç',
		'Web quickstart' => 'Web hızlı başlangıç',
		'WooCommerce purchase tracking' => 'WooCommerce satış takibi',
		'Report WooCommerce orders automatically on the thank-you page' => 'WooCommerce siparişlerini teşekkür sayfasında otomatik bildir',
		'E-commerce events from GA4 and Meta Pixel such as view_item, add_to_cart, begin_checkout and purchase are mapped to standard Pollido events. If GA4 or Meta Pixel is not present, Product Viewed is sent from JSON-LD Product data.' => 'view_item, add_to_cart, begin_checkout, purchase gibi GA4 ve Meta Pixel e-ticaret olayları standart Pollido olaylarına dönüştürülür. GA4 veya Meta Pixel yoksa JSON-LD Product verisinden Product Viewed gönderilir.',
		'If you use cookie consent management, disable automatic display and trigger the following event when consent is granted:' => 'Çerez izni yönetimi kullanıyorsanız otomatik gösterimi kapatıp izin verildiğinde şu olayı tetikleyebilirsiniz:',
		'Test environment' => 'Test ortamı',
		'Live environment' => 'Canlı ortam',
		'Pollido setup' => 'Pollido kurulumu',
		'You can track your setup status here.' => 'Kurulum durumunuzu buradan takip edebilirsiniz.',
		'Pollido integration is disabled' => 'Pollido entegrasyonu kapalı',
		'The plugin is active, but the integration has been disabled in settings. Enable the integration to start showing popups.' => 'Eklenti etkin görünüyor ancak entegrasyon ayarlardan devre dışı bırakılmış. Popup\'ları göstermeye başlamak için entegrasyonu etkinleştirin.',
		'First step: API key' => 'İlk adım: API anahtarı',
		'Create a Web application in the Pollido dashboard and add its public API key (pk_test_ or pk_live_) to the settings.' => 'Pollido panelinde bir Web uygulaması oluşturup public API anahtarını (pk_test_ veya pk_live_) ayarlara ekleyin.',
		'Connection could not be verified' => 'Bağlantı doğrulanamadı',
		'The latest connection test failed. Check the key and API address and try again.' => 'Son bağlantı testi başarısız oldu. Anahtarı ve API adresini kontrol edip yeniden deneyin.',
		'Verify the connection' => 'Bağlantıyı doğrulayın',
		'The API key is saved. Run the connection test to continue setup.' => 'API anahtarı kayıtlı. Kuruluma devam etmek için bağlantı testini çalıştırın.',
		'You are connected to the test environment' => 'Test ortamına bağlısınız',
		'The connection was verified. Now publish a test campaign in the development environment in the dashboard and verify it on your site. Switch to the live key after testing.' => 'Bağlantı doğrulandı. Şimdi panelde development ortamında bir test kampanyası yayınlayıp sitenizde doğrulayın. Test bittikten sonra canlı anahtara geçin.',
		'You are ready for live' => 'Canlıya hazırsınız',
		'The live API key was verified. You can publish campaigns from the Pollido dashboard and track results through this connection.' => 'Canlı API anahtarı doğrulandı. Pollido panelinden kampanya yayınlayabilir, sonuçları bu bağlantı üzerinden takip edebilirsiniz.',
		'Connection is ready' => 'Bağlantı hazır',
		'The API connection was verified. You can continue by publishing a campaign from the dashboard.' => 'API bağlantısı doğrulandı. Panelden kampanya yayınlayarak devam edebilirsiniz.',
		'Setup status' => 'Kurulum durumu',
		'%1$d / %2$d steps completed' => '%1$d / %2$d adım tamam',
		'Enable the integration' => 'Entegrasyonu etkinleştir',
		'Add API key' => 'API anahtarı ekle',
		'Open my site' => 'Sitemi aç',
		'Not tested yet.' => 'Henüz test edilmedi.',
		'Connection verified: %s' => 'Bağlantı doğrulandı: %s',
		'Steps marked in green are complete. The blue step is the one you should work on now.' => 'Yeşil işaretli adımlar tamamlandı. Mavi adım şu anda üzerinde çalışmanız gereken adımdır.',
		'API key' => 'API anahtarı',
		'%s… key is saved.' => '%s… anahtarı kayıtlı.',
		'Waiting for a key.' => 'Anahtar bekleniyor.',
		'Create your public key on the API Keys page in the Pollido dashboard and save it in the settings.' => 'Pollido panelindeki API Keys sayfasından public anahtarınızı oluşturun ve ayarlara kaydedin.',
		'Verifies that the key is accepted by the Pollido service. Do not go live before the test succeeds.' => 'Anahtarın Pollido servisi tarafından kabul edildiğini doğrular. Test başarılı olmadan canlıya geçmeyin.',
		'Run test' => 'Testi çalıştır',
		'Add key first' => 'Önce anahtar ekle',
		'Tracking readiness' => 'İzleme hazırlığı',
		'Page view tracking is ready.' => 'Sayfa görüntüleme takibi hazır.',
		'Will be ready once the connection is complete.' => 'Bağlantı tamamlanınca hazır olacak.',
		'Page view tracking is disabled.' => 'Sayfa görüntüleme takibi kapalı.',
		'Page tracking' => 'Sayfa takibi',
		'WooCommerce' => 'WooCommerce',
		'GA4 / Meta' => 'GA4 / Meta',
		'Page tracking is required for page-targeted campaigns. Purchase and ad events can be enabled optionally.' => 'Sayfa hedefli kampanyalar için sayfa takibi gereklidir. Satış ve reklam olayları isteğe bağlı olarak açılabilir.',
		'Configure tracking' => 'İzlemeyi ayarla',
		'Next step' => 'Sıradaki adım',
		'Check and save the “Enable the Pollido integration” option on the settings page. Popups and events are not sent while this option is disabled.' => 'Ayarlar sayfasında “Pollido entegrasyonunu etkinleştir” seçeneğini işaretleyip kaydedin. Bu seçenek kapalıyken popup\'lar ve olaylar gönderilmez.',
		'Open settings' => 'Ayarları aç',
		'Create a Web application in the Pollido dashboard, copy the public key from the API Keys page and paste it into the settings. Use a pk_test_ key to start in the test environment.' => 'Pollido panelinde Web uygulaması oluşturun, API Keys sayfasından public anahtarı kopyalayın ve ayarlara yapıştırın. Test ortamında başlamak için pk_test_ anahtarını kullanın.',
		'Go to dashboard' => 'Panele git',
		'The key is saved. Run the connection test now; once it succeeds, the basic setup steps are complete.' => 'Anahtar kayıtlı. Şimdi bağlantı testini çalıştırın; test başarılı olduğunda kurulumun temel adımları tamamlanır.',
		'Check settings' => 'Ayarları kontrol et',
		'The test environment is ready. Create and approve a web popup campaign in the development environment in the Pollido dashboard. When you visit a page matching the page rule, the popup should appear and the impression count should increase. Switch to the live key after testing.' => 'Test ortamı hazır. Pollido panelinde development ortamında bir Web popup kampanyası oluşturup onaylayın. Sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır. Test bittikten sonra canlı anahtara geçin.',
		'Create test campaign' => 'Test kampanyası oluştur',
		'Verify on site' => 'Sitede doğrula',
		'The connection is ready. You can create and publish campaigns from the Pollido dashboard. Published campaigns are shown automatically to visitors matching the page rules.' => 'Bağlantı hazır. Pollido panelinden kampanya oluşturup yayınlayabilirsiniz. Yayınlanan kampanyalar sayfa kurallarına uyan ziyaretçilere otomatik gösterilir.',
		'Create campaign' => 'Kampanya oluştur',
		'Tracking and integrations' => 'İzleme ve entegrasyonlar',
		'After completing the basic setup, you can check here which data is sent automatically.' => 'Temel kurulum tamamlandıktan sonra hangi verilerin otomatik gönderileceğini buradan kontrol edebilirsiniz.',
		'Page views' => 'Sayfa görüntüleme',
		'Automatic' => 'Otomatik',
		'Manual' => 'Manuel',
		'Initial loads and SPA route changes are sent automatically. If disabled, calling Pollido.page() is required.' => 'İlk açılış ve SPA rota değişimleri otomatik gönderilir. Kapalıysa Pollido.page() çağrısı gerekir.',
		'Edit settings' => 'Ayarları düzenle',
		'WooCommerce purchases' => 'WooCommerce satışları',
		'WooCommerce not found' => 'WooCommerce yok',
		'Disabled' => 'Kapalı',
		'When WooCommerce is active, orders are reported automatically with orderId on the thank-you page; the same order is not counted twice.' => 'WooCommerce etkinse siparişler teşekkür sayfasında orderId ile otomatik bildirilir; aynı sipariş iki kez sayılmaz.',
		'GA4 / Meta Pixel bridge' => 'GA4 / Meta Pixel köprüsü',
		'Enabled' => 'Açık',
		'When enabled, GA4 and Meta Pixel e-commerce events are mapped to Pollido events. If GA4/Meta is not present, Product Viewed is sent from JSON-LD product data.' => 'Açıksa GA4 ve Meta Pixel e-ticaret olayları Pollido olaylarına çevrilir. GA4/Meta yoksa JSON-LD ürün verisinden Product Viewed gönderilir.',
		'User identification' => 'Kullanıcı tanımlama',
		'Logged-in WordPress users are identified with the wp_<id> identifier. Use Pollido.identify() or the pollido_wp_user_id filter for your own identifier.' => 'Giriş yapan WordPress kullanıcıları wp_<id> kimliğiyle tanıtılır. Kendi kimliğiniz için Pollido.identify() veya pollido_wp_user_id filtresini kullanın.',
		'Code examples and advanced' => 'Kod örnekleri ve ileri düzey',
		'You do not need to write code for the basic setup. If you develop a theme or plugin, you can use the examples below.' => 'Temel kurulum için kod yazmanız gerekmez. Tema veya eklenti geliştiriyorsanız aşağıdaki örnekleri kullanabilirsiniz.',
		'Event names are case-sensitive. Do not send personal data such as email addresses, names or phone numbers.' => 'Olay adları büyük/küçük harfe duyarlıdır. E-posta, ad veya telefon gibi kişisel verileri göndermeyin.',
		'Copy' => 'Kopyala',
		'Manual campaign display' => 'Manuel kampanya gösterimi',
		'Use the shortcode to show the campaign only when the button is clicked:' => 'Kampanyayı yalnızca butona basıldığında göstermek için shortcode kullanın:',
		'If your site uses CSP, add these permissions for popups to work:' => 'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin:',
		'Plugin scripts are loaded from your own site address. You can narrow the image sources according to your campaign content.' => 'Eklenti scriptleri sitenizin kendi adresinden yüklenir. Görsel kaynakları kampanya içeriğinize göre daraltabilirsiniz.',
		'Documentation:' => 'Dokümantasyon:',
		'Pollido connects to the Pollido API at %s to evaluate popup campaigns and to report page views, campaign impressions, clicks, closes, custom events and WooCommerce purchases. These requests are only made after a Pollido API key is saved under Pollido > Settings.' => 'Pollido, popup kampanyalarını değerlendirmek ve sayfa görüntüleme, kampanya gösterimi, tıklama, kapatma, özel olay ve WooCommerce satış olaylarını bildirmek için %s adresindeki Pollido API\'sine bağlanır. Bu istekler yalnızca Pollido > Ayarlar bölümünde bir Pollido API anahtarı kaydedildikten sonra yapılır.',
		'Requests may include the anonymous visitor identifier (a signed, HttpOnly pollido_anonymous_id cookie valid for one year), the page URL and path, page language, session state, campaign and experience IDs, event names and properties, order IDs, and for logged-in users a pseudonymous identifier (wp_<id> by default). Email addresses, names and phone numbers are not sent.' => 'İstekler anonim ziyaretçi kimliğini (bir yıl geçerli, imzalı ve HttpOnly pollido_anonymous_id çerezi), sayfa URL\'sini ve yolunu, sayfa dilini, oturum durumunu, kampanya ve deneyim kimliklerini, olay adlarını ve özelliklerini, sipariş kimliklerini ve giriş yapmış kullanıcılar için sözde kimliği (varsayılan olarak wp_<id>) içerebilir. E-posta adresi, ad veya telefon numarası gönderilmez.',
		'The plugin also stores the visitor identifier and snooze preferences in the browser\'s localStorage, and short-lived, hashed rate-limit and replay records in the wp_pollido_guards table in the WordPress database. When the plugin is uninstalled, the settings, table and cookie are deleted.' => 'Eklenti ayrıca tarayıcının localStorage alanında ziyaretçi kimliğini ve erteleme (snooze) tercihlerini, WordPress veritabanındaki wp_pollido_guards tablosunda ise kısa ömürlü ve karma biçimde tutulan hız sınırı ve tekrar oynatma kayıtlarını saklar. Eklenti kaldırıldığında ayarlar, tablo ve çerez silinir.',
		'Site owners are responsible for providing an appropriate privacy notice and obtaining any required consent before data is sent to Pollido. For details, see the Pollido privacy policy: %s' => 'Veriler Pollido\'ya gönderilmeden önce uygun gizlilik bildirimini sunmak ve gerekli izinleri almak site sahibinin sorumluluğundadır. Ayrıntılar için Pollido gizlilik politikasına bakın: %s',
	);
}

/**
 * Writes a catalog file.
 *
 * @param string $path     Output path.
 * @param string $locale   Locale code.
 * @param string $language Language name.
 * @param array  $entries  Catalog entries.
 * @param array  $map      Translation map.
 * @return int Number of translated strings.
 */
function pollido_write_catalog( $path, $locale, $language, $entries, $map ) {
	$output  = "# Pollido WordPress plugin translations.\n";
	$output .= "# Copyright (C) 2026 Pollido\n";
	$output .= "# This file is distributed under the GPL-2.0-or-later license.\n";
	$output .= "#\n";
	$output .= "msgid \"\"\n";
	$output .= "msgstr \"\"\n";
	$output .= "\"Project-Id-Version: Pollido 0.3.4\\n\"\n";
	$output .= "\"Report-Msgid-Bugs-To: https://pollido.com\\n\"\n";
	$output .= "\"POT-Creation-Date: 2026-11-28 20:34+0300\\n\"\n";
	$output .= "\"PO-Revision-Date: 2026-11-28 20:34+0300\\n\"\n";
	$output .= "\"Last-Translator: Pollido <info@pollido.com>\\n\"\n";
	$output .= "\"Language-Team: Pollido <info@pollido.com>\\n\"\n";
	$output .= "\"Language: " . $locale . "\\n\"\n";
	$output .= "\"MIME-Version: 1.0\\n\"\n";
	$output .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
	$output .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
	$output .= "\"X-Domain: pollido\\n\"\n";

	$translated = 0;

	foreach ( $entries as $entry ) {
		$output .= "\n";

		if ( '' !== $entry['references'] ) {
			$output .= '#: ' . $entry['references'] . "\n";
		}

		if ( '' !== $entry['flags'] ) {
			$output .= '#, ' . $entry['flags'] . "\n";
		}

		if ( '' !== $entry['comments'] ) {
			$output .= '#. translators: ' . $entry['comments'] . "\n";
		}

		$output .= 'msgid "' . pollido_escape( $entry['msgid'] ) . "\"\n";

		$translation = isset( $map[ $entry['msgid'] ] ) ? $map[ $entry['msgid'] ] : '';

		if ( '' !== $translation ) {
			$translated++;
		}

		$output .= 'msgstr "' . pollido_escape( $translation ) . "\"\n";
	}

	file_put_contents( $path, $output );

	return $translated;
}

$entries = pollido_parse_pot( $pot );

if ( ! $entries ) {
	fwrite( STDERR, "Could not read the POT file or it is empty.\n" );
	exit( 1 );
}

$turkish = pollido_turkish_translations();

$missing = array();
foreach ( $entries as $entry ) {
	if ( ! isset( $turkish[ $entry['msgid'] ] ) ) {
		$missing[] = $entry['msgid'];
	}
}

if ( $missing ) {
	fwrite( STDERR, "Missing Turkish translations:\n" );
	foreach ( $missing as $msgid ) {
		fwrite( STDERR, '  - ' . $msgid . "\n" );
	}
	exit( 1 );
}

$english = array();
foreach ( $entries as $entry ) {
	$english[ $entry['msgid'] ] = $entry['msgid'];
}

$english_count = pollido_write_catalog(
	$root . '/languages/pollido-en_US.po',
	'en_US',
	'English (United States)',
	$entries,
	$english
);

$turkish_count = pollido_write_catalog(
	$root . '/languages/pollido-tr_TR.po',
	'tr_TR',
	'Turkish',
	$entries,
	$turkish
);

echo 'en_US.po: ' . $english_count . ' / ' . count( $entries ) . " strings\n";
echo 'tr_TR.po: ' . $turkish_count . ' / ' . count( $entries ) . " strings\n";