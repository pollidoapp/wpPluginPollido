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
	 * Admin page to return to after a connection test.
	 *
	 * @var string
	 */
	private $test_return = 'settings';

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

		wp_enqueue_script(
			'pollido-admin',
			POLLIDO_WP_URL . 'assets/js/pollido-admin.js',
			array(),
			POLLIDO_WP_VERSION,
			true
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
			'enabled'              => ! empty( $input['enabled'] ) ? 1 : 0,
			'auto_display'         => ! empty( $input['auto_display'] ) ? 1 : 0,
			'open_in_new_tab'      => ! empty( $input['open_in_new_tab'] ) ? 1 : 0,
			'auto_track'           => ! empty( $input['auto_track'] ) ? 1 : 0,
			'track_page_views'     => ! empty( $input['track_page_views'] ) ? 1 : 0,
			'woocommerce_tracking' => ! empty( $input['woocommerce_tracking'] ) ? 1 : 0,
			'standard_events'      => ! empty( $input['standard_events'] ) ? 1 : 0,
			'debug'                => ! empty( $input['debug'] ) ? 1 : 0,
			'audience'             => 'all',
			'api_base_url'         => $current['api_base_url'],
			'api_key'              => $current['api_key'],
			'dashboard_url'        => $current['dashboard_url'],
			'delay_ms'             => 1200,
			'snooze_hours'         => 24,
			'excluded_paths'       => '',
			'trusted_proxy_cidrs'  => $current['trusted_proxy_cidrs'],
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
	 * Builds the onboarding state shown on the overview screen.
	 *
	 * @param array<string, mixed> $settings  Plugin settings.
	 * @param mixed                $last_test Last connection test result.
	 * @return array<string, mixed>
	 */
	private function get_overview_state( $settings, $last_test ) {
		$api_key      = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$test_status  = is_array( $last_test ) && isset( $last_test['status'] ) ? sanitize_key( (string) $last_test['status'] ) : '';
		$test_message = is_array( $last_test ) && isset( $last_test['message'] ) ? sanitize_text_field( (string) $last_test['message'] ) : '';
		$test_time    = is_array( $last_test ) && isset( $last_test['timestamp'] ) ? (int) $last_test['timestamp'] : 0;

		$configured       = '' !== $api_key;
		$connected        = $configured && 'success' === $test_status;
		$page_views       = ! empty( $settings['track_page_views'] );
		$monitoring_ready = $connected && $page_views;

		$checks    = array( $configured, $connected, $monitoring_ready );
		$completed = 0;
		foreach ( $checks as $check ) {
			if ( $check ) {
				++$completed;
			}
		}

		return array(
			'enabled'              => ! empty( $settings['enabled'] ),
			'configured'           => $configured,
			'connected'            => $connected,
			'test_status'          => $test_status,
			'test_message'         => $test_message,
			'test_time'            => $test_time,
			'api_prefix'           => $configured ? substr( $api_key, 0, 8 ) : '',
			'is_test_key'          => 0 === strpos( $api_key, 'pk_test_' ),
			'is_live_key'          => 0 === strpos( $api_key, 'pk_live_' ),
			'page_views'           => $page_views,
			'monitoring_ready'     => $monitoring_ready,
			'auto_track'           => ! empty( $settings['auto_track'] ),
			'woocommerce_active'   => class_exists( 'WooCommerce' ),
			'woocommerce_tracking' => class_exists( 'WooCommerce' ) && ! empty( $settings['woocommerce_tracking'] ),
			'standard_events'      => ! empty( $settings['standard_events'] ),
			'dashboard_url'        => isset( $settings['dashboard_url'] ) ? (string) $settings['dashboard_url'] : '',
			'completed'            => $completed,
			'total'                => count( $checks ),
			'progress'             => (int) round( $completed / max( 1, count( $checks ) ) * 100 ),
		);
	}

	/**
	 * Renders the environment badge for the configured key.
	 *
	 * @param array<string, mixed> $state Overview state.
	 * @return void
	 */
	private function render_overview_environment_badge( $state ) {
		if ( $state['is_test_key'] ) {
			echo '<span class="pollido-badge pollido-badge--warning">' . esc_html__( 'Test ortamı', 'pollido' ) . '</span>';
			return;
		}

		if ( $state['is_live_key'] ) {
			echo '<span class="pollido-badge pollido-badge--success">' . esc_html__( 'Canlı ortam', 'pollido' ) . '</span>';
		}
	}

	/**
	 * Renders a connection-test form.
	 *
	 * @param string $label         Button label.
	 * @param string $button_class  Button CSS classes.
	 * @param string $return_page   Admin page to return to after the test.
	 * @return void
	 */
	private function render_test_form( $label, $button_class = 'button', $return_page = 'overview' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pollido-inline-form">
			<input type="hidden" name="action" value="pollido_test_connection" />
			<input type="hidden" name="pollido_return" value="<?php echo esc_attr( $return_page ); ?>" />
			<?php wp_nonce_field( 'pollido_test_connection' ); ?>
			<button type="submit" class="<?php echo esc_attr( $button_class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Renders the overview status hero.
	 *
	 * @param array<string, mixed> $state Overview state.
	 * @return void
	 */
	private function render_overview_hero( $state ) {
		$tone        = 'info';
		$title       = __( 'Pollido kurulumu', 'pollido' );
		$description = __( 'Kurulum durumunuzu buradan takip edebilirsiniz.', 'pollido' );

		if ( ! $state['enabled'] ) {
			$tone        = 'warning';
			$title       = __( 'Pollido entegrasyonu kapalı', 'pollido' );
			$description = __( 'Eklenti etkin görünüyor ancak entegrasyon ayarlardan devre dışı bırakılmış. Popup\'ları göstermeye başlamak için entegrasyonu etkinleştirin.', 'pollido' );
		} elseif ( ! $state['configured'] ) {
			$tone        = 'warning';
			$title       = __( 'İlk adım: API anahtarı', 'pollido' );
			$description = __( 'Pollido panelinde bir Web uygulaması oluşturup public API anahtarını (pk_test_ veya pk_live_) ayarlara ekleyin.', 'pollido' );
		} elseif ( 'error' === $state['test_status'] ) {
			$tone        = 'error';
			$title       = __( 'Bağlantı doğrulanamadı', 'pollido' );
			$description = '' !== $state['test_message'] ? $state['test_message'] : __( 'Son bağlantı testi başarısız oldu. Anahtarı ve API adresini kontrol edip yeniden deneyin.', 'pollido' );
		} elseif ( ! $state['connected'] ) {
			$tone        = 'warning';
			$title       = __( 'Bağlantıyı doğrulayın', 'pollido' );
			$description = __( 'API anahtarı kayıtlı. Kuruluma devam etmek için bağlantı testini çalıştırın.', 'pollido' );
		} elseif ( $state['is_test_key'] ) {
			$tone        = 'success';
			$title       = __( 'Test ortamına bağlısınız', 'pollido' );
			$description = __( 'Bağlantı doğrulandı. Şimdi panelde development ortamında bir test kampanyası yayınlayıp sitenizde doğrulayın. Test bittikten sonra canlı anahtara geçin.', 'pollido' );
		} elseif ( $state['is_live_key'] ) {
			$tone        = 'success';
			$title       = __( 'Canlıya hazırsınız', 'pollido' );
			$description = __( 'Canlı API anahtarı doğrulandı. Pollido panelinden kampanya yayınlayabilir, sonuçları bu bağlantı üzerinden takip edebilirsiniz.', 'pollido' );
		} else {
			$tone        = 'success';
			$title       = __( 'Bağlantı hazır', 'pollido' );
			$description = __( 'API bağlantısı doğrulandı. Panelden kampanya yayınlayarak devam edebilirsiniz.', 'pollido' );
		}
		?>
		<div class="pollido-overview-hero pollido-overview-hero--<?php echo esc_attr( $tone ); ?>">
			<div class="pollido-overview-hero__copy">
				<span class="pollido-eyebrow"><?php esc_html_e( 'Kurulum durumu', 'pollido' ); ?></span>
				<?php if ( $state['configured'] ) : ?>
					<?php echo ' '; ?>
					<?php $this->render_overview_environment_badge( $state ); ?>
				<?php endif; ?>
				<h2><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $description ); ?></p>
				<div class="pollido-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $state['progress'] ); ?>">
					<span style="width: <?php echo esc_attr( (string) $state['progress'] ); ?>%;"></span>
				</div>
				<p class="pollido-progress-label">
					<?php
					printf(
						/* translators: 1: Completed setup steps, 2: Total setup steps. */
						esc_html__( '%1$d / %2$d adım tamam', 'pollido' ),
						(int) $state['completed'],
						(int) $state['total']
					);
					?>
				</p>
			</div>
			<div class="pollido-overview-hero__actions">
				<?php if ( ! $state['enabled'] || ! $state['configured'] ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>">
						<?php echo esc_html( ! $state['enabled'] ? __( 'Entegrasyonu etkinleştir', 'pollido' ) : __( 'API anahtarı ekle', 'pollido' ) ); ?>
					</a>
				<?php elseif ( ! $state['connected'] ) : ?>
					<?php $this->render_test_form( __( 'Bağlantıyı test et', 'pollido' ), 'button button-primary', 'overview' ); ?>
				<?php else : ?>
					<a class="button button-primary" href="<?php echo esc_url( $state['dashboard_url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Pollido panelini aç', 'pollido' ); ?>
					</a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarlar', 'pollido' ); ?></a>
				<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Sitemi aç', 'pollido' ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the setup checklist.
	 *
	 * @param array<string, mixed> $state Overview state.
	 * @return void
	 */
	private function render_overview_checklist( $state ) {
		$connection_class = 'is-current';
		$connection_text  = __( 'Henüz test edilmedi.', 'pollido' );

		if ( 'success' === $state['test_status'] ) {
			$connection_class = 'is-done';
			$connection_text  = __( 'Bağlantı doğrulandı.', 'pollido' );
			if ( $state['test_time'] > 0 ) {
				$connection_text = sprintf(
					/* translators: %s: Date and time of the latest connection test. */
					__( 'Bağlantı doğrulandı: %s', 'pollido' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['test_time'] )
				);
			}
		} elseif ( 'error' === $state['test_status'] ) {
			$connection_class = 'is-error';
			$connection_text  = '' !== $state['test_message'] ? $state['test_message'] : __( 'Son test başarısız oldu.', 'pollido' );
		}
		?>
		<div class="card pollido-overview-card">
			<h2><?php esc_html_e( 'Kurulum kontrol listesi', 'pollido' ); ?></h2>
			<p><?php esc_html_e( 'Yeşil işaretli adımlar tamamlandı. Mavi adım şu anda üzerinde çalışmanız gereken adımdır.', 'pollido' ); ?></p>
			<ol class="pollido-checklist">
				<li class="<?php echo $state['configured'] ? 'is-done' : 'is-current'; ?>">
					<span class="pollido-checklist__marker" aria-hidden="true"><?php echo $state['configured'] ? '&#10003;' : '1'; ?></span>
					<div class="pollido-checklist__body">
						<h3><?php esc_html_e( 'API anahtarı', 'pollido' ); ?></h3>
						<span class="pollido-checklist__status">
							<?php if ( $state['configured'] ) : ?>
								<?php
								printf(
									/* translators: %s: First characters of the stored API key. */
									esc_html__( '%s… anahtarı kayıtlı.', 'pollido' ),
									esc_html( $state['api_prefix'] )
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Anahtar bekleniyor.', 'pollido' ); ?>
							<?php endif; ?>
						</span>
						<p><?php esc_html_e( 'Pollido panelindeki API Keys sayfasından public anahtarınızı oluşturun ve ayarlara kaydedin.', 'pollido' ); ?></p>
					</div>
					<div class="pollido-checklist__action">
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarlara git', 'pollido' ); ?></a>
					</div>
				</li>
				<li class="<?php echo esc_attr( $connection_class ); ?>">
					<span class="pollido-checklist__marker" aria-hidden="true"><?php echo 'is-done' === $connection_class ? '&#10003;' : '2'; ?></span>
					<div class="pollido-checklist__body">
						<h3><?php esc_html_e( 'Bağlantı testi', 'pollido' ); ?></h3>
						<span class="pollido-checklist__status"><?php echo esc_html( $connection_text ); ?></span>
						<p><?php esc_html_e( 'Anahtarın Pollido servisi tarafından kabul edildiğini doğrular. Test başarılı olmadan canlıya geçmeyin.', 'pollido' ); ?></p>
					</div>
					<div class="pollido-checklist__action">
						<?php if ( $state['configured'] ) : ?>
							<?php $this->render_test_form( __( 'Testi çalıştır', 'pollido' ), 'button button-small', 'overview' ); ?>
						<?php else : ?>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Önce anahtar ekle', 'pollido' ); ?></a>
						<?php endif; ?>
					</div>
				</li>
				<li class="<?php echo $state['monitoring_ready'] ? 'is-done' : 'is-current'; ?>">
					<span class="pollido-checklist__marker" aria-hidden="true"><?php echo $state['monitoring_ready'] ? '&#10003;' : '3'; ?></span>
					<div class="pollido-checklist__body">
						<h3><?php esc_html_e( 'İzleme hazırlığı', 'pollido' ); ?></h3>
						<span class="pollido-checklist__status">
							<?php
							if ( $state['monitoring_ready'] ) {
								esc_html_e( 'Sayfa görüntüleme takibi hazır.', 'pollido' );
							} elseif ( $state['page_views'] ) {
								esc_html_e( 'Bağlantı tamamlanınca hazır olacak.', 'pollido' );
							} else {
								esc_html_e( 'Sayfa görüntüleme takibi kapalı.', 'pollido' );
							}
							?>
						</span>
						<div class="pollido-status-chips">
							<span class="pollido-badge <?php echo $state['page_views'] ? 'pollido-badge--success' : 'pollido-badge--warning'; ?>"><?php esc_html_e( 'Sayfa takibi', 'pollido' ); ?></span>
							<span class="pollido-badge <?php echo $state['woocommerce_tracking'] ? 'pollido-badge--success' : 'pollido-badge--info'; ?>"><?php esc_html_e( 'WooCommerce', 'pollido' ); ?></span>
							<span class="pollido-badge <?php echo $state['auto_track'] ? 'pollido-badge--success' : 'pollido-badge--info'; ?>"><?php esc_html_e( 'GA4 / Meta', 'pollido' ); ?></span>
							<span class="pollido-badge <?php echo $state['standard_events'] ? 'pollido-badge--success' : 'pollido-badge--info'; ?>"><?php esc_html_e( 'Standart olaylar', 'pollido' ); ?></span>
						</div>
						<p><?php esc_html_e( 'Sayfa hedefli kampanyalar için sayfa takibi gereklidir. Satış ve reklam olayları isteğe bağlı olarak açılabilir.', 'pollido' ); ?></p>
					</div>
					<div class="pollido-checklist__action">
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'İzlemeyi ayarla', 'pollido' ); ?></a>
					</div>
				</li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Renders the dynamic next-step guidance.
	 *
	 * @param array<string, mixed> $state Overview state.
	 * @return void
	 */
	private function render_overview_next_step( $state ) {
		$dashboard_url = $state['dashboard_url'];
		$title         = __( 'Sıradaki adım', 'pollido' );
		?>
		<div class="pollido-next-step">
			<h2><?php echo esc_html( $title ); ?></h2>
			<?php if ( ! $state['enabled'] ) : ?>
				<p><?php esc_html_e( 'Ayarlar sayfasında “Pollido entegrasyonunu etkinleştir” seçeneğini işaretleyip kaydedin. Bu seçenek kapalıyken popup\'lar ve olaylar gönderilmez.', 'pollido' ); ?></p>
				<div class="pollido-next-step__actions">
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarları aç', 'pollido' ); ?></a>
				</div>
			<?php elseif ( ! $state['configured'] ) : ?>
				<p><?php esc_html_e( 'Pollido panelinde Web uygulaması oluşturun, API Keys sayfasından public anahtarı kopyalayın ve ayarlara yapıştırın. Test ortamında başlamak için pk_test_ anahtarını kullanın.', 'pollido' ); ?></p>
				<div class="pollido-next-step__actions">
					<a class="button button-primary" href="<?php echo esc_url( $dashboard_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Panele git', 'pollido' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'API anahtarı ekle', 'pollido' ); ?></a>
				</div>
			<?php elseif ( ! $state['connected'] ) : ?>
				<p><?php esc_html_e( 'Anahtar kayıtlı. Şimdi bağlantı testini çalıştırın; test başarılı olduğunda kurulumun temel adımları tamamlanır.', 'pollido' ); ?></p>
				<div class="pollido-next-step__actions">
					<?php $this->render_test_form( __( 'Bağlantıyı test et', 'pollido' ), 'button button-primary', 'overview' ); ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarları kontrol et', 'pollido' ); ?></a>
				</div>
			<?php elseif ( $state['is_test_key'] ) : ?>
				<p><?php esc_html_e( 'Test ortamı hazır. Pollido panelinde development ortamında bir Web popup kampanyası oluşturup onaylayın. Sayfa kuralına uyan bir sayfayı ziyaret ettiğinizde popup görünmeli ve gösterim sayısı artmalıdır. Test bittikten sonra canlı anahtara geçin.', 'pollido' ); ?></p>
				<div class="pollido-next-step__actions">
					<a class="button button-primary" href="<?php echo esc_url( $dashboard_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Test kampanyası oluştur', 'pollido' ); ?></a>
					<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Sitede doğrula', 'pollido' ); ?></a>
					<a class="button" href="https://developers.pollido.com/testing/verify" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Test rehberi', 'pollido' ); ?></a>
				</div>
			<?php else : ?>
				<p><?php esc_html_e( 'Bağlantı hazır. Pollido panelinden kampanya oluşturup yayınlayabilirsiniz. Yayınlanan kampanyalar sayfa kurallarına uyan ziyaretçilere otomatik gösterilir.', 'pollido' ); ?></p>
				<div class="pollido-next-step__actions">
					<a class="button button-primary" href="<?php echo esc_url( $dashboard_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Kampanya oluştur', 'pollido' ); ?></a>
					<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Sitemi aç', 'pollido' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the optional integration status cards.
	 *
	 * @param array<string, mixed> $state Overview state.
	 * @return void
	 */
	private function render_overview_integrations( $state ) {
		?>
		<div class="card pollido-overview-card">
			<h2><?php esc_html_e( 'İzleme ve entegrasyonlar', 'pollido' ); ?></h2>
			<p><?php esc_html_e( 'Temel kurulum tamamlandıktan sonra hangi verilerin otomatik gönderileceğini buradan kontrol edebilirsiniz.', 'pollido' ); ?></p>
			<div class="pollido-integration-grid">
				<div class="pollido-integration-item">
					<h3>
						<?php esc_html_e( 'Sayfa görüntüleme', 'pollido' ); ?>
						<span class="pollido-badge <?php echo $state['page_views'] ? 'pollido-badge--success' : 'pollido-badge--warning'; ?>">
							<?php echo $state['page_views'] ? esc_html__( 'Otomatik', 'pollido' ) : esc_html__( 'Manuel', 'pollido' ); ?>
						</span>
					</h3>
					<p><?php esc_html_e( 'İlk açılış ve SPA rota değişimleri otomatik gönderilir. Kapalıysa Pollido.page() çağrısı gerekir.', 'pollido' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarları düzenle', 'pollido' ); ?></a>
				</div>
				<div class="pollido-integration-item">
					<h3>
						<?php esc_html_e( 'WooCommerce satışları', 'pollido' ); ?>
						<span class="pollido-badge <?php echo $state['woocommerce_tracking'] ? 'pollido-badge--success' : 'pollido-badge--info'; ?>">
							<?php
							if ( ! $state['woocommerce_active'] ) {
								esc_html_e( 'WooCommerce yok', 'pollido' );
							} elseif ( $state['woocommerce_tracking'] ) {
								esc_html_e( 'Otomatik', 'pollido' );
							} else {
								esc_html_e( 'Kapalı', 'pollido' );
							}
							?>
						</span>
					</h3>
					<p><?php esc_html_e( 'WooCommerce etkinse siparişler teşekkür sayfasında orderId ile otomatik bildirilir; aynı sipariş iki kez sayılmaz.', 'pollido' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarları düzenle', 'pollido' ); ?></a>
				</div>
				<div class="pollido-integration-item">
					<h3>
						<?php esc_html_e( 'GA4 / Meta Pixel köprüsü', 'pollido' ); ?>
						<span class="pollido-badge <?php echo $state['auto_track'] ? 'pollido-badge--success' : 'pollido-badge--info'; ?>">
							<?php echo $state['auto_track'] ? esc_html__( 'Açık', 'pollido' ) : esc_html__( 'Kapalı', 'pollido' ); ?>
						</span>
					</h3>
					<p><?php esc_html_e( 'Açıksa GA4 ve Meta Pixel e-ticaret olayları Pollido olaylarına çevrilir. GA4/Meta yoksa JSON-LD ürün verisinden Product Viewed gönderilir.', 'pollido' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings' ) ); ?>"><?php esc_html_e( 'Ayarları düzenle', 'pollido' ); ?></a>
				</div>
				<div class="pollido-integration-item">
					<h3>
						<?php esc_html_e( 'Kullanıcı tanımlama', 'pollido' ); ?>
						<span class="pollido-badge pollido-badge--success"><?php esc_html_e( 'Otomatik', 'pollido' ); ?></span>
					</h3>
					<p><?php esc_html_e( 'Giriş yapan WordPress kullanıcıları wp_<id> kimliğiyle tanıtılır. Kendi kimliğiniz için Pollido.identify() veya pollido_wp_user_id filtresini kullanın.', 'pollido' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=pollido-settings#pollido-connection-test' ) ); ?>"><?php esc_html_e( 'Geliştirici kullanımı', 'pollido' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders copyable code examples and advanced guidance.
	 *
	 * @return void
	 */
	private function render_overview_usage() {
		?>
		<div class="card pollido-overview-card">
			<h2><?php esc_html_e( 'Kod örnekleri ve ileri düzey', 'pollido' ); ?></h2>
			<p><?php esc_html_e( 'Temel kurulum için kod yazmanız gerekmez. Tema veya eklenti geliştiriyorsanız aşağıdaki örnekleri kullanabilirsiniz.', 'pollido' ); ?></p>

			<details class="pollido-details">
				<summary><?php esc_html_e( 'Olay ve satış gönderme', 'pollido' ); ?></summary>
				<p><?php esc_html_e( 'Olay adları büyük/küçük harfe duyarlıdır. E-posta, ad veya telefon gibi kişisel verileri göndermeyin.', 'pollido' ); ?></p>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-track">Pollido.track("Add To Cart", {
	productId: "12345",
	productName: "AirPods Pro",
	brand: "Apple",
	category: "Headphones",
	price: 8999,
	quantity: 1
});</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-track"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-purchase">Pollido.purchase({
	orderId: "ORDER-2026-000123",
	itemCount: 1
});</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-purchase"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-identify">Pollido.identify("USER-123"); // girişten sonra
Pollido.reset();              // çıkıştan sonra
Pollido.page();               // SPA rota değişiminde</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-identify"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
				<p>
					<a href="https://developers.pollido.com/events/standard-events" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Standart olaylar', 'pollido' ); ?></a>
					&nbsp;|&nbsp;
					<a href="https://developers.pollido.com/web/purchase" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Satış takibi dokümanı', 'pollido' ); ?></a>
				</p>
			</details>

			<details class="pollido-details">
				<summary><?php esc_html_e( 'Manuel kampanya gösterimi', 'pollido' ); ?></summary>
				<p><?php esc_html_e( 'Kampanyayı yalnızca butona basıldığında göstermek için shortcode kullanın:', 'pollido' ); ?></p>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-shortcode">[pollido_button text="Kampanyayı göster"]</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-shortcode"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
				<p><?php esc_html_e( 'Çerez izni yönetimi kullanıyorsanız otomatik gösterimi kapatıp onay verildiğinde şu olayı tetikleyin:', 'pollido' ); ?></p>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-consent">window.dispatchEvent(new CustomEvent('pollido:open'));</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-consent"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
			</details>

			<details class="pollido-details">
				<summary><?php esc_html_e( 'Content Security Policy (CSP)', 'pollido' ); ?></summary>
				<p><?php esc_html_e( 'Sitenizde CSP varsa popup\'ların çalışması için şu izinleri ekleyin:', 'pollido' ); ?></p>
				<div class="pollido-code-block">
					<pre><code id="pollido-snippet-csp">style-src 'unsafe-inline' https://fonts.googleapis.com;
font-src https://fonts.gstatic.com https: data:;
img-src https: http: data:;</code></pre>
					<button type="button" class="button button-small pollido-copy" data-pollido-copy="pollido-snippet-csp"><?php esc_html_e( 'Kopyala', 'pollido' ); ?></button>
				</div>
				<p><?php esc_html_e( 'Eklenti scriptleri sitenizin kendi adresinden yüklenir. Görsel kaynakları kampanya içeriğinize göre daraltabilirsiniz.', 'pollido' ); ?></p>
				<p><a href="https://developers.pollido.com/web/csp" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'CSP rehberini aç', 'pollido' ); ?></a></p>
			</details>

			<p class="pollido-muted">
				<?php esc_html_e( 'Dokümantasyon:', 'pollido' ); ?>
				<a href="https://developers.pollido.com/web/quickstart" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Web hızlı başlangıç', 'pollido' ); ?></a>
				&nbsp;|&nbsp;
				<a href="https://developers.pollido.com/getting-started/checklist" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Kurulum kontrol listesi', 'pollido' ); ?></a>
				&nbsp;|&nbsp;
				<a href="https://developers.pollido.com/web/installation" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Geliştirici dokümanları', 'pollido' ); ?></a>
			</p>
		</div>
		<?php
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

		$settings  = $this->plugin->get_settings();
		$last_test = get_option( Pollido_Plugin::TEST_OPTION, array() );
		$state     = $this->get_overview_state( $settings, $last_test );
		?>
		<div class="wrap">
			<h1 class="pollido-admin-title">
				<?php $this->render_logo(); ?>
				<?php esc_html_e( 'Pollido', 'pollido' ); ?>
			</h1>

			<?php $this->render_overview_hero( $state ); ?>
			<?php $this->render_overview_checklist( $state ); ?>
			<?php $this->render_overview_next_step( $state ); ?>
			<?php $this->render_overview_integrations( $state ); ?>
			<?php $this->render_overview_usage(); ?>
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
						<th scope="row"><?php esc_html_e( 'Standart olaylar', 'pollido' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="pollido_settings[standard_events]" value="1" <?php checked( ! empty( $settings['standard_events'] ) ); ?> />
								<?php esc_html_e( 'Standart olayları gönder (Coupon Applied, Login, Sign Up)', 'pollido' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Kupon, giriş ve kayıt olayları GA4 ve Meta Pixel\'e gönderilmediği için her zaman bu eklentiden gider. Otomatik olay takibi kapalıysa Product Viewed, Add To Cart, Remove From Cart, Search, Category Viewed ve Begin Checkout olayları da eklenir. Hiçbir kişisel bilgi gönderilmez.', 'pollido' ); ?></p>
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
				<input type="hidden" name="pollido_return" value="settings" />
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

		$return = isset( $_POST['pollido_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['pollido_return'] ) ) : 'settings';
		if ( in_array( $return, array( 'overview', 'settings' ), true ) ) {
			$this->test_return = $return;
		}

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
				'page' => 'overview' === $this->test_return ? 'pollido' : 'pollido-settings',
			),
			admin_url( 'admin.php' )
		);

		if ( 'settings' === $this->test_return ) {
			$url .= '#pollido-connection-test';
		}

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
