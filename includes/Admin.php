<?php
namespace SSFPC;

defined( 'ABSPATH' ) || exit;
class Admin {
	public static function menu() {
		add_menu_page( 'SSF PDF Catalog', 'SSF PDF Catalog', 'manage_options', 'ssf-pdf-catalog', array( self::class, 'page' ), 'dashicons-media-document', 58 );}
	public static function assets( $hook ) {
		if ( $hook !== 'toplevel_page_ssf-pdf-catalog' ) {
			return;
		}
		$assets = apply_filters( 'ssfpc_admin_assets', null );
		if ( is_callable( $assets ) ) {
			call_user_func( $assets, $hook );
			return;}
		wp_enqueue_media();
		wp_enqueue_style( 'ssfpc', SSFPC_URL . 'assets/admin.css', array(), SSFPC_VERSION );
		wp_enqueue_script( 'ssfpc', SSFPC_URL . 'assets/admin.js', array(), SSFPC_VERSION, true );
		wp_localize_script(
			'ssfpc',
			'SSFPC',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ssfpc' ),
			)
		);}
	public static function page() {
		$renderer = apply_filters( 'ssfpc_admin_renderer', null );
		if ( is_callable( $renderer ) ) {
			call_user_func( $renderer );
			return;}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
<div class="wrap">
<hr class="wp-header-end"/>
<div id="ssfpc">
	<header class="pc-hero">
	<div>
	<div class="pc-eyebrow">
	SMART SOLUTIONS FRAMEWORK
	</div>
	<h1>
	SSF PDF Catalog Generator
	</h1>
	<p>
	Branded product datasheets
	</p>
	<span>
	Create. Review. Approve. Share.
	</span>
	</div>
	<div class="pc-plan" id="pc-plan">
	FREE
	</div>
	</header>
	<nav aria-label="Catalog workspace" class="pc-tabs">
	<button class="active" data-tab="library">
	Product library
	</button>
	<button data-tab="editor">
	Product editor
	</button>
	<button data-tab="review">
	Translations &amp; review
	</button>
	<button data-tab="export">
	PDF studio
	</button>
	<button data-tab="branding">
	Branding
	</button>
	<button data-tab="guide">
	Guide &amp; plans
	</button>
	</nav>
	<div aria-live="polite" id="pc-notice" role="status"></div>
	<section data-panel="library">
	<div class="pc-section-title">
	<div>
	<h2>
		Your product library
	</h2>
	<p>
		Select exact models, review their status, then create your PDFs.
	</p>
	</div>
	<button class="pc-primary" id="pc-new">
	+ Add product
	</button>
	</div>
	<div class="pc-tools">
	<input aria-label="Search records" id="pc-search" placeholder="Search product name or SKU"/>
	<select aria-label="Filter category" id="pc-category">
	<option value="">
		All categories
	</option>
	</select>
	<button id="pc-select-all">
	Select visible
	</button>
	<button id="pc-clear-selection">
	Clear selection
	</button>
	<span id="pc-count">
	</span>
	</div>
	<div id="pc-library">
	</div>
	<details class="pc-card">
	<summary>
	Import from WooCommerce
	</summary>
	<p>
	Select an exact simple product or variation. Re-import updates its existing catalog record and flags older approved editions.
	</p>
	<input aria-label="WooCommerce search" id="pc-woo-query" placeholder="Product name"/>
	<button id="pc-woo-search">
	Find products
	</button>
	<div id="pc-woo-results">
	</div>
	</details>
	</section>
	<section data-panel="editor" hidden="">
	<div class="pc-section-title">
	<div>
	<h2>
		Product details
	</h2>
	<p>
		Keep product facts and specification values together. Save before reviewing language editions.
	</p>
	</div>
	<span id="pc-edit-status">
	New record
	</span>
	</div>
	<form class="pc-card" id="pc-editor">
	<input name="id" type="hidden"/>
	<div class="pc-grid">
	<label>
		Product name
		<input maxlength="180" name="name" required=""/>
	</label>
	<label>
		SKU / model
		<input maxlength="100" name="sku"/>
	</label>
	<label>
		Category
		<input name="category"/>
	</label>
	<label>
		Source language
		<select class="pc-languages" name="language">
		</select>
	</label>
	</div>
	<label>
	Description
	<textarea name="description" rows="5"></textarea>
	</label>
	<label>
	Specifications — one Label | Value per line
	<textarea name="specs" placeholder="Power | 12 W
Material | Aluminium" rows="7"></textarea>
	</label>
	<div class="pc-grid">
	<label>
		Price (optional; include currency)
		<input name="price" placeholder="USD 29.00"/>
	</label>
	<label>
		Product website URL
		<input name="url" type="url"/>
	</label>
	<label>
		Video URL
		<input name="video" type="url"/>
	</label>
	<label>
		Product image ID
		<div class="pc-inline">
		<input min="0" name="image" type="number"/>
		<button data-form="pc-editor" data-media="image" type="button">
		Choose image
		</button>
		</div>
	</label>
	<label>
		PDF manual attachment ID
		<div class="pc-inline">
		<input min="0" name="manual" type="number"/>
		<button data-form="pc-editor" data-media="manual" type="button">
		Choose manual
		</button>
		</div>
	</label>
	</div>
	<label class="pc-check">
	<input name="public" type="checkbox"/>
	Allow public download of approved editions
	</label>
	<p class="pc-help">
	Public downloads use the last approved snapshot. Saving changes does not replace it.
	</p>
	<button class="pc-primary" type="submit">
	Save product
	</button>
	<button id="pc-go-review" type="button">
	Review translations
	</button>
	<div class="pc-help" id="pc-shortcode">
	</div>
	</form>
	</section>
	<section data-panel="review" hidden="">
	<div class="pc-section-title">
	<div>
	<h2>
		Translate, compare and approve
	</h2>
	<p>
		Enter a manual language edition and check it against the source before approval.
	</p>
	</div>
	</div>
	<div class="pc-card">
	<div class="pc-grid">
	<label>
		Product
		<select class="pc-products" id="pc-review-product">
		</select>
	</label>
	<label>
		Target language
		<select class="pc-languages" id="pc-review-language">
		</select>
	</label>
	</div>
	<div class="pc-review-grid">
	<div>
		<h3>
		Source
		</h3>
		<div id="pc-source">
		</div>
	</div>
	<div>
		<h3>
		Editable draft
		</h3>
		<div id="pc-draft">
		</div>
	</div>
	</div>
	<div class="pc-tools">
	<button id="pc-save-draft">
		Save reviewed draft
	</button>
	<button id="pc-preview-draft">
		Preview draft PDF
	</button>
	<button class="pc-primary" id="pc-approve">
		Approve this edition
	</button>
	</div>
	<div id="pc-review-status">
	</div>
	</div>
	</section>
	<section data-panel="export" hidden="">
	<div class="pc-section-title">
	<div>
	<h2>
		PDF studio
	</h2>
	<p>
		Create a single-product datasheet from a reviewed edition.
	</p>
	</div>
	</div>
	<div class="pc-card">
	<p id="pc-selection">
	</p>
	<div class="pc-grid">
	<label>
		Edition language
		<select class="pc-languages" id="pc-export-language">
		</select>
	</label>
	</div>
	<div class="pc-tools">
	<button class="pc-primary" id="pc-preview">
		Preview approved PDF
	</button>
	<button id="pc-download">
		Download PDF
	</button>
	</div>
	<p class="pc-help">
	Select one product, choose its approved language edition, then preview or download the PDF.
	</p>
	<iframe hidden="" id="pc-preview-frame" title="Generated PDF preview">
	</iframe>
	</div>
	</section>
	<section data-panel="branding" hidden="">
	<div class="pc-section-title">
	<div>
	<h2>
		Your document identity
	</h2>
	<p>
		Your logo and colors. No SSF watermark.
	</p>
	</div>
	</div>
	<form class="pc-card" id="pc-brand">
	<div class="pc-grid">
	<label>
		Company name
		<input name="company" required=""/>
	</label>
	<label>
		Accent color
		<input name="color" type="color"/>
	</label>
	<label>
		Logo attachment ID
		<div class="pc-inline">
		<input min="0" name="logo" type="number"/>
		<button data-form="pc-brand" data-media="logo" type="button">
		Choose logo
		</button>
		</div>
	</label>
	</div>
	<label>
	Footer
	<textarea name="footer" rows="2"></textarea>
	</label>
	<label>
	Enquiry page URL
	<input name="enquiry" placeholder="https://example.com/contact/" type="url"/>
	</label>
	<p class="pc-help">
	The PDF enquiry link passes the SKU in ssf_product. Use this with your SSF enquiry page or another compatible form.
	</p>
	<button class="pc-primary" type="submit">
	Save branding
	</button>
	</form>
	</section>
	<section data-panel="guide" hidden="">
	<div class="pc-card">
	<h2>
	From product facts to a reviewed PDF
	</h2>
	<ol>
	<li>
		Add a standalone product or import an exact published WooCommerce simple product or variation.
	</li>
	<li>
		Choose your logo, colors and enquiry destination in Branding.
	</li>
	<li>
		Review the source edition, or enter a manual translation side by side.
	</li>
	<li>
		Preview the draft, then approve the edition after checking its facts.
	</li>
	<li>
		Select the product in the library and download its approved datasheet.
	</li>
	</ol>
	<p>
	When source data changes, approved snapshots stay available and are marked for review. Approve a reviewed replacement when ready. Public downloads are off by default.
	</p>
	<p>
	English, Spanish, French, German, Italian, Portuguese, Arabic, Urdu, Persian, Hebrew, Turkish and Indonesian document labels are supported. Specifications retain their source values.
	</p>
	<h3>
	Optional separate add-ons
	</h3>
	<p>
	Pro adds combined catalogs, cover and contents, layouts, buyer packs, CSV import, revision history and optional provider-assisted drafts. Agency adds client profiles. These implementations are supplied in separate plugins.
	</p>
	<p>
	<a href="https://ssfllc.com/ssf-pdf-catalog-generator/#pricing" rel="noopener noreferrer" target="_blank">
		Compare add-ons
	</a>
	·
	<a href="https://ssfllc.com/support/" rel="noopener noreferrer" target="_blank">
		Support and setup help
	</a>
	</p>
	<p>
	No SSF account, watermark, external renderer or PDF usage quota is required. PHP mbstring and GD and writable temporary storage are required. Product records and settings remain in the database when deactivated or deleted.
	</p>
	</div>
	</section>
</div>
</div>
		<?php
	}
}
