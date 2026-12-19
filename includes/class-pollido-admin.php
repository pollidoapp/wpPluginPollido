<?php
/**
 * WordPress admin screens for Pollido.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the compact hybrid management interface.
 */
class Pollido_Admin {

	/**
	 * Transient key used to hand the connection-test result to the next page.
	 *
	 * @var string
	 */
	const NOTICE_TRANSIENT = 'pollido_test_notice';

	/**
	 * Main plugin controller.
	 *
	 * @var Pollido_Plugin
	 */
	private $plugin;

	/**
	 * Admin screen hooks that belong to this plugin.
	 *
	 * @var string[]
	 */
	private $screen_hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Pollido_Plugin $plugin Main plugin controller.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade_storage' ) );
		add_action( 'admin_notices', array( $this, 'render_test_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_head', array( $this, 'print_admin_menu_styles' ) );
		add_action( 'admin_post_pollido_test_connection', array( $this, 'handle_test_connection' ) );
	}

	/**
	 * Ensures the storage table schema is current while in the admin area.
	 *
	 * Running the schema check here (instead of on every front-end request)
	 * avoids an extra database query on each page load while still applying
	 * upgrades after a plugin update.
	 *
	 * @return void
	 */
	public function maybe_upgrade_storage() {
		Pollido_Storage::maybe_install();
	}

	/**
	 * Registers admin pages.
	 *
	 * @return void
	 */
	public function register_menu() {
		$icon_url = POLLIDO_WP_URL . 'assets/images/icon-20.png';

		$this->screen_hooks[] = add_menu_page(
			__( 'Pollido', 'pollido' ),
			__( 'Pollido', 'pollido' ),
			'manage_options',
			'pollido',
			array( $this, 'render_dashboard' ),
			$icon_url,
			58
		);

		$this->screen_hooks[] = add_submenu_page(
			'pollido',
			__( 'Pollido Genel Bakış', 'pollido' ),
			__( 'Genel Bakış', 'pollido' ),
			'manage_options',
			'pollido',
			array( $this, 'render_dashboard' )
		);

		$this->screen_hooks[] = add_submenu_page(
			'pollido',
			__( 'Pollido Ayarları', 'pollido' ),
			__( 'Ayarlar', 'pollido' ),
			'manage_options',
			'pollido-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Loads the admin stylesheet on the plugin screens.
	 *
	 * @param string $hook_suffix Current admin screen hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, $this->screen_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'pollido-admin',
			POLLIDO_WP_URL . 'assets/css/pollido-admin.css',
			array(),
			POLLIDO_WP_VERSION
		);
	}

