<?php
/**
 * Optional, locally rendered Pro information for administrators.
 * No remote requests, tracking, timers or paid-feature code are included.
 *
 * @package ssf_pdf_catalog_generator
 */

defined( 'ABSPATH' ) || exit;

final class SSFPCUP_Upgrade_Info {
	private static $file;
	private static $details_hook = '';

	public static function boot( $file ) {
		self::$file = $file;
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $file ), array( __CLASS__, 'action_links' ) );
	}

	/** This fixed configuration is shipped with this release, never fetched. */
	public static function config() {
		return array(
			'name'          => __( 'SSF PDF Catalog Generator', 'ssf-pdf-catalog-generator' ),
			'settings_path' => 'admin.php?page=ssf-pdf-catalog',
			'features'      => array( __( 'Multi-product catalogs and buyer packs', 'ssf-pdf-catalog-generator' ), __( 'Additional layouts and approved revision history', 'ssf-pdf-catalog-generator' ), __( 'Optional Google translation and reviewed AI drafts', 'ssf-pdf-catalog-generator' ) ),
			'pro_plugins'   => array( 'ssf-pdf-catalog-pro/ssf-pdf-catalog-pro.php', 'ssf-pdf-catalog-agency/ssf-pdf-catalog-agency.php' ),
			'plans'         => array(
				array(
					'label'       => __( 'Pro / 1 site', 'ssf-pdf-catalog-generator' ),
					'price'       => '49',
					'url'         => 'https://store.ssfllc.com/checkout/buy/1bf79391-98df-4303-a940-c4d6678928ad?enabled=2387431',
					'description' => __( 'One year of updates and support; manual renewal.', 'ssf-pdf-catalog-generator' ),
				),
				array(
					'label'       => __( 'Agency / 10 sites', 'ssf-pdf-catalog-generator' ),
					'price'       => '149',
					'url'         => 'https://store.ssfllc.com/checkout/buy/ba745a66-d5a4-4c13-a338-0c8eb67a7f48?enabled=2387432',
					'description' => __( 'Includes Pro plus the Agency add-on; one year of updates and support.', 'ssf-pdf-catalog-generator' ),
				),
			),
			'product_url'   => 'https://ssfllc.com/ssf-pdf-catalog-generator/',
			'note'          => __( 'Agency adds client branding profiles and separate provider settings. Optional translation/AI providers require your accounts, consent and separate provider fees.', 'ssf-pdf-catalog-generator' ),
			'checkout_note' => '',
		);
	}

	private static function allowed() {
		return current_user_can( 'manage_options' ) && ! is_network_admin() && ! is_user_admin();
	}

	public static function pro_active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return (bool) array_intersect( self::config()['pro_plugins'], $active );
	}

	public static function details_url() {
		return admin_url( 'admin.php?page=ssf-pdf-catalog-generator-pro-info' );
	}

	public static function menu() {
		self::$details_hook = add_submenu_page(
			'options.php',
			self::config()['name'],
			__( 'Pro features and pricing', 'ssf-pdf-catalog-generator' ),
			'manage_options',
			'ssf-pdf-catalog-generator-pro-info',
			array( __CLASS__, 'details' )
		);
	}

	public static function assets( $hook ) {
		if ( self::allowed() && self::$details_hook === $hook ) {
			wp_enqueue_style( 'ssfpcup', plugins_url( 'assets/ssf-upgrade-info.css', self::$file ), array(), SSFPC_VERSION );
		}
	}

	public static function action_links( $links ) {
		if ( self::allowed() && ! self::pro_active() ) {
			$links[] = '<a href="' . esc_url( self::details_url() ) . '">' . esc_html__( 'Pro features and pricing', 'ssf-pdf-catalog-generator' ) . '</a>';
		}
		return $links;
	}

	private static function plans( $expanded ) {
		echo '<div class="ssf-upgrade-plans' . ( $expanded ? ' ssf-upgrade-expanded' : '' ) . '">';
		foreach ( self::config()['plans'] as $plan ) {
			echo '<div class="ssf-upgrade-plan">';
			if ( $expanded ) {
				echo '<h2>' . esc_html( $plan['label'] ) . '</h2><p>' . esc_html( $plan['description'] ) . '</p>';
			}
			echo '<a class="button button-secondary" href="' . esc_url( $plan['url'] ) . '" target="_blank" rel="noopener noreferrer">';
			/* translators: 1: plan name and site allowance, 2: price in US dollars. */
			$label = self::config()['checkout_note'] ? __( 'Choose %1$s — US$%2$s', 'ssf-pdf-catalog-generator' ) : __( 'Buy %1$s — US$%2$s', 'ssf-pdf-catalog-generator' );
			echo esc_html( sprintf( $label, $plan['label'], $plan['price'] ) );
			echo '<span class="screen-reader-text"> ' . esc_html__( '(purchase on Lemon Squeezy; opens in a new tab)', 'ssf-pdf-catalog-generator' ) . '</span></a></div>';
		}
		echo '</div>';
	}

	public static function details() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Administrator access is required.', 'ssf-pdf-catalog-generator' ), '', array( 'response' => 403 ) );
		}
		$config = self::config();
		?>
		<div class="wrap ssf-upgrade-details">
			<h1><?php echo esc_html( $config['name'] ); ?> — <?php esc_html_e( 'Pro features and regular pricing', 'ssf-pdf-catalog-generator' ); ?></h1>
			<p><?php esc_html_e( 'The Free plugin remains fully usable. Pro is a separate optional add-on; install it alongside Free after purchase.', 'ssf-pdf-catalog-generator' ); ?></p>
			<?php if ( self::pro_active() ) : ?>
				<p><strong><?php esc_html_e( 'A Pro add-on is already active on this site.', 'ssf-pdf-catalog-generator' ); ?></strong></p>
			<?php endif; ?>
			<ul class="ul-disc">
			<?php
			foreach ( $config['features'] as $feature ) {
				echo '<li>' . esc_html( $feature ) . '</li>'; }
			?>
			</ul>
			<?php self::plans( true ); ?>
			<p><?php esc_html_e( 'One payment includes one year of updates and support. Renewal and Pro ZIP updates are manual, with no automatic renewal. Review the product-specific activation and continuation terms. Applicable taxes and final terms are shown before payment.', 'ssf-pdf-catalog-generator' ); ?></p>
			<p><?php echo esc_html( $config['note'] ); ?></p>
			<p><?php esc_html_e( 'Regular prices shown with this release, checked 22 November 2026. For current pricing, visit the product page or checkout. Opening a purchase link does not place an order.', 'ssf-pdf-catalog-generator' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $config['product_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full product guide and current terms (opens in a new tab)', 'ssf-pdf-catalog-generator' ); ?></a></p>
			<p><a href="<?php echo esc_url( admin_url( $config['settings_path'] ) ); ?>"><?php esc_html_e( 'Return to the Free plugin', 'ssf-pdf-catalog-generator' ); ?></a></p>
		</div>
		<?php
	}

}
