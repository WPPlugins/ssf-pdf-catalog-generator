<?php
namespace SSFPC;

defined( 'ABSPATH' ) || exit;

class Pdf {
	public static function labels( $lang ) {
		$all = array(
			'en' => array( 'Product catalog', 'Contents', 'Product', 'Video', 'Manual', 'Enquire about this product', 'Price snapshot; confirm current terms with the seller.' ),
			'es' => array( 'Catálogo de productos', 'Contenido', 'Producto', 'Vídeo', 'Manual', 'Consultar sobre este producto', 'Precio registrado; confirme las condiciones actuales con el vendedor.' ),
			'fr' => array( 'Catalogue de produits', 'Sommaire', 'Produit', 'Vidéo', 'Manuel', 'Demander des informations', 'Prix enregistré ; confirmez les conditions actuelles avec le vendeur.' ),
			'de' => array( 'Produktkatalog', 'Inhalt', 'Produkt', 'Video', 'Handbuch', 'Produkt anfragen', 'Preisstand; aktuelle Konditionen beim Verkäufer bestätigen.' ),
			'it' => array( 'Catalogo prodotti', 'Indice', 'Prodotto', 'Video', 'Manuale', 'Richiedi informazioni', 'Prezzo registrato; confermare le condizioni attuali con il venditore.' ),
			'pt' => array( 'Catálogo de produtos', 'Índice', 'Produto', 'Vídeo', 'Manual', 'Consultar sobre este produto', 'Preço registrado; confirme as condições atuais com o vendedor.' ),
			'ar' => array( 'كتالوج المنتجات', 'المحتويات', 'المنتج', 'فيديو', 'الدليل', 'استفسر عن هذا المنتج', 'السعر المسجل؛ يرجى تأكيد الشروط الحالية مع البائع.' ),
			'ur' => array( 'مصنوعات کا کیٹلاگ', 'فہرست', 'مصنوعہ', 'ویڈیو', 'دستورالعمل', 'اس مصنوعے کے بارے میں رابطہ کریں', 'درج شدہ قیمت؛ موجودہ شرائط کی تصدیق فروخت کنندہ سے کریں۔' ),
			'fa' => array( 'کاتالوگ محصولات', 'فهرست', 'محصول', 'ویدیو', 'راهنما', 'درباره این محصول بپرسید', 'قیمت ثبت‌شده؛ شرایط فعلی را با فروشنده تأیید کنید.' ),
			'he' => array( 'קטלוג מוצרים', 'תוכן עניינים', 'מוצר', 'וידאו', 'מדריך', 'בירור לגבי המוצר', 'מחיר מתועד; יש לאשר תנאים עדכניים עם המוכר.' ),
			'tr' => array( 'Ürün kataloğu', 'İçindekiler', 'Ürün', 'Video', 'Kılavuz', 'Bu ürün hakkında bilgi alın', 'Kayıtlı fiyat; güncel koşulları satıcıyla doğrulayın.' ),
			'id' => array( 'Katalog produk', 'Daftar isi', 'Produk', 'Video', 'Panduan', 'Tanyakan tentang produk ini', 'Harga tercatat; konfirmasikan ketentuan terbaru dengan penjual.' ),
		);
		return $all[ explode( '-', $lang )[0] ] ?? $all['en'];
	}
	public static function attachment( $id, $types = array( 'image/jpeg', 'image/png' ) ) {
		if ( ! $id || ! in_array( get_post_mime_type( $id ), $types, true ) ) {
			return '';
		}
		$attached = get_attached_file( $id );
		if ( ! is_string( $attached ) || $attached === '' ) {
			return '';
		}
		$path    = realpath( $attached );
		$uploads = realpath( wp_upload_dir()['basedir'] );
		if ( ! $path || ! $uploads || strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $uploads ) ) ) !== 0 || ! is_file( $path ) || filesize( $path ) > 12 * 1024 * 1024 ) {
			return '';
		}
		return $path;
	}
	/** Private per-render scratch files, removed after rendering; nothing executable is generated. */
	public static function renderer() {
		if ( ! file_exists( SSFPC_DIR . 'vendor/autoload.php' ) ) {
			throw new \RuntimeException( 'PDF dependencies are missing. Reinstall the complete plugin ZIP.' );
		}
		require_once SSFPC_DIR . 'vendor/autoload.php';
		$temp = trailingslashit( get_temp_dir() ) . 'ssfpc-' . wp_generate_password( 32, false, false );
		if ( ! wp_mkdir_p( $temp ) ) {
			throw new \RuntimeException( 'The PHP temporary directory is not writable.' );
		}
		file_put_contents( $temp . '/.htaccess', "Require all denied\n" );
		file_put_contents( $temp . '/index.html', '' );
		$font_defaults = ( new \Mpdf\Config\FontVariables() )->getDefaults();
		$fonts         = array_intersect_key( $font_defaults['fontdata'], array_flip( array( 'dejavusans', 'dejavusanscondensed', 'xbriyaz', 'taameydavidclm' ) ) );
		$config        = array(
			'tempDir'          => $temp,
			'mode'             => 'utf-8',
			'format'           => 'A4',
			'margin_left'      => 16,
			'margin_right'     => 16,
			'margin_top'       => 24,
			'margin_bottom'    => 22,
			'autoScriptToLang' => true,
			'autoLangToFont'   => true,
			'fontdata'         => $fonts,
			'default_font'     => 'dejavusans',
			'backupSubsFont'   => array( 'dejavusans', 'xbriyaz' ),
			'backupSIPFont'    => 'dejavusans',
		);
		$pdf           = new \Mpdf\Mpdf( $config );
		register_shutdown_function( array( self::class, 'cleanup' ), $temp );
		return $pdf;
	}
	public static function cleanup( $dir ) {
		// Only our generated random scratch directory under WordPress's chosen temporary root.
		$root = realpath( get_temp_dir() );
		$path = realpath( $dir );
		if ( ! $root || ! $path || dirname( $path ) !== $root || ! preg_match( '/^ssfpc-[A-Za-z0-9]{32}$/D', basename( $path ) ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$filesystem = new \WP_Filesystem_Direct( null );
		$filesystem->delete( $path, true );
	}
	/** Render one product datasheet. Combined documents are implemented by a separate add-on. */
	public static function generate( $snap, $brand ) {
		if ( count( $snap ) !== 1 ) {
			throw new \InvalidArgumentException( 'The datasheet renderer requires one product snapshot.' );
		}
		$brand = Core::clean_brand( $brand );
		$pdf   = self::renderer();
		$pdf->SetTitle( $brand['company'] . ' — Product catalog' );
		$pdf->SetAuthor( $brand['company'] );
		$color  = $brand['color'];
		$logo   = self::attachment( $brand['logo'] );
		$header = ( $logo ? '<img src="' . esc_attr( $logo ) . '" height="32" /> ' : '' ) . '<b>' . esc_html( $brand['company'] ) . '</b>';
		$pdf->SetHTMLHeader( '<div style="font-size:10px;color:' . $color . ';border-bottom:1px solid ' . $color . ';padding-bottom:7px">' . $header . '</div>' );
		$pdf->SetHTMLFooter( '<table dir="ltr" style="width:100%;font-size:9px;color:#536577;border-top:1px solid #d9e3e8"><tr><td style="border:0;width:85%;padding:5px 0">' . esc_html( $brand['footer'] ) . '</td><td style="border:0;text-align:right;padding:5px 0">{PAGENO} / {nbpg}</td></tr></table>' );
		$font   = 11;
		$css    = 'body{font-family:dejavusans;font-size:' . $font . 'pt;color:#162d40}h1{font-size:24pt;color:' . $color . '}h2{font-size:17pt;color:' . $color . '}p{line-height:1.5}table{border-collapse:collapse;width:100%;margin:10px 0}td{border-bottom:1px solid #d9e3e8;padding:8px;vertical-align:top}td.key{background:#eef5f7;width:40%;font-weight:bold}.muted{color:#536577;font-size:9pt}.chip{color:' . $color . ';font-size:11pt}a{color:' . $color . '}';
		$labels = self::labels( $snap[0]['data']['language'] );
		$pdf->WriteHTML( $css, \Mpdf\HTMLParserMode::HEADER_CSS );
		$s     = reset( $snap );
		{
			$d = $s['data'];
		$rtl   = in_array( explode( '-', $d['language'] )[0], array( 'ur', 'ar', 'fa', 'he' ), true );
			$pdf->SetDirectionality( $rtl ? 'rtl' : 'ltr' );
		$pdf->Bookmark( $d['name'] );
			$image = self::attachment( $d['image'] );
		$labels    = self::labels( $d['language'] );
		$date      = str_starts_with( $s['approved_at'], 'DRAFT' ) ? $s['approved_at'] : gmdate( 'd M Y, H:i \U\T\C', strtotime( $s['approved_at'] ) );
			$html  = '<div lang="' . esc_attr( $d['language'] ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"><div class="chip">' . esc_html( $d['category'] ) . '</div><h1>' . esc_html( $d['name'] ) . '</h1><p class="muted" dir="ltr">' . esc_html( $d['sku'] ) . ' · ' . esc_html( $date ) . '</p>';
		if ( $image ) {
			$html .= '<div style="text-align:center"><img src="' . esc_attr( $image ) . '" style="max-height:65mm;max-width:170mm" /></div>';
		}
			$html .= '<p>' . nl2br( esc_html( $d['description'] ) ) . '</p><table>';
		foreach ( $d['specs'] as $spec ) {
			$valueDir = preg_match( '/[\x{0590}-\x{08FF}]/u', $spec['value'] ) ? 'rtl' : 'ltr';
			$html    .= '<tr><td class="key">' . esc_html( $spec['label'] ) . '</td><td dir="' . $valueDir . '" style="text-align:' . ( $rtl ? 'right' : 'left' ) . '">' . esc_html( $spec['value'] ) . '</td></tr>';}
			$html .= '</table><div style="page-break-inside:avoid">';
		if ( $d['price'] !== '' ) {
			$html .= '<p dir="ltr"><b>' . esc_html( $d['price'] ) . '</b></p><p class="muted">' . esc_html( $labels[6] ) . ' ' . esc_html( substr( $s['approved_at'], 0, 10 ) ) . '</p>';
		}
			$manual = self::attachment( $d['manual'], array( 'application/pdf' ) );
		foreach ( array(
			$labels[2] => $d['url'],
			$labels[3] => $d['video'],
			$labels[4] => $manual ? wp_get_attachment_url( $d['manual'] ) : '',
		) as $label => $url ) {
			if ( $url ) {
				$html .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> <span dir="ltr">' . esc_html( $url ) . '</span></p>';
			}
		}
		if ( $brand['enquiry'] ) {
			$html .= '<p><a href="' . esc_url( add_query_arg( array( 'ssf_product' => $d['sku'] ?: $d['name'] ), $brand['enquiry'] ) ) . '">' . esc_html( $labels[5] ) . '</a></p>';
		} elseif ( $d['url'] ) {
			$html .= '<p>' . esc_html( $labels[2] ) . ' · ' . esc_html( $d['sku'] ?: $d['name'] ) . '</p>';
		}
		if ( $d['url'] ) {
			$html .= '<barcode code="' . esc_attr( $d['url'] ) . '" type="QR" size="0.8" error="M" />';
		}
			$html .= '</div></div>';
			$pdf->WriteHTML( $html, \Mpdf\HTMLParserMode::HTML_BODY );
			}
			return $pdf->Output( '', \Mpdf\Output\Destination::STRING_RETURN );
	}
}
