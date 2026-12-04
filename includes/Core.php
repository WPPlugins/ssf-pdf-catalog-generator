<?php
namespace SSFPC;

defined( 'ABSPATH' ) || exit;

class Core {
	public static function boot() {
		add_action(
			'init',
			static function () {
				register_post_type(
					'ssfpc_product',
					array(
						'label'    => 'Catalog records',
						'public'   => false,
						'show_ui'  => false,
						'supports' => array( 'title' ),
					)
				);
			}
		);
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( Admin::class, 'assets' ) );
		add_action( 'wp_ajax_ssfpc', array( self::class, 'ajax' ) );
		add_action( 'admin_post_ssfpc_download', array( self::class, 'public_download' ) );
		add_action( 'admin_post_nopriv_ssfpc_download', array( self::class, 'public_download' ) );
		add_shortcode( 'ssfpc_catalog', array( self::class, 'shortcode' ) );
		// Preserve embeds created before the WordPress.org submission.
		add_shortcode( 'ssf_pdf_catalog', array( self::class, 'shortcode' ) );
		add_action( 'admin_notices', array( self::class, 'compatibility_notice' ) );
	}
	public static function compatibility_notice() {
		if ( current_user_can( 'activate_plugins' ) && class_exists( Providers::class ) && ! class_exists( Extension::class ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Update SSF PDF Catalog Pro to 1.0.2 or later for compatibility with this Free version. Existing catalog records and settings are retained.', 'ssf-pdf-catalog-generator' ) . '</p></div>';
		}
	}
	/** Compatibility helpers identify separately installed implementations, never a licence. */
	public static function pro() {
		return class_exists( Extension::class ); }
	public static function agency() {
		return self::pro() && has_filter( 'ssfpc_profiles' ); }
	public static function text( $value, $max = 4000 ) {
		if ( ! is_scalar( $value ) && $value !== null ) {
			throw new \InvalidArgumentException( 'Expected a text value.' );
		}
		return mb_substr( sanitize_textarea_field( (string) $value ), 0, $max );
	}
	public static function integer( $value ) {
		if ( ! is_scalar( $value ) || ! preg_match( '/^[0-9]+$/D', (string) $value ) ) {
			throw new \InvalidArgumentException( 'Expected a non-negative integer.' );
		}
		return absint( $value );
	}
	public static function boolean( $value ) {
		if ( ! in_array( $value, array( true, false, 0, 1, '0', '1', '' ), true ) ) {
			throw new \InvalidArgumentException( 'Expected a true or false value.' );
		}
		return (bool) $value;
	}
	public static function object( $value ) {
		if ( ! is_array( $value ) ) {
			throw new \InvalidArgumentException( 'Expected an object or list.' );
		}
		return $value;
	}
	public static function url( $value ) {
		return esc_url_raw( self::text( $value, 2048 ), array( 'https', 'http' ) ); }
	public static function language( $value ) {
		$value = self::text( $value, 20 );
		if ( ! preg_match( '/^(en|es|fr|de|it|pt|ar|ur|fa|he|tr|id)(-[A-Za-z]{2,4})?$/D', $value ) ) {
			throw new \InvalidArgumentException( 'Choose one of the supported document languages.' );
		}
		return $value;
	}
	/** Sanitize decoded values before any extension hook. Extension handlers validate their own schema. */
	public static function request_data( $value, $depth = 0 ) {
		if ( $depth > 8 ) {
			throw new \InvalidArgumentException( 'Request nesting is too deep.' );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 1000 ) {
				throw new \InvalidArgumentException( 'Too many request fields.' );
			}
			$clean = array();
			foreach ( $value as $key => $item ) {
				if ( ! is_int( $key ) && ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $key ) ) ) {
					throw new \InvalidArgumentException( 'Invalid field name.' );
				}
				$clean[ $key ] = self::request_data( $item, $depth + 1 );
			}
			return $clean;
		}
		if ( is_string( $value ) ) {
			return sanitize_textarea_field( $value );
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || $value === null ) {
			return $value;
		}
		throw new \InvalidArgumentException( 'Unsupported request value.' );
	}
	public static function clean( $in ) {
		$in    = self::object( $in );
		$out   = array(
			'name'        => self::text( $in['name'] ?? '', 180 ),
			'sku'         => self::text( $in['sku'] ?? '', 100 ),
			'description' => self::text( $in['description'] ?? '', 16000 ),
			'category'    => self::text( $in['category'] ?? '', 120 ),
			'language'    => self::language( $in['language'] ?? 'en' ),
			'price'       => self::text( $in['price'] ?? '', 100 ),
			'image'       => self::integer( $in['image'] ?? 0 ),
			'manual'      => self::integer( $in['manual'] ?? 0 ),
			'video'       => self::url( $in['video'] ?? '' ),
			'url'         => self::url( $in['url'] ?? '' ),
			'specs'       => array(),
			'public'      => self::boolean( $in['public'] ?? false ),
		);
		$specs = self::object( $in['specs'] ?? array() );
		if ( count( $specs ) > 80 ) {
			throw new \InvalidArgumentException( 'Use at most 80 specifications per product.' );
		}
		foreach ( $specs as $spec ) {
			$spec  = self::object( $spec );
			$label = self::text( $spec['label'] ?? '', 160 );
			if ( $label !== '' ) {
				$out['specs'][] = array(
					'label' => $label,
					'value' => self::text( $spec['value'] ?? '', 600 ),
				);
			}
		}
		if ( ! $out['name'] ) {
			throw new \InvalidArgumentException( 'A product name is required.' );
		}
		return $out;
	}
	public static function hash( $data ) {
		unset( $data['public'] );
		return hash( 'sha256', wp_json_encode( $data ) ); }
	public static function meta( $id, $key ) {
		$v = get_post_meta( $id, $key, true );
		if ( ! is_array( $v ) ) {
			return array();
		}if ( $key === '_ssfpc_approved' ) {
			return array_filter( $v, static fn( $a )=>is_array( $a ) && isset( $a['data'], $a['source_hash'] ) );
		}if ( $key === '_ssfpc_history' ) {
			return array_values( array_filter( $v, static fn( $a )=>is_array( $a ) && isset( $a['snapshot'] ) ) );
		}return $v; }
	public static function record( $id ) {
		if ( get_post_type( $id ) !== 'ssfpc_product' || get_post_status( $id ) !== 'private' ) {
			throw new \InvalidArgumentException( 'Catalog record not found.' );
		}
		$data     = self::meta( $id, '_ssfpc_data' );
		$approved = self::meta( $id, '_ssfpc_approved' );
		$warnings = array();
		if ( empty( $data['sku'] ) ) {
			$warnings[] = 'SKU/model is missing';
		}
		if ( empty( $data['specs'] ) ) {
			$warnings[] = 'Specifications are missing';
		}
		if ( empty( $data['image'] ) ) {
			$warnings[] = 'Product image is missing';
		}
		if ( empty( $data['description'] ) ) {
			$warnings[] = 'Description is missing';
		}
		$stale = array();
		foreach ( $approved as $lang => $a ) {
			if ( ( $a['source_hash'] ?? '' ) !== self::hash( $data ) ) {
				$stale[] = $lang;
			}
		}
		return apply_filters(
			'ssfpc_record',
			array(
				'id'          => (int) $id,
				'data'        => $data,
				'approved'    => $approved,
				'drafts'      => self::meta( $id, '_ssfpc_drafts' ),
				'warnings'    => $warnings,

				'stale'       => $stale,

				'source_hash' => self::hash( $data ),
			),
			$id
		);
	}
	public static function save( $in ) {
		$in = self::object( $in );
		$id = self::integer( $in['id'] ?? 0 );
		if ( $id ) {
			self::record( $id );
		}
		$data = self::clean( $in['data'] ?? array() );
		if ( $id ) {
			$id = wp_update_post(
				wp_slash(
					array(
						'ID'         => $id,
						'post_title' => $data['name'],
					)
				),
				true
			);
		} else {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => 'ssfpc_product',
						'post_status' => 'private',
						'post_title'  => $data['name'],
						'post_author' => get_current_user_id(),
					)
				),
				true
			);
		}
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( 'Could not save the catalog record.' );
		}
		update_post_meta( $id, '_ssfpc_data', wp_slash( $data ) );
		return self::record( $id );
	}
	public static function draft( $id, $lang, $map, $hash = '' ) {
		$map  = self::object( $map );
		$r    = self::record( $id );
		$lang = self::language( $lang );
		if ( $hash !== '' && ! hash_equals( self::hash( $r['data'] ), $hash ) ) {
			throw new \RuntimeException( 'The source changed. Reload and review the current product before saving a draft.' );
		}
		$src   = self::map( $r['data'] );
		$clean = array();
		foreach ( $src as $k => $v ) {
			$clean[ $k ] = self::text( $map[ $k ] ?? $v, $k === 'description' ? 16000 : 600 );
		}
		$drafts          = $r['drafts'];
		$drafts[ $lang ] = array(
			'map'         => $clean,
			'source_hash' => $hash ?: self::hash( $r['data'] ),
			'created'     => gmdate( 'c' ),
		);
		update_post_meta( $id, '_ssfpc_drafts', wp_slash( $drafts ) );
		return self::record( $id );
	}
	public static function map( $data ) {
		$map = array(
			'name'        => $data['name'],
			'description' => $data['description'],
			'category'    => $data['category'],
		);
		foreach ( $data['specs'] as $i => $s ) {
			$map[ 'spec_' . $i ] = $s['label'];
		}
		return $map;
	}
	public static function approve( $id, $lang ) {
		$r     = self::record( $id );
		$lang  = self::language( $lang );
		$data  = $r['data'];
		$draft = $r['drafts'][ $lang ] ?? null;
		if ( $lang !== $data['language'] && ! $draft ) {
			throw new \RuntimeException( 'Save or generate a translation draft first.' );
		}
		if ( $draft && $draft['source_hash'] !== self::hash( $data ) ) {
			throw new \RuntimeException( 'The source changed. Regenerate or review and save this draft before approving.' );
		}
		if ( $draft ) {
			$data['name']        = $draft['map']['name'];
			$data['description'] = $draft['map']['description'];
			$data['category']    = $draft['map']['category'] ?? $data['category'];
			foreach ( $data['specs'] as $i => &$s ) {
				$s['label'] = $draft['map'][ 'spec_' . $i ] ?? $s['label'];
			}unset( $s );
		}
		$data['language'] = $lang;
		$a                = array(
			'data'        => $data,
			'source_hash' => self::hash( $r['data'] ),
			'approved_at' => gmdate( 'c' ),
			'approved_by' => get_current_user_id(),
		);
		$approved         = $r['approved'];
		$old              = $approved[ $lang ] ?? null;
		do_action( 'ssfpc_before_approve', $id, $lang, $old );
		$approved[ $lang ] = $a;
		update_post_meta( $id, '_ssfpc_approved', wp_slash( $approved ) );
		return self::record( $id );
	}
	public static function snapshot( $id, $lang, $preview = false ) {
		$r    = self::record( $id );
		$lang = self::language( $lang );
		if ( ! $preview && isset( $r['approved'][ $lang ] ) ) {
			return $r['approved'][ $lang ];
		}
		if ( ! $preview ) {
			throw new \RuntimeException( 'Approve the selected language edition for this product first.' );
		}
		$d     = $r['data'];
		$draft = $r['drafts'][ $lang ]['map'] ?? null;
		if ( $lang !== $d['language'] && ! $draft ) {
			throw new \RuntimeException( 'No translation draft exists for this language.' );
		}
		if ( $draft ) {
			$d['name']        = $draft['name'];
			$d['description'] = $draft['description'];
			$d['category']    = $draft['category'] ?? $d['category'];
			foreach ( $d['specs'] as $i => &$s ) {
				$s['label'] = $draft[ 'spec_' . $i ] ?? $s['label'];
			}unset( $s );}
		$d['language'] = $lang;
		return array(
			'data'        => $d,
			'source_hash' => self::hash( $r['data'] ),
			'approved_at' => 'DRAFT — review before use',
		);
	}
	public static function settings() {
		$settings = wp_parse_args(
			(array) get_option( 'ssfpc_settings', array() ),
			array(
				'company'  => get_bloginfo( 'name' ),
				'color'    => '#166577',
				'logo'     => 0,
				'footer'   => '',
				'enquiry'  => '',
				'template' => 'classic',
			)
		);
		return self::clean_brand( $settings );
	}
	public static function clean_brand( $in ) {
		$in       = self::object( $in );
		$layouts  = apply_filters( 'ssfpc_layouts', array( 'classic' ) );
		$template = self::text( $in['template'] ?? 'classic', 30 );
		return array(
			'company'  => self::text( $in['company'] ?? '', 120 ),
			'color'    => sanitize_hex_color( self::text( $in['color'] ?? '', 10 ) ) ?: '#166577',
			'logo'     => self::integer( $in['logo'] ?? 0 ),
			'footer'   => self::text( $in['footer'] ?? '', 500 ),
			'enquiry'  => self::url( $in['enquiry'] ?? '' ),
			'template' => in_array( $template, $layouts, true ) ? $template : 'classic',
		);
	}
	public static function all() {
		return array_map(
			array( self::class, 'record' ),
			get_posts(
				array(
					'post_type'   => 'ssfpc_product',
					'post_status' => 'private',
					'numberposts' => 1000,
					'fields'      => 'ids',
					'orderby'     => 'title',
					'order'       => 'ASC',
				)
			)
		);
	}
	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Administrator access required.' ), 403 );
		}
		$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ssfpc' ) ) {
			wp_send_json_error( array( 'message' => 'Refresh the page and try again.' ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate raw byte length before parsing. JSON is unslashed below and every decoded value is sanitized by request_data before use.
		if ( ! isset( $_POST['payload'] ) || ! is_string( $_POST['payload'] ) || strlen( $_POST['payload'] ) > 2 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => 'Request is too large or invalid.' ), 400 );
		}
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decode structured JSON; request_data sanitizes every scalar before dispatch or hooks.
		$in = json_decode( wp_unslash( $_POST['payload'] ), true, 16 );
		if ( ! is_array( $in ) ) {
			wp_send_json_error( array( 'message' => 'Invalid JSON request.' ), 400 );
		}
		$op = isset( $_POST['op'] ) && is_string( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		try {
			wp_send_json_success( self::dispatch( $op, $in ) );} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );}
	}
	public static function dispatch( $op, $in ) {
		$op        = sanitize_key( self::text( $op, 80 ) );
		$in        = self::request_data( self::object( $in ) );
		$extension = apply_filters( 'ssfpc_operation', null, $op, $in );
		if ( $extension !== null ) {
			return $extension;
		}
		switch ( $op ) {
			case 'state':
				return apply_filters(
					'ssfpc_state',
					array(
						'records'  => self::all(),
						'settings' => self::settings(),
					)
				);
			case 'save':
				return self::save( $in );
			case 'draft':
				return self::draft( self::integer( $in['id'] ?? 0 ), $in['language'] ?? 'en', self::object( $in['map'] ?? array() ), self::text( $in['source_hash'] ?? '', 64 ) );
			case 'approve':
				return self::approve( self::integer( $in['id'] ?? 0 ), $in['language'] ?? 'en' );
			case 'settings':
				$settings = self::clean_brand( $in );
				update_option( 'ssfpc_settings', $settings, false );
				return $settings;
			case 'pdf':
				$ids = self::object( $in['ids'] ?? array() );
				if ( count( $ids ) !== 1 ) {
					throw new \InvalidArgumentException( 'Select one product for its datasheet.' );
				}
				$snapshot = self::snapshot( self::integer( reset( $ids ) ), $in['language'] ?? 'en', self::boolean( $in['preview'] ?? false ) );
				$bytes    = Pdf::generate( array( $snapshot ), self::settings() );
				return array(
					'data' => base64_encode( $bytes ),
					'mime' => 'application/pdf',
					'name' => 'ssf-datasheet-' . gmdate( 'Ymd-His' ) . '.pdf',
				);
			case 'woo_search':
				if ( ! function_exists( 'wc_get_products' ) ) {
					throw new \RuntimeException( 'WooCommerce is not active. Standalone records work without it.' );
				}
				$posts = get_posts(
					array(
						'post_type'   => array( 'product', 'product_variation' ),
						'post_status' => 'publish',
						's'           => self::text( $in['search'] ?? '', 100 ),
						'numberposts' => 50,
					)
				);
				$found = array();
				foreach ( $posts as $post ) {
					$product = wc_get_product( $post->ID );
					if ( $product && self::woo_public( $product ) ) {
						$found[] = array(
							'id'   => $post->ID,
							'name' => $post->post_title,
						);
					}
				}return $found;
			case 'woo_import':
				return self::woo_import( self::integer( $in['id'] ?? 0 ) );
			default:
				throw new \InvalidArgumentException( 'Unknown or unavailable workflow.' );
		}
	}
	public static function woo_public( $product ) {
		if ( $product->get_status() !== 'publish' ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent || $parent->get_status() !== 'publish' || get_post_field( 'post_password', $parent->get_id() ) !== '' ) {
				return false;
			}
		}
		return get_post_field( 'post_password', $product->get_id() ) === '';
	}
	public static function woo_import( $id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			throw new \RuntimeException( 'WooCommerce is not active.' );
		}
		$p = wc_get_product( $id );
		if ( ! $p || ! self::woo_public( $p ) ) {
			throw new \RuntimeException( 'Select a published WooCommerce product or variation.' );
		}
		if ( $p->is_type( 'variable' ) ) {
			throw new \RuntimeException( 'Choose the exact variation (for example 2WD or 4WD) instead of its variable parent.' );
		}
		$spec = array();
		foreach ( $p->get_attributes() as $k => $a ) {
			$v      = is_object( $a ) ? implode( ', ', $a->is_taxonomy() ? wc_get_product_terms( $id, $a->get_name(), array( 'fields' => 'names' ) ) : $a->get_options() ) : $a;
			$spec[] = array(
				'label' => wc_attribute_label( $k ),
				'value' => $v,
			);}
		foreach ( array(
			'weight' => 'Weight (' . get_option( 'woocommerce_weight_unit' ) . ')',
			'length' => 'Length (' . get_option( 'woocommerce_dimension_unit' ) . ')',
			'width'  => 'Width (' . get_option( 'woocommerce_dimension_unit' ) . ')',
			'height' => 'Height (' . get_option( 'woocommerce_dimension_unit' ) . ')',
		) as $key => $label ) {
			$v = $p->{'get_' . $key}();
			if ( $v !== '' ) {
				$spec[] = array(
					'label' => $label,
					'value' => $v,
				);
			}
		}
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded exact-source lookup prevents duplicate imports; only one ID is fetched.
		$existing = get_posts(
			array(
				'post_type'   => 'ssfpc_product',
				'post_status' => 'private',
				'meta_key'    => '_ssfpc_woo_id',
				'meta_value'  => $id,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		$r        = self::save(
			array(
				'id'   => $existing[0] ?? 0,
				'data' => array(
					'name'        => $p->get_name(),
					'sku'         => $p->get_sku(),
					'description' => wp_strip_all_tags( $p->get_description() ?: $p->get_short_description() ),
					'image'       => absint( $p->get_image_id() ),
					'specs'       => $spec,
					'price'       => $p->get_price() !== '' ? get_woocommerce_currency() . ' ' . $p->get_price() : '',
					'url'         => $p->get_permalink(),
					'category'    => wp_strip_all_tags( wc_get_product_category_list( $p->get_parent_id() ?: $id, ', ' ) ),
				),
			)
		);
		update_post_meta( $r['id'], '_ssfpc_woo_id', $id );
		return $r;
	}
	public static function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'id'       => 0,
				'language' => 'en',
				'label'    => 'Download product PDF',
			),
			$atts
		);
		try {
			$r = self::record( absint( $a['id'] ) );
			if ( empty( $r['data']['public'] ) || empty( $r['approved'][ self::language( $a['language'] ) ] ) ) {
				return '';
			}
		} catch ( \Throwable $e ) {
			return '';}
		$url = add_query_arg(
			array(
				'action' => 'ssfpc_download',
				'id'     => $r['id'],
				'lang'   => self::language( $a['language'] ),
			),
			admin_url( 'admin-post.php' )
		);
		return '<a class="ssfpc-download" rel="nofollow" href="' . esc_url( $url ) . '">' . esc_html( $a['label'] ) . '</a>';
	}
	public static function public_download() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only download: only explicitly public records with approved snapshots are served.
		try {
			$raw_id = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '0';
			$r      = self::record( self::integer( $raw_id ) );
			if ( empty( $r['data']['public'] ) ) {
				throw new \RuntimeException( 'This PDF is not public.' );
			}
			$raw_lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : 'en';
			if ( isset( $_GET['lang'] ) && ! is_string( $_GET['lang'] ) ) {
				throw new \InvalidArgumentException( 'Invalid language.' );
			}
			$lang   = self::language( $raw_lang );
			$snap   = self::snapshot( $r['id'], $lang );
			$brand  = self::settings();
			$key    = 'ssfpc_pdfb64_' . hash( 'sha256', wp_json_encode( array( $snap, $brand, SSFPC_VERSION ) ) );
			$cached = get_transient( $key );
			$bytes  = is_string( $cached ) ? base64_decode( $cached, true ) : false;
			if ( ! $bytes ) {
				$bytes = Pdf::generate( array( $snap ), $brand );
				if ( strlen( $bytes ) < 2 * 1024 * 1024 ) {
					set_transient( $key, base64_encode( $bytes ), HOUR_IN_SECONDS );
				}
			}
			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="product-' . (int) $r['id'] . '-' . $lang . '.pdf"' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Server-generated binary PDF; HTML escaping corrupts the document. All template fields are escaped before rendering.
			echo $bytes;
			exit;
		} catch ( \Throwable $e ) {
			wp_die( esc_html( 'PDF unavailable. Please contact the website owner.' ), 'PDF unavailable', array( 'response' => 404 ) );}
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
}
