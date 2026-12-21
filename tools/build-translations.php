<?php
/**
 * Builds the translation catalogs from the POT template.
 *
 * Usage:
 *   php tools/build-translations.php
 *
 * The English catalog contains hand written translations, the Turkish one
 * mirrors the source strings because Turkish is the source language of the
 * plugin. Both files are compiled to .mo with msgfmt.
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
 * English translations for every source string.
 *
 * @return array<string, string>
 */
function pollido_english_translations() {
	return array(
		'Pollido' => 'Pollido',
		'Pollido Genel Bakış' => 'Pollido Overview',
		'Genel Bakış' => 'Overview',
		'Pollido Ayarları' => 'Pollido Settings',
		'Ayarlar' => 'Settings',
		'API adresi geçerli bir HTTPS adresi olmalıdır.' => 'The API address must be a valid HTTPS URL.',
		'WordPress entegrasyonu için public (pk_) API anahtarı kullanılmalıdır.' => 'A public (pk_) API key is required for the WordPress integration.',
		'Güvenilir proxy CIDR listesi geçersiz.' => 'The trusted proxy CIDR list is invalid.',
		'Pollido entegrasyonu devre dışı bırakıldı.' => 'The Pollido integration is disabled.',
		'Henüz bir public API anahtarı girilmedi.' => 'No public API key has been entered yet.',
		'API anahtarı son bağlantı testinde doğrulandı.' => 'The API key was validated during the latest connection test.',
		'API anahtarı kaydedildi. Bağlantı testi henüz çalıştırılmadı.' => 'The API key is saved. The connection test has not been run yet.',
		'Kampanya yönetimi' => 'Campaign management',
		'Pollido panelini aç' => 'Open Pollido dashboard',
		'WordPress ayarları' => 'WordPress settings',
		'Manuel kampanya tetikleyicisi' => 'Manual campaign trigger',
		'Eklenti' => 'Plugin',
		'Pollido entegrasyonunu etkinleştir' => 'Enable the Pollido integration',
		'Otomatik gösterim' => 'Automatic display',
		'Uygun kampanyaları sayfa yüklenince otomatik değerlendir' => 'Evaluate matching campaigns automatically when the page loads',
		'Kullanıcı kapsamı' => 'Audience',
		'Tüm ziyaretçiler' => 'All visitors',
		'Giriş yapmış kullanıcılar' => 'Logged-in users',
		'Giriş yapmamış ziyaretçiler' => 'Logged-out visitors',
		'API adresi' => 'API address',
		'Varsayılan: https://api.pollido.com' => 'Default: https://api.pollido.com',
		'Public API anahtarı' => 'Public API key',
		'Kayıtlı API anahtarını temizle' => 'Clear the stored API key',
		'Yönetim paneli URL\'si' => 'Dashboard URL',
		'Gösterim gecikmesi' => 'Display delay',
		'ms' => 'ms',
		'Tekrar gösterme süresi' => 'Snooze duration',
		'saat' => 'hours',
		'Hariç tutulacak yollar' => 'Excluded paths',
		'Her satıra bir yol yazın. * ve ? joker karakterleri kullanılabilir.' => 'Enter one path per line. The * and ? wildcards are supported.',
		'Güvenilir proxy CIDR listesi' => 'Trusted proxy CIDR list',
		'CTA davranışı' => 'CTA behaviour',
		'CTA bağlantısını yeni sekmede aç' => 'Open CTA links in a new tab',
		'Hata ayıklama' => 'Debug',
		'Tarayıcı konsolunda ayrıntılı hata günlükleri göster' => 'Show detailed debug logs in the browser console',
		'Bağlantı testi' => 'Connection test',
		'Bağlantıyı test et' => 'Test connection',
		'Bu işlem için yetkiniz yok.' => 'You do not have permission to perform this action.',
		'Önce bir public API anahtarı kaydedin.' => 'Save a public API key first.',
		'Pollido API adresi geçersiz.' => 'The Pollido API address is invalid.',
		'Pollido servisine ulaşılamadı.' => 'The Pollido service could not be reached.',
		'Pollido bağlantı testini reddetti.' => 'Pollido rejected the connection test.',
		'Pollido geçersiz bir yanıt döndürdü.' => 'Pollido returned an invalid response.',
		'Bağlantı başarılı. API anahtarı doğrulandı (%s ortamı).' => 'Connection successful. The API key was validated (%s environment).',
		'Bağlantı başarılı. API anahtarı doğrulandı.' => 'Connection successful. The API key was validated.',
		'Kampanyayı göster' => 'Show campaign',
		'Geçersiz Pollido isteği.' => 'Invalid Pollido request.',
		'Pollido isteği çok büyük.' => 'The Pollido request is too large.',
		"Pollido isteği farklı bir origin'den gelemez." => 'The Pollido request cannot originate from a different origin.',
		'Pollido isteği aynı origin üzerinden gönderilmelidir.' => 'The Pollido request must be sent from the same origin.',
		'Pollido API anahtarı tanımlı değil.' => 'The Pollido API key is not configured.',
		'Bağlam belirtilmemiş.' => 'No context was provided.',
		'Pollido sayfa bağlamı geçersiz.' => 'The Pollido page context is invalid.',
		'Bu sayfa bağlamının değerlendirmesi devam ediyor.' => 'The evaluation for this page context is still running.',
		'Pollido değerlendirme sonucu kaydedilemedi.' => 'The Pollido evaluation result could not be stored.',
		'event değeri click veya close olmalıdır.' => 'The event value must be click or close.',
		'Geçersiz Pollido sayfa bağlamı.' => 'Invalid Pollido page context.',
		'Bu kullanıcı veya sayfa için Pollido kampanyası hedeflenmiyor.' => 'No Pollido campaign is targeted at this visitor or page.',
		'Pollido bağlamı ziyaretçi durumuyla eşleşmiyor.' => 'The Pollido context does not match the visitor state.',
		'Geçersiz Pollido takip bağlamı.' => 'Invalid Pollido tracking context.',
		'Pollido servisi isteği reddetti.' => 'The Pollido service rejected the request.',
		'Pollido API anahtarı reddedildi.' => 'The Pollido API key was rejected.',
		'Pollido istek sınırına ulaşıldı. Lütfen daha sonra tekrar deneyin.' => 'The Pollido request limit was reached. Please try again later.',
		'Çok fazla Pollido isteği gönderildi. Lütfen biraz sonra tekrar deneyin.' => 'Too many Pollido requests were sent. Please try again in a moment.',
		"Geçersiz Pollido imza token'ı." => 'Invalid Pollido signed token.',
		"Pollido istek bağlamının süresi doldu." => 'The Pollido request context has expired.',
		"Kayıtlı anahtar: %1\$s••••%2\$s. Anahtar tarayıcıya gönderilmez; değiştirmek için yeni anahtar girin." => 'Stored key: %1$s••••%2$s. The key is never sent to the browser; enter a new key to replace it.',
		'Son bağlantı testi başarısız oldu. Ayarlar sayfasından ayrıntıları inceleyin.' => 'The latest connection test failed. Check the settings page for details.',
		'Popup oluşturma, onaylama, yayınlama ve istatistikler mevcut Pollido yönetim panelinde yürütülür. WordPress eklentisi kampanyaları siteye bağlar ve etkileşimleri geri gönderir.' => 'Creating, approving and publishing campaigns and reviewing statistics are handled in the Pollido dashboard. This WordPress plugin connects the campaigns to your site and reports the interactions back.',
		'İçeriğe aşağıdaki kısa kodu ekleyerek kampanyayı yalnızca butona basıldığında gösterebilirsiniz:' => 'Add the shortcode below to your content to show the campaign only when the button is clicked:',
		'Tema butonlarına uyum sağlamak için shortcode sınıfına kendi CSS sınıfınızı da ekleyebilirsiniz:' => 'You can also add your own CSS class to the shortcode to match your theme buttons:',
		"Bu ayarlar WordPress sitesinin Pollido backend'ine bağlanmasını ve uygun popup kampanyalarının gösterilmesini sağlar." => 'These settings connect your WordPress site to the Pollido backend and make matching popup campaigns display.',
		'Yalnızca bu aralardaki reverse proxy adreslerinden gelen X-Forwarded-For veya Forwarded başlıkları güvenilir kabul edilir. Her satıra bir CIDR aralığı yazın.' => 'Only X-Forwarded-For or Forwarded headers coming from these reverse proxy ranges are trusted. Enter one CIDR range per line.',
		'Kayıtlı API anahtarı ve API adresi kullanılarak anahtar doğrulaması yapılır.' => 'The key is validated using the stored API key and API address.',
		'Anahtar kayıtlı.' => 'API key saved.',
		'Ayarlara git' => 'Go to settings',
		'Bağlantı doğrulandı.' => 'Connection verified.',
		'Bağlantı testi henüz çalıştırılmadı.' => 'The connection test has not been run yet.',
		'Bağlantı testini çalıştırın.' => 'Run the connection test.',
		'CSP rehberini aç' => 'Open the CSP guide',
		'Canlı ortam anahtarı (pk_live_) kullanılıyor. Yayın öncesi testlerinizi pk_test_ anahtarıyla yapmanız önerilir.' => 'A live environment key (pk_live_) is in use. We recommend running your pre-release tests with a pk_test_ key.',
		'Content Security Policy (CSP)' => 'Content Security Policy (CSP)',
		'Geliştirici dokümanları' => 'Developer documentation',
		'Geliştirici kullanımı' => 'Developer usage',
		'Giriş yapan WordPress kullanıcıları otomatik olarak tanıtılır. Google Analytics 4 / Meta Pixel varsa otomatik takibi açın; WooCommerce siparişleri teşekkür sayfasında otomatik bildirilir. Diğer eylemler için Pollido.track ve Pollido.purchase kullanılabilir.' => 'Logged-in WordPress users are identified automatically. Enable automatic tracking if you use Google Analytics 4 / Meta Pixel; WooCommerce orders are reported automatically on the thank-you page. Use Pollido.track and Pollido.purchase for other actions.',
		'Giriş yapan WordPress kullanıcıları wp_<id> sözde kimliğiyle otomatik tanıtılır; çıkış yapınca anonim ziyaretçiye dönülür. Kendi kullanıcı kimliğinizi kullanmak için pollido_wp_user_id filtresini veya JavaScript tarafında Pollido.identify("USER-123") çağrısını kullanabilirsiniz.' => 'Logged-in WordPress users are automatically identified with the wp_<id> pseudonym; after sign-out the visitor returns to an anonymous state. To use your own user identifier, use the pollido_wp_user_id filter or call Pollido.identify("USER-123") in JavaScript.',
		'Google Analytics 4 ve Meta Pixel olaylarını Pollido\'ya da gönder' => 'Also send Google Analytics 4 and Meta Pixel events to Pollido',
		'Henüz anahtar girilmedi.' => 'No API key has been entered yet.',
		'Kayıtlı API anahtarı ve API adresi kullanılarak anahtar doğrulaması yapılır. Test sonucu başarılı olmadan canlıya geçmeyin.' => 'The key is validated using the stored API key and API address. Do not go live before the test succeeds.',
		'Kurulum adımları' => 'Setup steps',
		'Kurulum kontrol listesi' => 'Setup checklist',
		'Olay dokümanı' => 'Events documentation',
		'Olay ve satış gönderme' => 'Sending events and purchases',
		'Olay, satış ve kullanıcı takibini tamamlayın.' => 'Complete event, purchase and user tracking.',
		'Otomatik olay takibi' => 'Automatic event tracking',
		'Standart olaylar' => 'Standard events',
		'Standart olayları gönder (Coupon Applied, Login, Sign Up)' => 'Send standard events (Coupon Applied, Login, Sign Up)',
		'Kupon, giriş ve kayıt olayları GA4 ve Meta Pixel\'e gönderilmediği için her zaman bu eklentiden gider. Otomatik olay takibi kapalıysa Product Viewed, Add To Cart, Remove From Cart, Search, Category Viewed ve Begin Checkout olayları da eklenir. Hiçbir kişisel bilgi gönderilmez.' => 'Coupon, login and sign-up events are never sent by GA4 or Meta Pixel, so they always come from this plugin. When automatic event tracking is off, Product Viewed, Add To Cart, Remove From Cart, Search, Category Viewed and Begin Checkout events are added as well. No personal data is sent.',
		'Panelde development ortamında bir Web popup kampanyası oluşturup onaylayın; sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır.' => 'Create and approve a web popup campaign in the development environment in the dashboard; when you visit a page matching the page rule, the popup should appear and the impression count should increase.',
		'Pollido olay adı geçersiz.' => 'The Pollido event name is invalid.',
		'Pollido olay alan adı geçersiz.' => 'A Pollido event property name is invalid.',
		'Pollido olay alan değeri geçersiz.' => 'A Pollido event property value is invalid.',
		'Pollido olay alanları bir nesne olmalıdır.' => 'Pollido event properties must be an object.',
		'Pollido olay alanları yalnızca metin, sayı, true/false veya null olabilir.' => 'Pollido event properties may only be strings, numbers, true/false or null.',
		'Pollido olayı en fazla 30 alan içerebilir.' => 'A Pollido event may contain at most 30 properties.',
		'Pollido paneli kampanyaları yönetir; bu eklenti siteyi bağlar, popup\'ları gösterir ve sayfa görüntüleme, olay, satış ve etkileşim verilerini Pollido\'ya iletir.' => 'The Pollido dashboard manages campaigns; this plugin connects your site, displays popups and sends page view, event, purchase and interaction data to Pollido.',
		'Pollido panelinde Web uygulaması oluşturun.' => 'Create a Web application in the Pollido dashboard.',
		'Pollido sayfa yolu geçersiz.' => 'The Pollido page path is invalid.',
		'Public API anahtarını ve API adresini kaydedin.' => 'Save the public API key and API address.',
		'Satış takibi dokümanı' => 'Purchase tracking documentation',
		'Sayfa görüntüleme takibi' => 'Page view tracking',
		'Sayfa görüntülemelerini otomatik gönder (ilk açılış ve SPA rota değişimleri)' => 'Send page views automatically (initial load and SPA route changes)',
		'Sayfa hedefli kampanyalar ve sayfa hedefli dönüşümler için gereklidir. Kapatırsanız Pollido.page() fonksiyonunu kendiniz çağırmalısınız.' => 'Required for page-targeted campaigns and page-targeted conversions. If disabled, you must call Pollido.page() yourself.',
		'Settings > Projects altında Web uygulaması ekleyin, ardından API Keys sayfasından test (pk_test_) veya canlı (pk_live_) public anahtarı oluşturun.' => 'Add a Web application under Settings > Projects, then create a test (pk_test_) or live (pk_live_) public key on the API Keys page.',
		'Sipariş numarası orderId olarak gönderilir; aynı sipariş iki kez sayılmaz. WooCommerce yoksa bu ayarın etkisi olmaz.' => 'The order number is sent as orderId; the same order is not counted twice. This setting has no effect if WooCommerce is not active.',
		'Sipariş onay sayfasında sipariş numarasıyla purchase çağrısı yapmak zorunludur. WooCommerce kullanıyorsanız teşekkür sayfasında bu çağrı eklenti tarafından otomatik yapılır.' => 'Calling purchase with the order number on the order confirmation page is required. If you use WooCommerce, this call is made automatically by the plugin on the thank-you page.',
		'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin: style-src \'unsafe-inline\' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src https: data: (veya kampanya görsellerinizin adresleri). Eklenti scriptleri sitenizin kendi adresinden yüklenir.' => 'If your site uses CSP, add these permissions for popups to work: style-src \'unsafe-inline\' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src https: data: (or the addresses of your campaign images). Plugin scripts are loaded from your own site\'s address.',
		'Son test başarısız oldu.' => 'The latest test failed.',
		'Standart olay adları ve alanları:' => 'Standard event names and properties:',
		'Tema veya eklenti kodunuzdan standart olay adlarıyla olay gönderebilirsiniz. Olay adları büyük/küçük harfe duyarlıdır; kişisel veri göndermeyin.' => 'You can send events with standard event names from your theme or plugin code. Event names are case-sensitive; do not send personal data.',
		'Test kampanyasını yayınlayıp sitenizde açın.' => 'Publish a test campaign and open it on your site.',
		'Test ortamı anahtarı (pk_test_) kullanılıyor. Bu anahtarla yalnızca development ortamındaki kampanyalar gösterilir.' => 'A test environment key (pk_test_) is in use. Only campaigns in the development environment are shown with this key.',
		'Test rehberi' => 'Testing guide',
		'Testi aç' => 'Open the test',
		'Web hızlı başlangıç' => 'Web quickstart',
		'WooCommerce satış takibi' => 'WooCommerce purchase tracking',
		'WooCommerce siparişlerini teşekkür sayfasında otomatik bildir' => 'Report WooCommerce orders automatically on the thank-you page',
		'view_item, add_to_cart, begin_checkout, purchase gibi GA4 ve Meta Pixel e-ticaret olayları standart Pollido olaylarına dönüştürülür. GA4 veya Meta Pixel yoksa JSON-LD Product verisinden Product Viewed gönderilir.' => 'E-commerce events from GA4 and Meta Pixel such as view_item, add_to_cart, begin_checkout and purchase are mapped to standard Pollido events. If GA4 or Meta Pixel is not present, Product Viewed is sent from JSON-LD Product data.',
		'Çerez izni yönetimi kullanıyorsanız otomatik gösterimi kapatıp izin verildiğinde şu olayı tetikleyebilirsiniz:' => 'If you use cookie consent management, disable automatic display and trigger the following event when consent is granted:',
		'Test ortamı' => 'Test environment',
		'Canlı ortam' => 'Live environment',
		'Pollido kurulumu' => 'Pollido setup',
		'Kurulum durumunuzu buradan takip edebilirsiniz.' => 'You can track your setup status here.',
		'Pollido entegrasyonu kapalı' => 'Pollido integration is disabled',
		'Eklenti etkin görünüyor ancak entegrasyon ayarlardan devre dışı bırakılmış. Popup\'ları göstermeye başlamak için entegrasyonu etkinleştirin.' => 'The plugin is active, but the integration has been disabled in settings. Enable the integration to start showing popups.',
		'İlk adım: API anahtarı' => 'First step: API key',
		'Pollido panelinde bir Web uygulaması oluşturup public API anahtarını (pk_test_ veya pk_live_) ayarlara ekleyin.' => 'Create a Web application in the Pollido dashboard and add its public API key (pk_test_ or pk_live_) to the settings.',
		'Bağlantı doğrulanamadı' => 'Connection could not be verified',
		'Son bağlantı testi başarısız oldu. Anahtarı ve API adresini kontrol edip yeniden deneyin.' => 'The latest connection test failed. Check the key and API address and try again.',
		'Bağlantıyı doğrulayın' => 'Verify the connection',
		'API anahtarı kayıtlı. Kuruluma devam etmek için bağlantı testini çalıştırın.' => 'The API key is saved. Run the connection test to continue setup.',
		'Test ortamına bağlısınız' => 'You are connected to the test environment',
		'Bağlantı doğrulandı. Şimdi panelde development ortamında bir test kampanyası yayınlayıp sitenizde doğrulayın. Test bittikten sonra canlı anahtara geçin.' => 'The connection was verified. Now publish a test campaign in the development environment in the dashboard and verify it on your site. Switch to the live key after testing.',
		'Canlıya hazırsınız' => 'You are ready for live',
		'Canlı API anahtarı doğrulandı. Pollido panelinden kampanya yayınlayabilir, sonuçları bu bağlantı üzerinden takip edebilirsiniz.' => 'The live API key was verified. You can publish campaigns from the Pollido dashboard and track results through this connection.',
		'Bağlantı hazır' => 'Connection is ready',
		'API bağlantısı doğrulandı. Panelden kampanya yayınlayarak devam edebilirsiniz.' => 'The API connection was verified. You can continue by publishing a campaign from the dashboard.',
		'Kurulum durumu' => 'Setup status',
		'%1$d / %2$d adım tamam' => '%1$d / %2$d steps completed',
		'Entegrasyonu etkinleştir' => 'Enable the integration',
		'API anahtarı ekle' => 'Add API key',
		'Sitemi aç' => 'Open my site',
		'Henüz test edilmedi.' => 'Not tested yet.',
		'Bağlantı doğrulandı: %s' => 'Connection verified: %s',
		'Yeşil işaretli adımlar tamamlandı. Mavi adım şu anda üzerinde çalışmanız gereken adımdır.' => 'Steps marked in green are complete. The blue step is the one you should work on now.',
		'API anahtarı' => 'API key',
		'%s… anahtarı kayıtlı.' => '%s… key is saved.',
		'Anahtar bekleniyor.' => 'Waiting for a key.',
		'Pollido panelindeki API Keys sayfasından public anahtarınızı oluşturun ve ayarlara kaydedin.' => 'Create your public key on the API Keys page in the Pollido dashboard and save it in the settings.',
		'Anahtarın Pollido servisi tarafından kabul edildiğini doğrular. Test başarılı olmadan canlıya geçmeyin.' => 'Verifies that the key is accepted by the Pollido service. Do not go live before the test succeeds.',
		'Testi çalıştır' => 'Run test',
		'Önce anahtar ekle' => 'Add key first',
		'İzleme hazırlığı' => 'Tracking readiness',
		'Sayfa görüntüleme takibi hazır.' => 'Page view tracking is ready.',
		'Bağlantı tamamlanınca hazır olacak.' => 'Will be ready once the connection is complete.',
		'Sayfa görüntüleme takibi kapalı.' => 'Page view tracking is disabled.',
		'Sayfa takibi' => 'Page tracking',
		'WooCommerce' => 'WooCommerce',
		'GA4 / Meta' => 'GA4 / Meta',
		'Sayfa hedefli kampanyalar için sayfa takibi gereklidir. Satış ve reklam olayları isteğe bağlı olarak açılabilir.' => 'Page tracking is required for page-targeted campaigns. Purchase and ad events can be enabled optionally.',
		'İzlemeyi ayarla' => 'Configure tracking',
		'Sıradaki adım' => 'Next step',
		'Ayarlar sayfasında “Pollido entegrasyonunu etkinleştir” seçeneğini işaretleyip kaydedin. Bu seçenek kapalıyken popup\'lar ve olaylar gönderilmez.' => 'Check and save the “Enable the Pollido integration” option on the settings page. Popups and events are not sent while this option is disabled.',
		'Ayarları aç' => 'Open settings',
		'Pollido panelinde Web uygulaması oluşturun, API Keys sayfasından public anahtarı kopyalayın ve ayarlara yapıştırın. Test ortamında başlamak için pk_test_ anahtarını kullanın.' => 'Create a Web application in the Pollido dashboard, copy the public key from the API Keys page and paste it into the settings. Use a pk_test_ key to start in the test environment.',
		'Panele git' => 'Go to dashboard',
		'Anahtar kayıtlı. Şimdi bağlantı testini çalıştırın; test başarılı olduğunda kurulumun temel adımları tamamlanır.' => 'The key is saved. Run the connection test now; once it succeeds, the basic setup steps are complete.',
		'Ayarları kontrol et' => 'Check settings',
		'Test ortamı hazır. Pollido panelinde development ortamında bir Web popup kampanyası oluşturup onaylayın. Sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır. Test bittikten sonra canlı anahtara geçin.' => 'The test environment is ready. Create and approve a web popup campaign in the development environment in the Pollido dashboard. When you visit a page matching the page rule, the popup should appear and the impression count should increase. Switch to the live key after testing.',
		'Test kampanyası oluştur' => 'Create test campaign',
		'Sitede doğrula' => 'Verify on site',
		'Bağlantı hazır. Pollido panelinden kampanya oluşturup yayınlayabilirsiniz. Yayınlanan kampanyalar sayfa kurallarına uyan ziyaretçilere otomatik gösterilir.' => 'The connection is ready. You can create and publish campaigns from the Pollido dashboard. Published campaigns are shown automatically to visitors matching the page rules.',
		'Kampanya oluştur' => 'Create campaign',
		'İzleme ve entegrasyonlar' => 'Tracking and integrations',
		'Temel kurulum tamamlandıktan sonra hangi verilerin otomatik gönderileceğini buradan kontrol edebilirsiniz.' => 'After completing the basic setup, you can check here which data is sent automatically.',
		'Sayfa görüntüleme' => 'Page views',
		'Otomatik' => 'Automatic',
		'Manuel' => 'Manual',
		'İlk açılış ve SPA rota değişimleri otomatik gönderilir. Kapalıysa Pollido.page() çağrısı gerekir.' => 'Initial loads and SPA route changes are sent automatically. If disabled, calling Pollido.page() is required.',
		'Ayarları düzenle' => 'Edit settings',
		'WooCommerce satışları' => 'WooCommerce purchases',
		'WooCommerce yok' => 'WooCommerce not found',
		'Kapalı' => 'Disabled',
		'WooCommerce etkinse siparişler teşekkür sayfasında orderId ile otomatik bildirilir; aynı sipariş iki kez sayılmaz.' => 'When WooCommerce is active, orders are reported automatically with orderId on the thank-you page; the same order is not counted twice.',
		'GA4 / Meta Pixel köprüsü' => 'GA4 / Meta Pixel bridge',
		'Açık' => 'Enabled',
		'Açıksa GA4 ve Meta Pixel e-ticaret olayları Pollido olaylarına çevrilir. GA4/Meta yoksa JSON-LD ürün verisinden Product Viewed gönderilir.' => 'When enabled, GA4 and Meta Pixel e-commerce events are mapped to Pollido events. If GA4/Meta is not present, Product Viewed is sent from JSON-LD product data.',
		'Kullanıcı tanımlama' => 'User identification',
		'Giriş yapan WordPress kullanıcıları wp_<id> kimliğiyle tanıtılır. Kendi kimliğiniz için Pollido.identify() veya pollido_wp_user_id filtresini kullanın.' => 'Logged-in WordPress users are identified with the wp_<id> identifier. Use Pollido.identify() or the pollido_wp_user_id filter for your own identifier.',
		'Kod örnekleri ve ileri düzey' => 'Code examples and advanced',
		'Temel kurulum için kod yazmanız gerekmez. Tema veya eklenti geliştiriyorsanız aşağıdaki örnekleri kullanabilirsiniz.' => 'You do not need to write code for the basic setup. If you develop a theme or plugin, you can use the examples below.',
		'Olay adları büyük/küçük harfe duyarlıdır. E-posta, ad veya telefon gibi kişisel verileri göndermeyin.' => 'Event names are case-sensitive. Do not send personal data such as email addresses, names or phone numbers.',
		'Kopyala' => 'Copy',
		'Standart olaylar' => 'Standard events',
		'Manuel kampanya gösterimi' => 'Manual campaign display',
		'Kampanyayı yalnızca butona basıldığında göstermek için shortcode kullanın:' => 'Use the shortcode to show the campaign only when the button is clicked:',
		'Çerez izni yönetimi kullanıyorsanız otomatik gösterimi kapatıp onay verildiğinde şu olayı tetikleyin:' => 'If you use cookie consent management, disable automatic display and trigger the following event when consent is granted:',
		'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin:' => 'If your site uses CSP, add these permissions for popups to work:',
		'Eklenti scriptleri sitenizin kendi adresinden yüklenir. Görsel kaynakları kampanya içeriğinize göre daraltabilirsiniz.' => 'Plugin scripts are loaded from your own site address. You can narrow the image sources according to your campaign content.',
		'Dokümantasyon:' => 'Documentation:',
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
	$output .= "\"Project-Id-Version: Pollido 0.3.2\\n\"\n";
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
	fwrite( STDERR, "POT dosyası okunamadı veya boş.\n" );
	exit( 1 );
}

$english = pollido_english_translations();

$missing = array();
foreach ( $entries as $entry ) {
	if ( ! isset( $english[ $entry['msgid'] ] ) ) {
		$missing[] = $entry['msgid'];
	}
}

if ( $missing ) {
	fwrite( STDERR, "İngilizce çevirisi eksik:\n" );
	foreach ( $missing as $msgid ) {
		fwrite( STDERR, '  - ' . $msgid . "\n" );
	}
	exit( 1 );
}

$english_count = pollido_write_catalog(
	$root . '/languages/pollido-en_US.po',
	'en_US',
	'English (United States)',
	$entries,
	$english
);

$turkish = array();
foreach ( $entries as $entry ) {
	$turkish[ $entry['msgid'] ] = $entry['msgid'];
}

$turkish_count = pollido_write_catalog(
	$root . '/languages/pollido-tr_TR.po',
	'tr_TR',
	'Turkish',
	$entries,
	$turkish
);

echo 'en_US.po: ' . $english_count . ' / ' . count( $entries ) . " çeviri\n";
echo 'tr_TR.po: ' . $turkish_count . ' / ' . count( $entries ) . " çeviri\n";