	/**
	 * Prints the menu icon opacity fix inline so it applies on every admin page.
	 *
	 * WordPress core sets `opacity: 0.6` on non-active menu icons via
	 * `#adminmenu .wp-menu-image img`. This override ensures our brand mark
	 * stays fully opaque regardless of the active menu.
	 *
	 * @return void
	 */
	public function print_admin_menu_styles() {
		?>
		<style id="pollido-admin-menu-icon-fix">
			#adminmenu #toplevel_page_pollido .wp-menu-image img {
				opacity: 1;
			}
		</style>
		<?php
	}

	/**
	 * Renders the brand mark that is placed next to the screen title.
	 *
	 * @return void
	 */
	private function render_logo() {
		printf(
			'<img class="pollido-admin-logo" src="%s" alt="" width="28" height="22" />',
			esc_url( POLLIDO_WP_URL . 'assets/images/pollido-mark.svg' )
		);
	}

	/**
	 * Registers the settings option and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'pollido_settings_group',
			Pollido_Plugin::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Pollido_Plugin::default_settings(),
			)
		);
	}

	/**
	 * Sanitizes settings before they are stored.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		$current = get_option( Pollido_Plugin::OPTION_NAME, array() );
		$current = is_array( $current ) ? array_merge( Pollido_Plugin::default_settings(), $current ) : Pollido_Plugin::default_settings();
		$input   = is_array( $input ) ? $input : array();

		$output = array(
			'enabled'             => ! empty( $input['enabled'] ) ? 1 : 0,
			'auto_display'        => ! empty( $input['auto_display'] ) ? 1 : 0,
			'open_in_new_tab'     => ! empty( $input['open_in_new_tab'] ) ? 1 : 0,
			'auto_track'          => ! empty( $input['auto_track'] ) ? 1 : 0,
			'track_page_views'    => ! empty( $input['track_page_views'] ) ? 1 : 0,
			'woocommerce_tracking' => ! empty( $input['woocommerce_tracking'] ) ? 1 : 0,
			'debug'               => ! empty( $input['debug'] ) ? 1 : 0,
			'audience'            => 'all',
			'api_base_url'        => $current['api_base_url'],
			'api_key'             => $current['api_key'],
			'dashboard_url'       => $current['dashboard_url'],
			'delay_ms'            => 1200,
			'snooze_hours'        => 24,
			'excluded_paths'      => '',
			'trusted_proxy_cidrs' => $current['trusted_proxy_cidrs'],
		);

		if ( isset( $input['audience'] ) && in_array( $input['audience'], array( 'all', 'logged_in', 'logged_out' ), true ) ) {
			$output['audience'] = $input['audience'];
		}

		$api_base_url = isset( $input['api_base_url'] ) ? untrailingslashit( trim( (string) $input['api_base_url'] ) ) : '';
		if ( $this->plugin->is_valid_api_base_url( $api_base_url ) ) {
			$output['api_base_url'] = $api_base_url;
		} else {
			add_settings_error(
				'pollido_api_base_url',
				'pollido_invalid_api_base_url',
				__( 'API adresi geçerli bir HTTPS adresi olmalıdır.', 'pollido' ),
				'error'
			);
		}

		// The "clear" checkbox is submitted inside the option array, so the
		// sanitized $input is the only source that needs to be read here.
		$clear_api_key_requested = ! empty( $input['clear_api_key'] );

		$new_api_key = isset( $input['api_key'] ) ? trim( (string) $input['api_key'] ) : '';
		if ( '' !== $new_api_key ) {
			if ( preg_match( '/^pk_[A-Za-z0-9_-]{8,255}$/', $new_api_key ) ) {
				$output['api_key'] = $new_api_key;
			} else {
				add_settings_error(
					'pollido_api_key',
					'pollido_invalid_api_key',
					__( 'WordPress entegrasyonu için public (pk_) API anahtarı kullanılmalıdır.', 'pollido' ),
					'error'
				);
			}
		} elseif ( $clear_api_key_requested ) {
			$output['api_key'] = '';
		}

		$dashboard_url = isset( $input['dashboard_url'] ) ? trim( (string) $input['dashboard_url'] ) : '';
		if ( '' !== $dashboard_url ) {
			$dashboard_url = esc_url_raw( $dashboard_url );
			if ( '' !== $dashboard_url ) {
				$output['dashboard_url'] = $dashboard_url;
			}
		}

		$delay_ms           = isset( $input['delay_ms'] ) ? absint( $input['delay_ms'] ) : 1200;
		$output['delay_ms'] = min( 60000, $delay_ms );

		$snooze_hours           = isset( $input['snooze_hours'] ) ? absint( $input['snooze_hours'] ) : 24;
		$output['snooze_hours'] = min( 720, $snooze_hours );

		if ( isset( $input['excluded_paths'] ) ) {
			$raw_paths   = str_replace( array( "\r\n", "\r" ), "\n", (string) $input['excluded_paths'] );
			$paths       = array_filter( array_map( 'trim', explode( "\n", $raw_paths ) ) );
			$paths       = array_slice( array_values( $paths ), 0, 50 );
			$clean_paths = array();

			foreach ( $paths as $path ) {
				$clean_path = substr( sanitize_text_field( $path ), 0, 255 );
				if ( '' !== $clean_path ) {
					$clean_paths[] = $clean_path;
				}
			}

			$output['excluded_paths'] = implode( "\n", $clean_paths );
		}

		if ( isset( $input['trusted_proxy_cidrs'] ) ) {
			$raw_cidrs    = str_replace( array( "\r\n", "\r" ), "\n", (string) $input['trusted_proxy_cidrs'] );
			$cidr_items   = array_filter( array_map( 'trim', explode( "\n", $raw_cidrs ) ) );
			$cidr_items   = array_slice( array_values( $cidr_items ), 0, 50 );
			$clean_cidrs  = array();
			$invalid_cidr = false;

			foreach ( $cidr_items as $cidr ) {
				if ( $this->is_valid_cidr( $cidr ) ) {
					$clean_cidrs[] = substr( $cidr, 0, 64 );
				} else {
					$invalid_cidr = true;
					break;
				}
			}

			if ( $invalid_cidr ) {
				add_settings_error(
					'pollido_trusted_proxy_cidrs',
					'pollido_invalid_trusted_proxy_cidrs',
					__( 'Güvenilir proxy CIDR listesi geçersiz.', 'pollido' ),
					'error'
				);
			} else {
				$output['trusted_proxy_cidrs'] = implode( "\n", $clean_cidrs );
			}
		}

		if (
			$output['api_key'] !== (string) $current['api_key'] ||
			$output['api_base_url'] !== (string) $current['api_base_url']
		) {
			delete_option( Pollido_Plugin::TEST_OPTION );
		}

		return $output;
	}

	/**
	 * Renders the hybrid dashboard.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings      = $this->plugin->get_settings();
		$last_test     = get_option( Pollido_Plugin::TEST_OPTION, array() );
		$is_enabled    = ! empty( $settings['enabled'] );
		$is_configured = ! empty( $settings['api_key'] );
		$test_status   = is_array( $last_test ) && isset( $last_test['status'] ) ? $last_test['status'] : '';
		$key_prefix    = substr( (string) $settings['api_key'], 0, 8 );
		$is_test_key   = 0 === strpos( $key_prefix, 'pk_test_' );
		$is_live_key   = 0 === strpos( $key_prefix, 'pk_live_' );

		if ( ! $is_enabled ) {
			$status_class = 'notice-warning';
			$status_text  = __( 'Pollido entegrasyonu devre dışı bırakıldı.', 'pollido' );
		} elseif ( ! $is_configured ) {
			$status_class = 'notice-warning';
			$status_text  = __( 'Henüz bir public API anahtarı girilmedi.', 'pollido' );
		} elseif ( 'success' === $test_status ) {
			$status_class = 'notice-success';
			$status_text  = __( 'API anahtarı son bağlantı testinde doğrulandı.', 'pollido' );
		} elseif ( 'error' === $test_status ) {
			$status_class = 'notice-error';
			$status_text  = __( 'Son bağlantı testi başarısız oldu. Ayarlar sayfasından ayrıntıları inceleyin.', 'pollido' );
		} else {
			$status_class = 'notice-info';
			$status_text  = __( 'API anahtarı kaydedildi. Bağlantı testi henüz çalıştırılmadı.', 'pollido' );
		}
		?>
		<div class="wrap">
			<h1 class="pollido-admin-title">
				<?php $this->render_logo(); ?>
				<?php esc_html_e( 'Pollido', 'pollido' ); ?>
			</h1>

			<div class="notice <?php echo esc_attr( $status_class ); ?> inline">
				<p><?php echo esc_html( $status_text ); ?></p>
			</div>

			<?php if ( $is_test_key || $is_live_key ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php
						if ( $is_test_key ) {
							esc_html_e( 'Test ortamı anahtarı (pk_test_) kullanılıyor. Bu anahtarla yalnızca development ortamındaki kampanyalar gösterilir.', 'pollido' );
						} else {
							esc_html_e( 'Canlı ortam anahtarı (pk_live_) kullanılıyor. Yayın öncesi testlerinizi pk_test_ anahtarıyla yapmanız önerilir.', 'pollido' );
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="card" style="max-width: 860px; padding: 20px;">
				<h2><?php esc_html_e( 'Kurulum adımları', 'pollido' ); ?></h2>
				<p><?php esc_html_e( 'Pollido paneli kampanyaları yönetir; bu eklenti siteyi bağlar, popup\'ları gösterir ve sayfa görüntüleme, olay, satış ve etkileşim verilerini Pollido\'ya iletir.', 'pollido' ); ?></p>
				<ol class="pollido-setup-steps">
					<li>
						<strong><?php esc_html_e( 'Pollido panelinde Web uygulaması oluşturun.', 'pollido' ); ?></strong>
						<?php esc_html_e( 'Settings > Projects altında Web uygulaması ekleyin, ardından API Keys sayfasından test (pk_test_) veya canlı (pk_live_) public anahtarı oluşturun.', 'pollido' ); ?>
						<a href="https://developers.pollido.com/web/quickstart" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Web hızlı başlangıç', 'pollido' ); ?></a>
					</li>
					<li>
						<strong><?php esc_html_e( 'Public API anahtarını ve API adresini kaydedin.', 'pollido' ); ?></strong>
						<?php if ( $is_configured ) : ?>
							<span class="pollido-step-done"><?php esc_html_e( 'Anahtar kayıtlı.', 'pollido' ); ?></span>
						<?php else : ?>
							<span class="pollido-step-todo"><?php esc_html_e( 'Henüz anahtar girilmedi.', 'pollido' ); ?></span>
						<?php endif; ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarlara git', 'pollido' ); ?></a>
					</li>
					<li>
						<strong><?php esc_html_e( 'Bağlantı testini çalıştırın.', 'pollido' ); ?></strong>
						<?php if ( 'success' === $test_status ) : ?>
							<span class="pollido-step-done"><?php esc_html_e( 'Bağlantı doğrulandı.', 'pollido' ); ?></span>
						<?php elseif ( 'error' === $test_status ) : ?>
							<span class="pollido-step-error"><?php esc_html_e( 'Son test başarısız oldu.', 'pollido' ); ?></span>
						<?php else : ?>
							<span class="pollido-step-todo"><?php esc_html_e( 'Bağlantı testi henüz çalıştırılmadı.', 'pollido' ); ?></span>
						<?php endif; ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings#pollido-connection-test' ) ); ?>"><?php esc_html_e( 'Testi aç', 'pollido' ); ?></a>
					</li>
					<li>
						<strong><?php esc_html_e( 'Test kampanyasını yayınlayıp sitenizde açın.', 'pollido' ); ?></strong>
						<?php esc_html_e( 'Panelde development ortamında bir Web popup kampanyası oluşturup onaylayın; sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır.', 'pollido' ); ?>
						<a href="https://developers.pollido.com/testing/verify" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Test rehberi', 'pollido' ); ?></a>
					</li>
					<li>
						<strong><?php esc_html_e( 'Olay, satış ve kullanıcı takibini tamamlayın.', 'pollido' ); ?></strong>
						<?php esc_html_e( 'Giriş yapan WordPress kullanıcıları otomatik olarak tanıtılır. Google Analytics 4 / Meta Pixel varsa otomatik takibi açın; WooCommerce siparişleri teşekkür sayfasında otomatik bildirilir. Diğer eylemler için Pollido.track ve Pollido.purchase kullanılabilir.', 'pollido' ); ?>
						<a href="https://developers.pollido.com/getting-started/checklist" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Kurulum kontrol listesi', 'pollido' ); ?></a>
					</li>
				</ol>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $settings['dashboard_url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Pollido panelini aç', 'pollido' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>">
						<?php esc_html_e( 'WordPress ayarları', 'pollido' ); ?>
					</a>
					<a class="button" href="https://developers.pollido.com/web/installation" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Geliştirici dokümanları', 'pollido' ); ?>
					</a>
				</p>
			</div>

			<div class="card" style="max-width: 860px; padding: 20px; margin-top: 16px;">
				<h2><?php esc_html_e( 'Olay ve satış gönderme', 'pollido' ); ?></h2>
				<p><?php esc_html_e( 'Tema veya eklenti kodunuzdan standart olay adlarıyla olay gönderebilirsiniz. Olay adları büyük/küçük harfe duyarlıdır; kişisel veri göndermeyin.', 'pollido' ); ?></p>
				<p><code>Pollido.track("Add To Cart", { productId: "12345", price: 8999, quantity: 1 });</code></p>
				<p><code>Pollido.purchase({ orderId: "ORDER-2026-000123", itemCount: 1 });</code></p>
				<p><?php esc_html_e( 'Sipariş onay sayfasında sipariş numarasıyla purchase çağrısı yapmak zorunludur. WooCommerce kullanıyorsanız teşekkür sayfasında bu çağrı eklenti tarafından otomatik yapılır.', 'pollido' ); ?></p>
				<p><?php esc_html_e( 'Standart olay adları ve alanları:', 'pollido' ); ?> <a href="https://developers.pollido.com/events/standard-events" target="_blank" rel="noopener noreferrer">developers.pollido.com/events/standard-events</a></p>
			</div>

			<div class="card" style="max-width: 860px; padding: 20px; margin-top: 16px;">
				<h2><?php esc_html_e( 'Manuel kampanya tetikleyicisi', 'pollido' ); ?></h2>
				<p><?php esc_html_e( 'İçeriğe aşağıdaki kısa kodu ekleyerek kampanyayı yalnızca butona basıldığında gösterebilirsiniz:', 'pollido' ); ?></p>
				<p><code>[pollido_button text="Kampanyayı göster"]</code></p>
				<p><?php esc_html_e( 'Tema butonlarına uyum sağlamak için shortcode sınıfına kendi CSS sınıfınızı da ekleyebilirsiniz:', 'pollido' ); ?></p>
				<p><code>[pollido_button text="Fırsatı keşfet" class="my-button"]</code></p>
				<p><?php esc_html_e( 'Çerez izni yönetimi kullanıyorsanız otomatik gösterimi kapatıp izin verildiğinde şu olayı tetikleyebilirsiniz:', 'pollido' ); ?></p>
				<p><code>window.dispatchEvent(new CustomEvent('pollido:open'));</code></p>
			</div>

			<div class="card" style="max-width: 860px; padding: 20px; margin-top: 16px;">
				<h2><?php esc_html_e( 'Content Security Policy (CSP)', 'pollido' ); ?></h2>
				<p><?php esc_html_e( 'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin: style-src \'unsafe-inline\' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src https: data: (veya kampanya görsellerinizin adresleri). Eklenti scriptleri sitenizin kendi adresinden yüklenir.', 'pollido' ); ?></p>
				<p><a href="https://developers.pollido.com/web/csp" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'CSP rehberini aç', 'pollido' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the settings screen.
	 *
	 * @return void
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = $this->plugin->get_settings();
		$api_key  = (string) $settings['api_key'];
		?>
		<div class="wrap">
			<h1 class="pollido-admin-title">
				<?php $this->render_logo(); ?>
				<?php esc_html_e( 'Pollido Ayarları', 'pollido' ); ?>
			</h1>
			<p><?php esc_html_e( 'Bu ayarlar WordPress sitesinin Pollido backend\'ine bağlanmasını ve uygun popup kampanyalarının gösterilmesini sağlar.', 'pollido' ); ?></p>

			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'pollido_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Eklenti', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
								<?php esc_html_e( 'Pollido entegrasyonunu etkinleştir', 'pollido' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Otomatik gösterim', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="pollido-auto-display" name="pollido_settings[auto_display]" value="1" <?php checked( ! empty( $settings['auto_display'] ) ); ?> />
								<?php esc_html_e( 'Uygun kampanyaları sayfa yüklenince otomatik değerlendir', 'pollido' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sayfa görüntüleme takibi', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[track_page_views]" value="1" <?php checked( ! empty( $settings['track_page_views'] ) ); ?> />
								<?php esc_html_e( 'Sayfa görüntülemelerini otomatik gönder (ilk açılış ve SPA rota değişimleri)', 'pollido' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Sayfa hedefli kampanyalar ve sayfa hedefli dönüşümler için gereklidir. Kapatırsanız Pollido.page() fonksiyonunu kendiniz çağırmalısınız.', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Otomatik olay takibi', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[auto_track]" value="1" <?php checked( ! empty( $settings['auto_track'] ) ); ?> />
								<?php esc_html_e( 'Google Analytics 4 ve Meta Pixel olaylarını Pollido\'ya da gönder', 'pollido' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'view_item, add_to_cart, begin_checkout, purchase gibi GA4 ve Meta Pixel e-ticaret olayları standart Pollido olaylarına dönüştürülür. GA4 veya Meta Pixel yoksa JSON-LD Product verisinden Product Viewed gönderilir.', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WooCommerce satış takibi', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[woocommerce_tracking]" value="1" <?php checked( ! empty( $settings['woocommerce_tracking'] ) ); ?> />
								<?php esc_html_e( 'WooCommerce siparişlerini teşekkür sayfasında otomatik bildir', 'pollido' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Sipariş numarası orderId olarak gönderilir; aynı sipariş iki kez sayılmaz. WooCommerce yoksa bu ayarın etkisi olmaz.', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-audience"><?php esc_html_e( 'Kullanıcı kapsamı', 'pollido' ); ?></label></th>
						<td>
							<select id="pollido-audience" name="pollido_settings[audience]">
								<option value="all" <?php selected( $settings['audience'], 'all' ); ?>><?php esc_html_e( 'Tüm ziyaretçiler', 'pollido' ); ?></option>
								<option value="logged_in" <?php selected( $settings['audience'], 'logged_in' ); ?>><?php esc_html_e( 'Giriş yapmış kullanıcılar', 'pollido' ); ?></option>
								<option value="logged_out" <?php selected( $settings['audience'], 'logged_out' ); ?>><?php esc_html_e( 'Giriş yapmamış ziyaretçiler', 'pollido' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-api-base-url"><?php esc_html_e( 'API adresi', 'pollido' ); ?></label></th>
						<td>
							<input class="regular-text" type="url" id="pollido-api-base-url" name="pollido_settings[api_base_url]" value="<?php echo esc_attr( $settings['api_base_url'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Varsayılan: https://api.pollido.com', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-api-key"><?php esc_html_e( 'Public API anahtarı', 'pollido' ); ?></label></th>
						<td>
							<input class="regular-text" type="password" id="pollido-api-key" name="pollido_settings[api_key]" value="" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $api_key ? 'pk_… (değiştirmek için yeni anahtar girin)' : 'pk_live_...' ); ?>" />
							<?php if ( '' !== $api_key ) : ?>
								<?php
								$pollido_key_hint = sprintf(
									/* translators: 1: First characters of the API key, 2: Last characters of the API key. */
									__( 'Kayıtlı anahtar: %1$s••••%2$s. Anahtar tarayıcıya gönderilmez; değiştirmek için yeni anahtar girin.', 'pollido' ),
									substr( $api_key, 0, 8 ),
									substr( $api_key, -4 )
								);
								?>
								<p class="description"><?php echo esc_html( $pollido_key_hint ); ?></p>
								<label>
									<input type="checkbox" name="pollido_settings[clear_api_key]" value="1" />
									<?php esc_html_e( 'Kayıtlı API anahtarını temizle', 'pollido' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-dashboard-url"><?php esc_html_e( 'Yönetim paneli URL\'si', 'pollido' ); ?></label></th>
						<td>
							<input class="regular-text" type="url" id="pollido-dashboard-url" name="pollido_settings[dashboard_url]" value="<?php echo esc_attr( $settings['dashboard_url'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-delay-ms"><?php esc_html_e( 'Gösterim gecikmesi', 'pollido' ); ?></label></th>
						<td>
							<input type="number" min="0" max="60000" id="pollido-delay-ms" name="pollido_settings[delay_ms]" value="<?php echo esc_attr( $settings['delay_ms'] ); ?>" />
							<span><?php esc_html_e( 'ms', 'pollido' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-snooze-hours"><?php esc_html_e( 'Tekrar gösterme süresi', 'pollido' ); ?></label></th>
						<td>
							<input type="number" min="0" max="720" id="pollido-snooze-hours" name="pollido_settings[snooze_hours]" value="<?php echo esc_attr( $settings['snooze_hours'] ); ?>" />
							<span><?php esc_html_e( 'saat', 'pollido' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-excluded-paths"><?php esc_html_e( 'Hariç tutulacak yollar', 'pollido' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="5" id="pollido-excluded-paths" name="pollido_settings[excluded_paths]" placeholder="/wp-admin/*&#10;/hesabim/*"><?php echo esc_textarea( $settings['excluded_paths'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Her satıra bir yol yazın. * ve ? joker karakterleri kullanılabilir.', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pollido-trusted-proxy-cidrs"><?php esc_html_e( 'Güvenilir proxy CIDR listesi', 'pollido' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="4" id="pollido-trusted-proxy-cidrs" name="pollido_settings[trusted_proxy_cidrs]" placeholder="10.0.0.0/8&#10;2001:db8::/32"><?php echo esc_textarea( $settings['trusted_proxy_cidrs'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Yalnızca bu aralardaki reverse proxy adreslerinden gelen X-Forwarded-For veya Forwarded başlıkları güvenilir kabul edilir. Her satıra bir CIDR aralığı yazın.', 'pollido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'CTA davranışı', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[open_in_new_tab]" value="1" <?php checked( ! empty( $settings['open_in_new_tab'] ) ); ?> />
								<?php esc_html_e( 'CTA bağlantısını yeni sekmede aç', 'pollido' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hata ayıklama', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[debug]" value="1" <?php checked( ! empty( $settings['debug'] ) ); ?> />
								<?php esc_html_e( 'Tarayıcı konsolunda ayrıntılı hata günlükleri göster', 'pollido' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr />

			<h2 id="pollido-connection-test"><?php esc_html_e( 'Bağlantı testi', 'pollido' ); ?></h2>
			<p><?php esc_html_e( 'Kayıtlı API anahtarı ve API adresi kullanılarak anahtar doğrulaması yapılır. Test sonucu başarılı olmadan canlıya geçmeyin.', 'pollido' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pollido_test_connection" />
				<?php wp_nonce_field( 'pollido_test_connection' ); ?>
				<?php submit_button( __( 'Bağlantıyı test et', 'pollido' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Geliştirici kullanımı', 'pollido' ); ?></h2>
			<p><?php esc_html_e( 'Giriş yapan WordPress kullanıcıları wp_<id> sözde kimliğiyle otomatik tanıtılır; çıkış yapınca anonim ziyaretçiye dönülür. Kendi kullanıcı kimliğinizi kullanmak için pollido_wp_user_id filtresini veya JavaScript tarafında Pollido.identify("USER-123") çağrısını kullanabilirsiniz.', 'pollido' ); ?></p>
			<pre><code>Pollido.track("Add To Cart", {
  productId: "12345",
  productName: "AirPods Pro",
  brand: "Apple",
  category: "Headphones",
  price: 8999,
  quantity: 1
});

Pollido.purchase({
  orderId: "ORDER-2026-000123",
  itemCount: 1
});

Pollido.identify("USER-123"); // girişten sonra
Pollido.reset();              // çıkıştan sonra</code></pre>
			<p>
				<a href="https://developers.pollido.com/getting-started/checklist" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Kurulum kontrol listesi', 'pollido' ); ?></a>
				&nbsp;|&nbsp;
				<a href="https://developers.pollido.com/web/events" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Olay dokümanı', 'pollido' ); ?></a>
				&nbsp;|&nbsp;
				<a href="https://developers.pollido.com/web/purchase" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Satış takibi dokümanı', 'pollido' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Tests the configured backend connection.
	 *
	 * @return void
	 */
	public function handle_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'Bu işlem için yetkiniz yok.', 'pollido' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'pollido_test_connection' );

		$settings = $this->plugin->get_settings();
		$api_key  = trim( (string) $settings['api_key'] );

		if ( '' === $api_key ) {
			$this->redirect_test_result( 'error', __( 'Önce bir public API anahtarı kaydedin.', 'pollido' ) );
		}

		$base_url = $this->plugin->get_api_base_url();
		if ( ! $this->plugin->is_valid_api_base_url( $base_url ) ) {
			$this->redirect_test_result( 'error', __( 'Pollido API adresi geçersiz.', 'pollido' ) );
		}

		$response = wp_remote_get(
			$base_url . '/sdk/v1/config',
			array(
				'timeout'             => 12,
				'redirection'         => 0,
				'limit_response_size' => 32768,
				'headers'             => array(
					'X-Api-Key'  => $api_key,
					'User-Agent' => 'Pollido WordPress Plugin/' . POLLIDO_WP_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->redirect_test_result( 'error', __( 'Pollido servisine ulaşılamadı.', 'pollido' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( $status < 200 || $status >= 300 ) {
			$message = __( 'Pollido bağlantı testini reddetti.', 'pollido' );
			if ( is_array( $data ) && ! empty( $data['message'] ) ) {
				$message = sanitize_text_field( (string) $data['message'] );
			}

			$this->redirect_test_result( 'error', $message );
		}

		if ( ! is_array( $data ) || ( isset( $data['success'] ) && false === $data['success'] ) ) {
			$this->redirect_test_result( 'error', __( 'Pollido geçersiz bir yanıt döndürdü.', 'pollido' ) );
		}

		$environment = isset( $data['data']['environment'] ) ? sanitize_text_field( (string) $data['data']['environment'] ) : '';

		$this->redirect_test_result(
			'success',
			'' !== $environment
				? sprintf(
					/* translators: %s: Pollido environment name. */
					__( 'Bağlantı başarılı. API anahtarı doğrulandı (%s ortamı).', 'pollido' ),
					$environment
				)
				: __( 'Bağlantı başarılı. API anahtarı doğrulandı.', 'pollido' )
		);
	}

	/**
	 * Redirects back to the settings page with a test result.
	 *
	 * @param string $status  Result status.
	 * @param string $message Result message.
	 * @return void
	 */
	private function redirect_test_result( $status, $message ) {
		$status  = sanitize_key( $status );
		$message = sanitize_text_field( $message );

		update_option(
			Pollido_Plugin::TEST_OPTION,
			array(
				'status'    => $status,
				'message'   => $message,
				'timestamp' => time(),
			),
			false
		);

		set_transient(
			self::NOTICE_TRANSIENT,
			array(
				'status'  => $status,
				'message' => $message,
			),
			5 * MINUTE_IN_SECONDS
		);

		$url = add_query_arg(
			array(
				'page' => 'pollido-settings',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Validates one IPv4 or IPv6 CIDR range.
	 *
	 * @param string $cidr Candidate CIDR range.
	 * @return bool
	 */
	private function is_valid_cidr( $cidr ) {
		$cidr = trim( (string) $cidr );
		if ( '' === $cidr || false === strpos( $cidr, '/' ) ) {
			return false;
		}

		$parts = explode( '/', $cidr, 2 );
		$bits  = $parts[1];
		if ( ! ctype_digit( $bits ) ) {
			return false;
		}

		// Validate the address first so inet_pton() cannot emit warnings.
		$address = filter_var( $parts[0], FILTER_VALIDATE_IP );
		if ( false === $address ) {
			return false;
		}

		$packed = inet_pton( $address );
		if ( false === $packed ) {
			return false;
		}

		$max_bits = 16 === strlen( $packed ) ? 128 : 32;

		if ( (int) $bits > $max_bits ) {
			return false;
		}

		if (
			16 === strlen( $packed ) &&
			"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff" === substr( $packed, 0, 12 )
		) {
			return (int) $bits >= 96;
		}

		return true;
	}

	/**
	 * Displays a connection-test result after redirect.
	 *
	 * The message is read from a short-lived transient instead of the query
	 * string, so no request-controlled text is ever rendered in the admin.
	 *
	 * @return void
	 */
	public function render_test_notice() {
		$notice = get_transient( self::NOTICE_TRANSIENT );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}

		delete_transient( self::NOTICE_TRANSIENT );

		$status  = isset( $notice['status'] ) ? sanitize_key( (string) $notice['status'] ) : '';
		$message = sanitize_text_field( (string) $notice['message'] );

		if ( '' === $message ) {
			return;
		}

		$class = 'success' === $status ? 'notice-success' : 'notice-error';

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $message )
		);
	}
}
