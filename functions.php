<?php
/**
 * 3ducation theme functions.
 *
 * Block theme: most setup is data-driven (theme.json, templates, parts).
 * This file wires up theme supports, asset enqueuing, pattern categories,
 * and WooCommerce integration.
 *
 * @package 3ducation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'THREEDUCATION_VERSION' ) ) {
	define( 'THREEDUCATION_VERSION', '0.18.72' );
}

/**
 * Leeg bij elke nieuwe themaversie automatisch de WordPress-cache en
 * WP Super Cache, zodat een FTP-upload nooit oude gecachete HTML combineert
 * met de nieuwe custom.css.
 */
function threeducation_flush_caches_on_version_change() {
	if ( wp_installing() ) {
		return;
	}
	$stored = get_option( 'threeducation_deployed_version', '' );
	if ( THREEDUCATION_VERSION === $stored ) {
		return;
	}
	update_option( 'threeducation_deployed_version', THREEDUCATION_VERSION, true );

	if ( function_exists( 'wp_clean_themes_cache' ) ) {
		wp_clean_themes_cache();
	}
	wp_cache_flush();

	// WP Super Cache: verwijder alle statische HTML-cachebestanden.
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
}
add_action( 'init', 'threeducation_flush_caches_on_version_change', 20 );

/**
 * Theme setup.
 */
function threeducation_setup() {
	// Core block-theme / general supports.
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/custom.css' );

	// Make theme available for translation.
	load_theme_textdomain( '3ducation', get_template_directory() . '/languages' );
}
add_action( 'after_setup_theme', 'threeducation_setup' );

/**
 * Declare WooCommerce support and product gallery features.
 */
function threeducation_woocommerce_setup() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
}
add_action( 'after_setup_theme', 'threeducation_woocommerce_setup' );

/**
 * Enqueue front-end styles.
 *
 * theme.json drives the design system; custom.css holds only the
 * supplementary rules that theme.json can't express.
 */
/**
 * URL van een bestand in assets/, met de themaversie in het PAD:
 * /assets/v0.18.33/custom.css (assets/.htaccess herschrijft dat naar
 * assets/custom.css). De hostingcache van EasyHost negeert de querystring
 * en bewaart statische bestanden 30 dagen; alleen een nieuw pad omzeilt hem.
 */
function threeducation_asset_url( $file ) {
	return get_template_directory_uri() . '/assets/v' . THREEDUCATION_VERSION . '/' . ltrim( $file, '/' );
}

function threducation_enqueue_assets() {
	wp_enqueue_style(
		'threeducation-custom',
		threeducation_asset_url( 'custom.css' ),
		array(),
		THREEDUCATION_VERSION
	);

	// Only ship the notice script when a notice is actually live.
	$notice = threeducation_notice_settings();
	if ( ! empty( $notice['active'] ) ) {
		wp_enqueue_script(
			'threeducation-notice',
			threeducation_asset_url( 'notice.js' ),
			array(),
			THREEDUCATION_VERSION,
			true
		);
	}

	// Same for the pop-up: no script unless there is a live pop-up.
	$popup = threeducation_popup_settings();
	if ( ! empty( $popup['active'] ) ) {
		wp_enqueue_script(
			'threeducation-popup',
			threeducation_asset_url( 'popup.js' ),
			array(),
			THREEDUCATION_VERSION,
			true
		);
	}

	// Winkelwagen + afrekenen: rij "Je bespaart € …" onder de totalen.
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
		wp_enqueue_script(
			'threeducation-cart-savings',
			threeducation_asset_url( 'cart-savings.js' ),
			array( 'wp-data', 'wc-blocks-data-store', 'wc-price-format' ),
			THREEDUCATION_VERSION,
			true
		);
		wp_add_inline_script(
			'threeducation-cart-savings',
			'window.threeducationCartSavings = ' . wp_json_encode( array( 'label' => __( 'Je bespaart', '3ducation' ) ) ) . ';',
			'before'
		);
	}

	// Cookiebanner + het vrijgeven van geblokkeerde tracking-scripts.
	$cookies = threeducation_cookies_settings();
	if ( ! empty( $cookies['active'] ) ) {
		wp_enqueue_script(
			'threeducation-cookies',
			threeducation_asset_url( 'cookies.js' ),
			array(),
			THREEDUCATION_VERSION,
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'threducation_enqueue_assets' );

/**
 * Site notice: settings, banner output, and admin screen.
 *
 * A dismissible announcement bar at the very top of every page, for special
 * opening or closing days. Fully editable from the WordPress admin under
 * Settings -> Site melding (no code required).
 */

/** Default option values. */
function threeducation_notice_defaults() {
	return array(
		'enabled'    => 0,
		'message'    => '',
		'cta_label'  => '',
		'cta_url'    => '',
		'start_date' => '',
		'end_date'   => '',
	);
}

/**
 * Resolved notice settings: stored options merged with defaults, plus a
 * computed 'active' flag (respects the on/off toggle and the optional date
 * window) and an 'id' that changes whenever the content changes, so edits
 * re-show the bar to visitors who dismissed a previous version.
 */
function threeducation_notice_settings() {
	$o     = wp_parse_args( (array) get_option( 'threeducation_notice', array() ), threeducation_notice_defaults() );
	$today = current_time( 'Y-m-d' );

	$active = ! empty( $o['enabled'] ) && '' !== trim( (string) $o['message'] );
	if ( $active && $o['start_date'] && $today < $o['start_date'] ) {
		$active = false;
	}
	if ( $active && $o['end_date'] && $today > $o['end_date'] ) {
		$active = false;
	}

	$o['active'] = $active;
	$o['id']     = substr( md5( $o['message'] . '|' . $o['cta_label'] . '|' . $o['cta_url'] . '|' . $o['start_date'] . '|' . $o['end_date'] ), 0, 10 );

	return $o;
}

/**
 * Output the announcement bar at the very top of the document body.
 *
 * The inline script hides the bar before paint for visitors who already
 * dismissed this exact notice; assets/notice.js wires the close button.
 */
function threeducation_render_notice_bar() {
	$n = threeducation_notice_settings();
	if ( empty( $n['active'] ) ) {
		return;
	}

	$has_cta = '' !== $n['cta_label'] && '' !== $n['cta_url'];
	?>
	<div id="site-notice" class="site-notice-bar" data-notice-id="<?php echo esc_attr( $n['id'] ); ?>" role="region" aria-label="<?php echo esc_attr__( 'Aankondiging', '3ducation' ); ?>">
		<div class="site-notice-bar__inner">
			<p class="site-notice-bar__text"><?php echo esc_html( $n['message'] ); ?></p>
			<?php if ( $has_cta ) : ?>
				<a class="site-notice-bar__cta" href="<?php echo esc_url( $n['cta_url'] ); ?>"><?php echo esc_html( $n['cta_label'] ); ?> &rarr;</a>
			<?php endif; ?>
			<button type="button" class="site-notice-bar__close" data-notice-close aria-label="<?php echo esc_attr__( 'Melding sluiten', '3ducation' ); ?>">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
			</button>
		</div>
	</div>
	<script>
	( function () {
		var b = document.getElementById( 'site-notice' );
		if ( ! b ) {
			return;
		}
		var show = true;
		try {
			show = window.localStorage.getItem( '3ducation:notice-dismissed' ) !== b.getAttribute( 'data-notice-id' );
		} catch ( e ) {}
		if ( show ) {
			b.classList.add( 'is-visible' );
		}
	}() );
	</script>
	<?php
}
add_action( 'wp_body_open', 'threeducation_render_notice_bar' );

/**
 * Register the notice option with the Settings API.
 */
function threeducation_notice_register_settings() {
	register_setting(
		'threeducation_notice',
		'threeducation_notice',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_notice_sanitize',
			'default'           => threeducation_notice_defaults(),
		)
	);
}
add_action( 'admin_init', 'threeducation_notice_register_settings' );

/** Sanitize submitted notice settings. */
function threeducation_notice_sanitize( $input ) {
	$input = (array) $input;

	$clean_date = static function ( $value ) {
		$value = trim( (string) $value );
		$d     = DateTime::createFromFormat( 'Y-m-d', $value );
		return ( $d && $d->format( 'Y-m-d' ) === $value ) ? $value : '';
	};

	return array(
		'enabled'    => empty( $input['enabled'] ) ? 0 : 1,
		'message'    => sanitize_text_field( $input['message'] ?? '' ),
		'cta_label'  => sanitize_text_field( $input['cta_label'] ?? '' ),
		'cta_url'    => empty( $input['cta_url'] ) ? '' : esc_url_raw( trim( (string) $input['cta_url'] ) ),
		'start_date' => $clean_date( $input['start_date'] ?? '' ),
		'end_date'   => $clean_date( $input['end_date'] ?? '' ),
	);
}

/** Add the settings screen under the Settings menu. */
function threeducation_notice_admin_menu() {
	add_options_page(
		__( 'Site melding', '3ducation' ),
		__( 'Site melding', '3ducation' ),
		'manage_options',
		'threeducation-notice',
		'threeducation_notice_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_notice_admin_menu' );

/** Render the settings screen. */
function threeducation_notice_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$n = threeducation_notice_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Site melding', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'Toon een aankondigingsbalk bovenaan de website, bijvoorbeeld voor aangepaste openingsuren of sluitingsdagen.', '3ducation' ); ?></p>

		<p>
			<strong><?php echo esc_html__( 'Status:', '3ducation' ); ?></strong>
			<?php if ( $n['active'] ) : ?>
				<span style="color:#0a7d2c;"><?php echo esc_html__( 'Zichtbaar op de website.', '3ducation' ); ?></span>
			<?php else : ?>
				<span style="color:#8a8d99;"><?php echo esc_html__( 'Niet zichtbaar (uitgeschakeld, leeg, of buiten de ingestelde periode).', '3ducation' ); ?></span>
			<?php endif; ?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_notice' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Inschakelen', '3ducation' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="threeducation_notice[enabled]" value="1" <?php checked( $n['enabled'], 1 ); ?> />
							<?php echo esc_html__( 'Toon de meldingsbalk', '3ducation' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdn-message"><?php echo esc_html__( 'Bericht', '3ducation' ); ?></label></th>
					<td><textarea id="tdn-message" name="threeducation_notice[message]" rows="2" class="large-text"><?php echo esc_textarea( $n['message'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdn-cta-label"><?php echo esc_html__( 'Knoptekst (optioneel)', '3ducation' ); ?></label></th>
					<td><input type="text" id="tdn-cta-label" name="threeducation_notice[cta_label]" value="<?php echo esc_attr( $n['cta_label'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdn-cta-url"><?php echo esc_html__( 'Knoplink (optioneel)', '3ducation' ); ?></label></th>
					<td>
						<input type="text" id="tdn-cta-url" name="threeducation_notice[cta_url]" value="<?php echo esc_attr( $n['cta_url'] ); ?>" class="regular-text" placeholder="/shop" />
						<p class="description"><?php echo esc_html__( 'Bijvoorbeeld /shop of een volledige URL.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdn-start"><?php echo esc_html__( 'Tonen vanaf (optioneel)', '3ducation' ); ?></label></th>
					<td><input type="date" id="tdn-start" name="threeducation_notice[start_date]" value="<?php echo esc_attr( $n['start_date'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdn-end"><?php echo esc_html__( 'Tonen tot en met (optioneel)', '3ducation' ); ?></label></th>
					<td>
						<input type="date" id="tdn-end" name="threeducation_notice[end_date]" value="<?php echo esc_attr( $n['end_date'] ); ?>" />
						<p class="description"><?php echo esc_html__( 'Laat de datums leeg om de melding meteen en onbeperkt te tonen.', '3ducation' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Site pop-up (Instellingen -> Site pop-up)
 *
 * Een zwevende melding in het midden van het scherm: titel, tekst, optionele
 * knop, en een optionele periode (vanaf / tot en met). Zelfde model als de
 * meldingsbalk: één optie, defaults als vangnet, een 'id' die verandert zodra
 * de inhoud verandert zodat een aangepaste pop-up opnieuw verschijnt bij wie
 * de vorige al wegklikte. De pop-up is een <dialog>: Escape, focus-trap en de
 * achtergrond komen van de browser; assets/popup.js opent hem en onthoudt het
 * wegklikken in localStorage.
 * ---------------------------------------------------------------------- */

/** Standaardwaarden. */
function threeducation_popup_defaults() {
	return array(
		'enabled'    => 0,
		'title'      => '',
		'body'       => '',
		'cta_label'  => '',
		'cta_url'    => '',
		'start_date' => '',
		'end_date'   => '',
	);
}

/**
 * Opgeslagen waarden over de defaults, plus 'active' (aan én binnen de
 * periode én met inhoud) en 'id' (hash van de inhoud).
 */
function threeducation_popup_settings() {
	$o     = wp_parse_args( (array) get_option( 'threeducation_popup', array() ), threeducation_popup_defaults() );
	$today = current_time( 'Y-m-d' );

	$active = ! empty( $o['enabled'] ) && ( '' !== trim( (string) $o['title'] ) || '' !== trim( (string) $o['body'] ) );
	if ( $active && $o['start_date'] && $today < $o['start_date'] ) {
		$active = false;
	}
	if ( $active && $o['end_date'] && $today > $o['end_date'] ) {
		$active = false;
	}

	$o['active'] = $active;
	$o['id']     = substr( md5( implode( '|', array( $o['title'], $o['body'], $o['cta_label'], $o['cta_url'], $o['start_date'], $o['end_date'] ) ) ), 0, 10 );

	return $o;
}

/**
 * Platte tekst met regeleinden -> alinea's. Een lege regel begint een nieuwe
 * <p>, een enkel regeleinde wordt <br>. Per regel geëscapet.
 */
function threeducation_popup_paragraphs( $text ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$html = '';
	foreach ( preg_split( '/\n{2,}/', trim( $text ) ) as $para ) {
		$para = trim( $para );
		if ( '' === $para ) {
			continue;
		}
		$html .= '<p>' . implode( '<br>', array_map( 'esc_html', explode( "\n", $para ) ) ) . '</p>';
	}
	return $html;
}

/** De <dialog> zelf, onderaan de pagina. Gesloten tot popup.js hem opent. */
function threeducation_render_popup() {
	$p = threeducation_popup_settings();
	if ( empty( $p['active'] ) ) {
		return;
	}

	$has_title = '' !== trim( (string) $p['title'] );
	$has_cta   = '' !== $p['cta_label'] && '' !== $p['cta_url'];
	?>
	<dialog id="site-popup" class="site-popup" data-popup-id="<?php echo esc_attr( $p['id'] ); ?>"<?php echo $has_title ? ' aria-labelledby="site-popup-title"' : ''; ?> aria-describedby="site-popup-body">
		<div class="site-popup__card">
			<?php if ( $has_title ) : ?>
				<h2 id="site-popup-title" class="site-popup__title"><?php echo esc_html( $p['title'] ); ?></h2>
			<?php endif; ?>
			<div id="site-popup-body" class="site-popup__body"><?php echo threeducation_popup_paragraphs( $p['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped per line inside. ?></div>
			<?php if ( $has_cta ) : ?>
				<div class="site-popup__actions">
					<a class="site-popup__cta wp-element-button" href="<?php echo esc_url( $p['cta_url'] ); ?>" data-popup-cta><?php echo esc_html( $p['cta_label'] ); ?></a>
				</div>
			<?php endif; ?>
			<button type="button" class="site-popup__close" data-popup-close aria-label="<?php echo esc_attr__( 'Sluiten', '3ducation' ); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
			</button>
		</div>
	</dialog>
	<?php
	/* Bottom-left pill that brings the pop-up back after it was closed, so a
	 * visitor can always reread it. Hidden until popup.js decides. */
	$pill_label = $has_title ? $p['title'] : __( 'Melding', '3ducation' );
	?>
	<button type="button" class="site-popup-pill" data-popup-open hidden aria-haspopup="dialog" aria-controls="site-popup" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: pop-up title */ __( 'Melding opnieuw openen: %s', '3ducation' ), $pill_label ) ); ?>">
		<span class="site-popup-pill__icon" aria-hidden="true">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 8h.01M12 12v4"/></svg>
		</span>
		<span class="site-popup-pill__label"><?php echo esc_html( $pill_label ); ?></span>
	</button>
	<?php
}
add_action( 'wp_footer', 'threeducation_render_popup' );

/** Registreer de optie bij de Settings API. */
function threeducation_popup_register_settings() {
	register_setting(
		'threeducation_popup',
		'threeducation_popup',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_popup_sanitize',
			'default'           => threeducation_popup_defaults(),
		)
	);
}
add_action( 'admin_init', 'threeducation_popup_register_settings' );

/** Saneer de ingevulde waarden. */
function threeducation_popup_sanitize( $input ) {
	$input = (array) $input;

	$clean_date = static function ( $value ) {
		$value = trim( (string) $value );
		$d     = DateTime::createFromFormat( 'Y-m-d', $value );
		return ( $d && $d->format( 'Y-m-d' ) === $value ) ? $value : '';
	};

	return array(
		'enabled'    => empty( $input['enabled'] ) ? 0 : 1,
		'title'      => sanitize_text_field( $input['title'] ?? '' ),
		'body'       => sanitize_textarea_field( $input['body'] ?? '' ),
		'cta_label'  => sanitize_text_field( $input['cta_label'] ?? '' ),
		'cta_url'    => empty( $input['cta_url'] ) ? '' : esc_url_raw( trim( (string) $input['cta_url'] ) ),
		'start_date' => $clean_date( $input['start_date'] ?? '' ),
		'end_date'   => $clean_date( $input['end_date'] ?? '' ),
	);
}

/** Instellingenpagina onder Instellingen. */
function threeducation_popup_admin_menu() {
	add_options_page(
		__( 'Site pop-up', '3ducation' ),
		__( 'Site pop-up', '3ducation' ),
		'manage_options',
		'threeducation-popup',
		'threeducation_popup_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_popup_admin_menu' );

/** De instellingenpagina. */
function threeducation_popup_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$p = threeducation_popup_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Site pop-up', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'Toon een zwevende melding in het midden van het scherm, bijvoorbeeld voor een actie, een evenement of een verlofperiode. Bezoekers zien de pop-up één keer; pas je de tekst aan, dan verschijnt hij opnieuw.', '3ducation' ); ?></p>

		<p>
			<strong><?php echo esc_html__( 'Status:', '3ducation' ); ?></strong>
			<?php if ( $p['active'] ) : ?>
				<span style="color:#0a7d2c;"><?php echo esc_html__( 'Zichtbaar op de website.', '3ducation' ); ?></span>
			<?php else : ?>
				<span style="color:#8a8d99;"><?php echo esc_html__( 'Niet zichtbaar (uitgeschakeld, leeg, of buiten de ingestelde periode).', '3ducation' ); ?></span>
			<?php endif; ?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_popup' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Inschakelen', '3ducation' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="threeducation_popup[enabled]" value="1" <?php checked( $p['enabled'], 1 ); ?> />
							<?php echo esc_html__( 'Toon de pop-up', '3ducation' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-title"><?php echo esc_html__( 'Titel', '3ducation' ); ?></label></th>
					<td><input type="text" id="tdp-title" name="threeducation_popup[title]" value="<?php echo esc_attr( $p['title'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-body"><?php echo esc_html__( 'Tekst', '3ducation' ); ?></label></th>
					<td>
						<textarea id="tdp-body" name="threeducation_popup[body]" rows="6" class="large-text"><?php echo esc_textarea( $p['body'] ); ?></textarea>
						<p class="description"><?php echo esc_html__( 'Een lege regel begint een nieuwe alinea.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-cta-label"><?php echo esc_html__( 'Knoptekst (optioneel)', '3ducation' ); ?></label></th>
					<td><input type="text" id="tdp-cta-label" name="threeducation_popup[cta_label]" value="<?php echo esc_attr( $p['cta_label'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-cta-url"><?php echo esc_html__( 'Knoplink (optioneel)', '3ducation' ); ?></label></th>
					<td>
						<input type="text" id="tdp-cta-url" name="threeducation_popup[cta_url]" value="<?php echo esc_attr( $p['cta_url'] ); ?>" class="regular-text" placeholder="/shop" />
						<p class="description"><?php echo esc_html__( 'Bijvoorbeeld /shop of een volledige URL. De knop verschijnt alleen als tekst én link ingevuld zijn.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-start"><?php echo esc_html__( 'Tonen vanaf (optioneel)', '3ducation' ); ?></label></th>
					<td><input type="date" id="tdp-start" name="threeducation_popup[start_date]" value="<?php echo esc_attr( $p['start_date'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdp-end"><?php echo esc_html__( 'Tonen tot en met (optioneel)', '3ducation' ); ?></label></th>
					<td>
						<input type="date" id="tdp-end" name="threeducation_popup[end_date]" value="<?php echo esc_attr( $p['end_date'] ); ?>" />
						<p class="description"><?php echo esc_html__( 'Laat de datums leeg om de pop-up meteen en onbeperkt te tonen.', '3ducation' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Cookies (Instellingen -> Cookies)
 *
 * Cookiebanner volgens de GDPR/ePrivacy-regels zoals de Belgische
 * Gegevensbeschermingsautoriteit ze uitlegt: geen niet-noodzakelijke cookies
 * vóór toestemming, "alles weigeren" even makkelijk als "alles aanvaarden",
 * per categorie kiezen, geen vooraf aangevinkte vakjes, en de keuze altijd
 * opnieuw kunnen maken (link "Cookie-instellingen" in de footer).
 *
 * Twee delen:
 *  1. Het blokkeren. Tracking-scripts komen van plugins (MonsterInsights =
 *     Google Analytics, Jetpack Stats, Jetpack WooCommerce Analytics,
 *     WooCommerce order attribution) en niet van het thema. Een output-buffer
 *     op template_redirect herschrijft hun <script>-tags naar
 *     type="text/plain" data-3du-consent="<categorie>": de browser laadt en
 *     draait ze dan niet. assets/cookies.js maakt ze weer echt zodra er
 *     toestemming is voor die categorie. Dat werkt ook achter een paginacache,
 *     want de HTML is voor iedereen dezelfde; de beslissing valt in de browser.
 *     Daarbovenop krijgt Google's Consent Mode v2 een "denied"-standaard in
 *     de <head>, zodat een gtag die toch zou laden cookieloos blijft.
 *  2. De banner. Een niet-modale <dialog> rechts onderaan (de site pop-up
 *     parkeert links onderaan), twee lagen: keuze in één klik, en een
 *     instellingenlaag met een schakelaar per categorie. De keuze staat in
 *     de cookie 3ducation_cookie_consent (6 maanden, met datum en versie).
 *     Verhoog "revisie" in de instellingen als er nieuwe cookies bijkomen:
 *     iedereen krijgt de banner dan opnieuw.
 * ---------------------------------------------------------------------- */

/** Standaardwaarden. */
function threeducation_cookies_defaults() {
	return array(
		'enabled'     => 1,
		'title'       => __( 'Cookies op 3DUCATION.be', '3ducation' ),
		'body'        => __( "We gebruiken noodzakelijke cookies om de webshop te laten werken. Met jouw toestemming gebruiken we ook statistische cookies om te zien hoe de site gebruikt wordt, zodat we hem kunnen verbeteren.\n\nJe kiest zelf. Je keuze pas je later altijd aan via “Cookie-instellingen” onderaan de pagina.", '3ducation' ),
		'policy_page' => 0,
		'statistics'  => 1,
		'marketing'   => 0,
		'revision'    => 1,
		'clarity_id'  => 'zsx9mtqp4i',
	);
}

/**
 * Opgeslagen waarden over de defaults, plus 'active', 'id' (versie van de
 * toestemming: verandert mee met de revisie en de categorieën in gebruik,
 * zodat een oude keuze niet meer telt) en 'policy_url'.
 */
function threeducation_cookies_settings() {
	$o = wp_parse_args( (array) get_option( 'threeducation_cookies', array() ), threeducation_cookies_defaults() );

	$o['enabled']     = empty( $o['enabled'] ) ? 0 : 1;
	$o['statistics']  = empty( $o['statistics'] ) ? 0 : 1;
	$o['marketing']   = empty( $o['marketing'] ) ? 0 : 1;
	$o['revision']    = max( 1, (int) $o['revision'] );
	$o['policy_page'] = (int) $o['policy_page'];
	$o['clarity_id']  = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $o['clarity_id'] );
	$o['active']      = (bool) $o['enabled'];
	$o['id']          = substr( md5( 'v1|' . $o['revision'] . '|' . $o['statistics'] . '|' . $o['marketing'] ), 0, 8 );

	// Een eigen cookiebeleid-pagina, of anders de privacyverklaring van
	// WordPress. 'policy_dedicated' zegt welke van de twee het is: de footer
	// toont de link "Cookiebeleid" alleen naast de privacyverklaring als het
	// echt een andere pagina is.
	$policy_url = '';
	if ( $o['policy_page'] > 0 && 'publish' === get_post_status( $o['policy_page'] ) ) {
		$policy_url = get_permalink( $o['policy_page'] );
	}
	$o['policy_dedicated'] = '' !== $policy_url && (int) get_option( 'wp_page_for_privacy_policy' ) !== $o['policy_page'];
	if ( '' === $policy_url ) {
		$policy_url = (string) get_privacy_policy_url();
	}
	$o['policy_url'] = $policy_url;

	return $o;
}

/**
 * De categorieën die de banner toont. 'necessary' staat altijd aan en kan
 * niet uit; de andere alleen als ze in de instellingen aangevinkt zijn.
 *
 * @return array<string,array{label:string,description:string,locked:bool}>
 */
function threeducation_cookies_categories() {
	$s    = threeducation_cookies_settings();
	$cats = array(
		'necessary' => array(
			'label'       => __( 'Noodzakelijk', '3ducation' ),
			'description' => __( 'Nodig om de site en de webshop te laten werken: winkelmandje, inloggen, afrekenen en het onthouden van je cookiekeuze. Deze kunnen niet uitgeschakeld worden.', '3ducation' ),
			'locked'      => true,
		),
	);
	if ( $s['statistics'] ) {
		$stats_desc         = '' !== $s['clarity_id']
			? __( 'Geven ons inzicht in hoe bezoekers de site gebruiken (Google Analytics, Microsoft Clarity, Jetpack-statistieken en de herkomst van bestellingen). Zo zien we welke pagina’s en producten werken en wat beter kan.', '3ducation' )
			: __( 'Geven ons inzicht in hoe bezoekers de site gebruiken (Google Analytics, Jetpack-statistieken en de herkomst van bestellingen). Zo zien we welke pagina’s en producten werken en wat beter kan.', '3ducation' );
		$cats['statistics'] = array(
			'label'       => __( 'Statistieken', '3ducation' ),
			'description' => $stats_desc,
			'locked'      => false,
		);
	}
	if ( $s['marketing'] ) {
		$cats['marketing'] = array(
			'label'       => __( 'Marketing', '3ducation' ),
			'description' => __( 'Volgen je bezoek om advertenties op andere websites af te stemmen op je interesses en om te meten of een campagne werkt.', '3ducation' ),
			'locked'      => false,
		);
	}
	return $cats;
}

/**
 * Herkenning van tracking-scripts, per categorie: stukjes van een src-URL en
 * stukjes uit de inhoud van een inline script. Filterbaar via
 * 'threeducation_cookies_blocklist' voor een plugin die hier niet in staat.
 *
 * @return array<string,array{src:string[],inline:string[]}>
 */
function threeducation_cookies_blocklist() {
	$list = array(
		'statistics' => array(
			'src'    => array(
				'googletagmanager.com/',           // gtag.js én GTM-container.
				'google-analytics.com/',
				'analytics.google.com/',
				'frontend-gtag',                   // MonsterInsights wrapper.
				'stats.wp.com/',                   // Jetpack Stats + WooCommerce Analytics.
				'woocommerce-analytics-client',    // Jetpack WooCommerce Analytics.
				'/sourcebuster/',                  // WooCommerce order attribution (sbjs_*-cookies).
				'/order-attribution',
				'clarity.ms',                      // Microsoft Clarity.
			),
			'inline' => array(
				'MonsterInsights',
				'__gtagTracker',
				'monsterinsights_frontend',
				'googletagmanager.com/gtm.js',
				'_stq',
				'wcAnalytics',
				'wc_order_attribution',
				'"clarity"',
			),
		),
		'marketing'  => array(
			'src'    => array(
				'connect.facebook.net',
				'googleadservices.com',
				'googlesyndication.com',
				'doubleclick.net',
				'static.hotjar.com',
				'analytics.tiktok.com',
				'snap.licdn.com',
				'ct.pinterest.com',
				's.pinimg.com',
			),
			'inline' => array(
				'fbq(',
				'connect.facebook.net',
				'static.hotjar.com',
				'ttq.load',
				'pintrk(',
				'_linkedin_partner_id',
			),
		),
	);
	return apply_filters( 'threeducation_cookies_blocklist', $list );
}

/**
 * De categorie van een <script>, of '' als het geen tracking-script is.
 * Een script met src wordt op zijn URL herkend, een inline script op zijn
 * inhoud (nooit allebei: een src-script heeft geen inhoud).
 */
function threeducation_cookies_script_category( $src, $body, $list ) {
	$src  = trim( (string) $src );
	$body = (string) $body;
	foreach ( $list as $cat => $rules ) {
		if ( '' !== $src ) {
			foreach ( (array) $rules['src'] as $needle ) {
				if ( false !== stripos( $src, $needle ) ) {
					return $cat;
				}
			}
			continue;
		}
		foreach ( (array) $rules['inline'] as $needle ) {
			if ( false !== strpos( $body, $needle ) ) {
				return $cat;
			}
		}
	}
	return '';
}

/**
 * Herschrijf tracking-<script>s in de volledige pagina-HTML.
 *
 * type="text/plain" zorgt dat de browser het script niet ophaalt en niet
 * uitvoert (en de preload-scanner het overslaat); een eventueel origineel
 * type (bv. module) gaat mee in data-3du-type. Jetpack's <noscript>-pixel
 * gaat eruit: zonder JavaScript kan er geen toestemming gegeven worden.
 */
function threeducation_cookies_filter_html( $html ) {
	if ( '' === $html || false === stripos( $html, '<script' ) ) {
		return $html;
	}
	$list = threeducation_cookies_blocklist();

	$out = preg_replace_callback(
		'~<script\b([^>]*)>((?:[^<]++|<(?!/script>))*+)</script>~i',
		static function ( $m ) use ( $list ) {
			$attrs = $m[1];
			$body  = $m[2];

			if ( false !== stripos( $attrs, 'data-3du-consent' ) ) {
				return $m[0];
			}

			$type = '';
			if ( preg_match( '~\btype\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $attrs, $t ) ) {
				$type = strtolower( trim( isset( $t[3] ) ? $t[3] : ( '' !== $t[1] ? $t[1] : $t[2] ) ) );
			}
			if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
				return $m[0]; // JSON, importmap, templates: geen script.
			}

			$src = '';
			if ( preg_match( '~\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $attrs, $s ) ) {
				$src = isset( $s[3] ) ? $s[3] : ( '' !== $s[1] ? $s[1] : $s[2] );
			}

			$cat = threeducation_cookies_script_category( $src, $body, $list );
			if ( '' === $cat ) {
				return $m[0];
			}

			$attrs = preg_replace( '~\s*\btype\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $attrs );
			$extra = 'module' === $type ? ' data-3du-type="module"' : '';

			return '<script type="text/plain" data-3du-consent="' . esc_attr( $cat ) . '"' . $extra . rtrim( $attrs ) . '>' . $body . '</script>';
		},
		$html
	);
	if ( null === $out ) {
		return $html; // PCRE-limiet geraakt: liever onaangeroerd dan een kapotte pagina.
	}

	$out = preg_replace( '~<noscript>\s*<img\b[^>]*pixel\.wp\.com[^>]*>\s*</noscript>~i', '', $out );

	return null === $out ? $html : $out;
}

/** Start de output-buffer, alleen voor gewone front-end pagina's. */
function threeducation_cookies_start_buffer() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_embed() || is_customize_preview() ) {
		return;
	}
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_is_json_request() ) {
		return;
	}
	$s = threeducation_cookies_settings();
	if ( empty( $s['active'] ) ) {
		return;
	}
	ob_start( 'threeducation_cookies_filter_html' );
}
add_action( 'template_redirect', 'threeducation_cookies_start_buffer', 0 );

/**
 * Google Consent Mode v2: standaard alles geweigerd, vóór om het even welke
 * gtag. cookies.js zet het om naar 'granted' zodra de bezoeker toestemt.
 */
function threeducation_cookies_consent_mode() {
	$s = threeducation_cookies_settings();
	if ( empty( $s['active'] ) ) {
		return;
	}
	?>
	<script data-3du-consent-mode>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500});</script>
	<?php
}
add_action( 'wp_head', 'threeducation_cookies_consent_mode', 0 );

/**
 * Microsoft Clarity: alleen laden wanneer een project-ID ingevuld is, niet
 * voor ingelogde beheerders. Met actieve cookiebanner geblokkeerd tot de
 * bezoeker toestemt met Statistieken; cookies.js stuurt daarna ook Consent v2.
 */
function threeducation_cookies_render_clarity() {
	if ( is_admin() || is_customize_preview() || current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = threeducation_cookies_settings();
	if ( '' === $s['clarity_id'] ) {
		return;
	}
	if ( $s['active'] && ! $s['statistics'] ) {
		return;
	}
	$attrs = $s['active'] ? ' type="text/plain" data-3du-consent="statistics"' : '';
	?>
	<script<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute string. ?>>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script",<?php echo wp_json_encode( $s['clarity_id'] ); ?>);</script>
	<?php
}
add_action( 'wp_head', 'threeducation_cookies_render_clarity', 20 );

/** De <dialog> zelf, onderaan de pagina. Gesloten tot cookies.js beslist. */
function threeducation_render_cookie_banner() {
	$s = threeducation_cookies_settings();
	if ( empty( $s['active'] ) ) {
		return;
	}
	$cats     = threeducation_cookies_categories();
	$optional = array_keys( array_filter( $cats, static function ( $c ) { return empty( $c['locked'] ); } ) );
	$title    = '' !== trim( (string) $s['title'] ) ? $s['title'] : __( 'Cookies', '3ducation' );
	$policy   = $s['policy_dedicated'] ? __( 'Lees ons cookiebeleid', '3ducation' ) : __( 'Lees onze privacyverklaring', '3ducation' );
	?>
	<dialog id="cookie-consent" class="cookie-consent" data-consent-id="<?php echo esc_attr( $s['id'] ); ?>" data-consent-cats="<?php echo esc_attr( implode( ',', $optional ) ); ?>" aria-labelledby="cookie-consent-title" aria-describedby="cookie-consent-body">
		<div class="cookie-consent__card">
			<div class="cookie-consent__layer" data-consent-layer="intro">
				<h2 id="cookie-consent-title" class="cookie-consent__title" tabindex="-1"><?php echo esc_html( $title ); ?></h2>
				<div id="cookie-consent-body" class="cookie-consent__body">
					<?php echo threeducation_popup_paragraphs( $s['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped per line inside. ?>
					<?php if ( '' !== $s['policy_url'] ) : ?>
						<p><a href="<?php echo esc_url( $s['policy_url'] ); ?>"><?php echo esc_html( $policy ); ?></a></p>
					<?php endif; ?>
				</div>
				<div class="cookie-consent__actions">
					<button type="button" class="cookie-consent__btn cookie-consent__btn--accept" data-consent-action="accept"><?php echo esc_html__( 'Alles aanvaarden', '3ducation' ); ?></button>
					<button type="button" class="cookie-consent__btn cookie-consent__btn--reject" data-consent-action="reject"><?php echo esc_html__( 'Alles weigeren', '3ducation' ); ?></button>
					<button type="button" class="cookie-consent__link" data-consent-action="settings"><?php echo esc_html__( 'Zelf kiezen', '3ducation' ); ?></button>
				</div>
			</div>
			<div class="cookie-consent__layer" data-consent-layer="settings" hidden>
				<h2 id="cookie-consent-settings-title" class="cookie-consent__title" tabindex="-1"><?php echo esc_html__( 'Cookie-instellingen', '3ducation' ); ?></h2>
				<div class="cookie-consent__body">
					<p><?php echo esc_html__( 'Kies per categorie of we die cookies mogen gebruiken. Noodzakelijke cookies staan altijd aan.', '3ducation' ); ?></p>
				</div>
				<ul class="cookie-consent__cats">
					<?php foreach ( $cats as $key => $cat ) : ?>
						<li class="cookie-consent__cat">
							<label class="cookie-consent__cat-row">
								<span class="cookie-consent__cat-text">
									<strong><?php echo esc_html( $cat['label'] ); ?></strong>
									<?php if ( $cat['locked'] ) : ?>
										<em><?php echo esc_html__( 'altijd aan', '3ducation' ); ?></em>
									<?php endif; ?>
									<small><?php echo esc_html( $cat['description'] ); ?></small>
								</span>
								<input type="checkbox" class="cookie-consent__switch" name="<?php echo esc_attr( $key ); ?>" value="1" role="switch"<?php echo $cat['locked'] ? ' checked disabled' : ''; ?> />
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
				<div class="cookie-consent__actions">
					<button type="button" class="cookie-consent__btn cookie-consent__btn--accept" data-consent-action="save"><?php echo esc_html__( 'Keuze opslaan', '3ducation' ); ?></button>
					<button type="button" class="cookie-consent__btn cookie-consent__btn--ghost" data-consent-action="accept"><?php echo esc_html__( 'Alles aanvaarden', '3ducation' ); ?></button>
					<button type="button" class="cookie-consent__btn cookie-consent__btn--ghost" data-consent-action="reject"><?php echo esc_html__( 'Alles weigeren', '3ducation' ); ?></button>
				</div>
				<?php if ( '' !== $s['policy_url'] ) : ?>
					<p class="cookie-consent__foot"><a href="<?php echo esc_url( $s['policy_url'] ); ?>"><?php echo esc_html( $policy ); ?></a></p>
				<?php endif; ?>
			</div>
			<button type="button" class="cookie-consent__close" data-consent-action="close" hidden aria-label="<?php echo esc_attr__( 'Sluiten zonder wijzigen', '3ducation' ); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
			</button>
		</div>
	</dialog>
	<?php
}
add_action( 'wp_footer', 'threeducation_render_cookie_banner', 5 );

/** Registreer de optie bij de Settings API. */
function threeducation_cookies_register_settings() {
	register_setting(
		'threeducation_cookies',
		'threeducation_cookies',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_cookies_sanitize',
			'default'           => threeducation_cookies_defaults(),
		)
	);
}
add_action( 'admin_init', 'threeducation_cookies_register_settings' );

/** Saneer de ingevulde waarden. */
function threeducation_cookies_sanitize( $input ) {
	$input = (array) $input;
	return array(
		'enabled'     => empty( $input['enabled'] ) ? 0 : 1,
		'title'       => sanitize_text_field( $input['title'] ?? '' ),
		'body'        => sanitize_textarea_field( $input['body'] ?? '' ),
		'policy_page' => max( 0, (int) ( $input['policy_page'] ?? 0 ) ),
		'statistics'  => empty( $input['statistics'] ) ? 0 : 1,
		'marketing'   => empty( $input['marketing'] ) ? 0 : 1,
		'revision'    => max( 1, (int) ( $input['revision'] ?? 1 ) ),
		'clarity_id'  => preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) ( $input['clarity_id'] ?? '' ) ),
	);
}

/** Instellingenpagina onder Instellingen. */
function threeducation_cookies_admin_menu() {
	add_options_page(
		__( 'Cookies', '3ducation' ),
		__( 'Cookies', '3ducation' ),
		'manage_options',
		'threeducation-cookies',
		'threeducation_cookies_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_cookies_admin_menu' );

/** De instellingenpagina. */
function threeducation_cookies_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = threeducation_cookies_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Cookies', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'De cookiebanner rechts onderaan de site. Zolang een bezoeker niet toestemt, laadt de site geen statistiek- of marketingscripts (Google Analytics, Jetpack-statistieken, herkomst van bestellingen). Bezoekers kunnen hun keuze altijd aanpassen via “Cookie-instellingen” in de footer.', '3ducation' ); ?></p>

		<p>
			<strong><?php echo esc_html__( 'Status:', '3ducation' ); ?></strong>
			<?php if ( $s['active'] ) : ?>
				<span style="color:#0a7d2c;"><?php echo esc_html__( 'Actief: banner zichtbaar, tracking geblokkeerd tot toestemming.', '3ducation' ); ?></span>
			<?php else : ?>
				<span style="color:#b32d2e;"><?php echo esc_html__( 'Uitgeschakeld: geen banner, en tracking-scripts laden meteen. Dat is niet conform de wet.', '3ducation' ); ?></span>
			<?php endif; ?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_cookies' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Inschakelen', '3ducation' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="threeducation_cookies[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?> />
							<?php echo esc_html__( 'Toon de cookiebanner en blokkeer tracking tot toestemming', '3ducation' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdc-title"><?php echo esc_html__( 'Titel', '3ducation' ); ?></label></th>
					<td><input type="text" id="tdc-title" name="threeducation_cookies[title]" value="<?php echo esc_attr( $s['title'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="tdc-body"><?php echo esc_html__( 'Tekst', '3ducation' ); ?></label></th>
					<td>
						<textarea id="tdc-body" name="threeducation_cookies[body]" rows="6" class="large-text"><?php echo esc_textarea( $s['body'] ); ?></textarea>
						<p class="description"><?php echo esc_html__( 'Een lege regel begint een nieuwe alinea. Leeg laten zet de standaardtekst terug.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdc-policy"><?php echo esc_html__( 'Pagina met het cookiebeleid', '3ducation' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'threeducation_cookies[policy_page]',
								'id'                => 'tdc-policy',
								'selected'          => $s['policy_page'],
								'show_option_none'  => __( '— Privacyverklaring van WordPress gebruiken —', '3ducation' ),
								'option_none_value' => 0,
							)
						);
						?>
						<p class="description"><?php echo esc_html__( 'Maak een pagina “Cookiebeleid” (in de editor: patroon “Cookiebeleid” invoegen en nakijken) en kies ze hier. De banner linkt ernaar.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Categorieën in gebruik', '3ducation' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="checkbox" name="threeducation_cookies[statistics]" value="1" <?php checked( $s['statistics'], 1 ); ?> />
								<?php echo esc_html__( 'Statistieken (Google Analytics, Jetpack-statistieken, herkomst van bestellingen)', '3ducation' ); ?>
							</label><br>
							<label>
								<input type="checkbox" name="threeducation_cookies[marketing]" value="1" <?php checked( $s['marketing'], 1 ); ?> />
								<?php echo esc_html__( 'Marketing (advertentiepixels zoals Meta, Google Ads, TikTok)', '3ducation' ); ?>
							</label>
						</fieldset>
						<p class="description"><?php echo esc_html__( 'Toon alleen categorieën die de site echt gebruikt. Scripts van een uitgevinkte categorie blijven sowieso geblokkeerd.', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdc-clarity-id"><?php echo esc_html__( 'Microsoft Clarity project-ID', '3ducation' ); ?></label></th>
					<td>
						<input type="text" id="tdc-clarity-id" name="threeducation_cookies[clarity_id]" value="<?php echo esc_attr( $s['clarity_id'] ); ?>" class="regular-text code" placeholder="bv. abc123def4" />
						<p class="description"><?php echo esc_html__( 'Optioneel. Vul je project-ID uit Microsoft Clarity (Instellingen → Overzicht) in om Clarity te laden onder Statistieken, pas na toestemming. Leeg laten = uit. Wordt niet geladen voor ingelogde beheerders (test in een privévenster).', '3ducation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tdc-revision"><?php echo esc_html__( 'Revisie van de toestemming', '3ducation' ); ?></label></th>
					<td>
						<input type="number" id="tdc-revision" name="threeducation_cookies[revision]" value="<?php echo esc_attr( $s['revision'] ); ?>" min="1" step="1" class="small-text" />
						<p class="description"><?php echo esc_html__( 'Verhoog dit nummer als er nieuwe cookies of een nieuwe dienst bijkomen: alle bezoekers krijgen de banner dan opnieuw. Een gegeven toestemming vervalt sowieso na 6 maanden.', '3ducation' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php echo esc_html__( 'Wat wordt geblokkeerd?', '3ducation' ); ?></h2>
		<p><?php echo esc_html__( 'Herkend op de pagina en tegengehouden tot de bezoeker toestemt:', '3ducation' ); ?></p>
		<ul style="list-style:disc;padding-left:1.4em;">
			<li><?php echo esc_html__( 'Statistieken: Google Analytics / Google Tag Manager (MonsterInsights), Microsoft Clarity, Jetpack Stats, Jetpack WooCommerce Analytics, WooCommerce herkomst van bestellingen (sourcebuster).', '3ducation' ); ?></li>
			<li><?php echo esc_html__( 'Marketing: Meta-pixel, Google Ads, Hotjar, TikTok, LinkedIn, Pinterest.', '3ducation' ); ?></li>
		</ul>
		<p class="description"><?php echo esc_html__( 'Komt er een andere tool bij, laat het dan weten: de herkenningslijst staat in het thema (filter threeducation_cookies_blocklist).', '3ducation' ); ?></p>
	</div>
	<?php
}

/**
 * Normalise the shop/loop add-to-cart button labels:
 *   – "In winkelwagen" — in-stock products that add straight to the cart (ajax);
 *   – "Bekijk"         — backorder products (sent to the product page first so
 *     shoppers see the supplier-order notice) and non-purchasable items;
 *   – "Opties"         — in-stock products sent to their page to pick a
 *     variation or fill PPOM options.
 *
 * Runs at a late priority so it wins over plugins (e.g. PPOM) that also
 * filter this label. Mirrors the button states in custom.css.
 */
function threeducation_add_to_cart_text( $text, $product ) {
	if ( ! $product instanceof WC_Product ) {
		return $text;
	}
	if ( ! $product->is_in_stock() || ! $product->is_purchasable() || $product->is_on_backorder() ) {
		return __( 'Bekijk', '3ducation' );
	}
	return $product->supports( 'ajax_add_to_cart' )
		? __( 'In winkelwagen', '3ducation' )
		: __( 'Opties', '3ducation' );
}
add_filter( 'woocommerce_product_add_to_cart_text', 'threeducation_add_to_cart_text', 9999, 2 );

/**
 * Prevent one-click AJAX add-to-cart from the product grid for backorder items:
 * send shoppers to the product page instead so they read the backorder notice
 * ("Dit product wordt besteld bij de leverancier.") before ordering.
 */
function threeducation_disable_ajax_cart_for_backorder( $supports, $feature, $product ) {
	if ( 'ajax_add_to_cart' === $feature && $product instanceof WC_Product && $product->is_on_backorder() ) {
		return false;
	}
	return $supports;
}
add_filter( 'woocommerce_product_supports', 'threeducation_disable_ajax_cart_for_backorder', 20, 3 );

/** Point loop add-to-cart links for backorder products to their product page. */
function threeducation_backorder_add_to_cart_url( $url, $product ) {
	if ( $product instanceof WC_Product && $product->is_on_backorder() ) {
		return get_permalink( $product->get_id() );
	}
	return $url;
}
add_filter( 'woocommerce_product_add_to_cart_url', 'threeducation_backorder_add_to_cart_url', 20, 2 );

/**
 * Mark custom relative navigation links (e.g. /oplossingen, /workshops) with
 * .current-menu-item and aria-current="page" on the matching route.
 *
 * WordPress' core/navigation-link block only marks post-linked items or exact
 * full-URL matches as current, leaving relative custom links in parts/header.html
 * without an active state on both desktop and the mobile drawer.
 */
function threeducation_mark_active_nav_link( $content, $block ) {
	if ( empty( $block['attrs']['url'] ) || false !== strpos( $content, 'current-menu-item' ) ) {
		return $content;
	}

	$link_host = wp_parse_url( $block['attrs']['url'], PHP_URL_HOST );
	$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	if ( $link_host && $home_host && strtolower( $link_host ) !== strtolower( $home_host ) ) {
		return $content;
	}

	$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$current_path = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
	$link_path    = trim( (string) wp_parse_url( $block['attrs']['url'], PHP_URL_PATH ), '/' );
	$home_path    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

	if ( '' !== $home_path ) {
		if ( 0 === strpos( $current_path . '/', $home_path . '/' ) ) {
			$current_path = trim( substr( $current_path, strlen( $home_path ) ), '/' );
		}
		if ( 0 === strpos( $link_path . '/', $home_path . '/' ) ) {
			$link_path = trim( substr( $link_path, strlen( $home_path ) ), '/' );
		}
	}

	$is_current = ( '' !== $link_path && $link_path === $current_path )
		|| ( 'workshops' === $link_path && 'educatieve-pakketten' === $current_path );

	if ( ! $is_current ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag( 'li' ) ) {
		$tags->add_class( 'current-menu-item' );
	}
	if ( $tags->next_tag( 'a' ) ) {
		$tags->set_attribute( 'aria-current', 'page' );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/navigation-link', 'threeducation_mark_active_nav_link', 10, 2 );

/**
 * Shop search placeholder — the woocommerce/product-search block ships no
 * `placeholder` attribute (only className/style/lock/metadata), so we can't set
 * the hint from block markup. Rewrite the rendered input's placeholder to a
 * concrete, on-brand prompt instead of the generic "Producten zoeken…".
 */
function threeducation_product_search_placeholder( $content, $block ) {
	if ( 'woocommerce/product-search' !== ( $block['blockName'] ?? '' ) ) {
		return $content;
	}
	$placeholder = esc_attr__( 'Zoek naar printers, filament of onderdelen...', '3ducation' );
	if ( preg_match( '/placeholder="[^"]*"/', $content ) ) {
		return preg_replace( '/placeholder="[^"]*"/', 'placeholder="' . $placeholder . '"', $content, 1 );
	}
	return preg_replace( '/<input\b/', '<input placeholder="' . $placeholder . '"', $content, 1 );
}
add_filter( 'render_block', 'threeducation_product_search_placeholder', 10, 2 );

/**
 * Dutch fallbacks for WooCommerce strings the nl_NL language pack does not yet
 * translate — mostly newer block / Interactivity-API strings (e.g. the shop
 * grid's "%d in cart" button state and a few screen-reader labels). WordPress
 * otherwise renders the English source next to already-translated copy.
 *
 * Gap-fill only: the override applies solely when the language pack returned
 * the untranslated source, so a future pack translation always wins. Trim
 * entries as upstream (translate.wordpress.org) coverage catches up.
 */
function threeducation_wc_string_fallbacks( $translation, $text, $domain ) {
	if ( $translation !== $text ) {
		return $translation; // already translated by the language pack
	}

	static $map = array(
		'%d in cart'                                     => '%d in winkelwagen',
		'Add to cart: &ldquo;%s&rdquo;'                  => 'In winkelwagen: &ldquo;%s&rdquo;',
		'View products in the &ldquo;%s&rdquo; category' => 'Bekijk producten in de categorie &ldquo;%s&rdquo;',
		'Original price was: %s.'                        => 'Oorspronkelijke prijs was: %s.',
		'Current price is: %s.'                          => 'Huidige prijs is: %s.',
	);

	return isset( $map[ $text ] ) ? $map[ $text ] : $translation;
}
add_filter( 'gettext_woocommerce', 'threeducation_wc_string_fallbacks', 10, 3 );

/**
 * Cadeaubon (PW Gift Cards): duidelijkere uitleg onder het veld "Aan".
 *
 * PW maakt van elk e-mailadres in dat veld een aparte bon van het gekozen
 * bedrag en zet het aantal gelijk aan het aantal adressen. De korte zin
 * "Scheid meerdere e-mailadressen met een komma." liet uitschijnen dat één bon
 * naar meerdere mensen ging. Ook de stroeve placeholder van dat veld krijgt
 * een kortere tekst. Vervangt altijd, ook als er een vertaling is.
 */
function threeducation_pwgc_strings( $translation, $text, $domain ) {
	if ( 'Separate multiple email addresses with a comma.' === $text ) {
		return __( 'Voor meerdere personen? Zet hun e-mailadressen achter elkaar, gescheiden door een komma. Iedereen krijgt een eigen bon van dit bedrag.', '3ducation' );
	}
	if ( 'Enter an email address for each recipient' === $text ) {
		return __( 'E-mailadres van de ontvanger', '3ducation' );
	}

	return $translation;
}
add_filter( 'gettext_pw-woocommerce-gift-cards', 'threeducation_pwgc_strings', 10, 3 );

/**
 * Register a pattern category so the theme's patterns are grouped
 * together in the inserter.
 */
function threeducation_register_pattern_categories() {
	register_block_pattern_category(
		'3ducation',
		array( 'label' => __( '3DUCATION', '3ducation' ) )
	);
}
add_action( 'init', 'threeducation_register_pattern_categories' );

/**
 * SEO metadata for the three pillar pages.
 *
 * The theme has no SEO plugin, so we set a hand-written <title>, meta
 * description and meta keywords per pillar, keyed on the page slug. If an SEO
 * plugin (Yoast, Rank Math, …) is later activated it will manage these tags
 * itself; this is a lightweight fallback so the pillar pages ship with proper
 * metadata out of the box.
 */
function threeducation_pillar_seo() {
	return array(
		'oplossingen'          => array(
			'title'       => __( 'Webshop & oplossingen · 3D-printers voor scholen en thuis', '3ducation' ),
			'description' => __( 'Educatieve 3D-printpakketten voor basis- en secundaire scholen, plus voorgemonteerde 3D-printers voor thuis. Advies op maat, opleiding voor leerkrachten inbegrepen.', '3ducation' ),
			'keywords'    => __( '3D-printer kopen school, educatief pakket 3D-printen, 3D-printer basisschool, voorgemonteerde 3D-printer thuis', '3ducation' ),
		),
		'workshops'            => array(
			'title'       => __( 'Workshops & opleidingen · leer 3D-printen', '3ducation' ),
			'description' => __( 'Praktische 3D-printworkshops van ± 2 uur en originele verjaardagsfeestjes in 3D voor 10- tot 14-jarigen. Leer printen, ontwerpen in Tinkercad en slicen.', '3ducation' ),
			'keywords'    => __( '3D-print workshop, 3D-printer leren gebruiken, Tinkercad cursus, origineel verjaardagsfeestje 10 14 jaar, workshop 3D-tekenen', '3ducation' ),
		),
		'service'              => array(
			'title'       => __( 'Service & montage · 3D-printer herstelling en onderhoud', '3ducation' ),
			'description' => __( 'Herstelling, onderhoud en reserveonderdelen voor alle 3D-printers, ook als je toestel niet bij ons is gekocht. Vraag support aan via ons online formulier.', '3ducation' ),
			'keywords'    => __( '3D-printer herstelling, 3D-printer onderhoud, 3D-printer reparatie, reserveonderdelen 3D-printer, technische support 3D-printen', '3ducation' ),
		),
		'educatieve-pakketten' => array(
			'title'       => __( 'Educatieve pakketten · 3D-printen op school', '3ducation' ),
			'description' => __( 'Klaar-voor-de-klas 3D-printpakketten met installatie, lerarenopleiding en support. Op maat van basis- en secundaire scholen.', '3ducation' ),
			'keywords'    => __( 'educatief pakket 3D-printen, 3D-printer school, 3D-printen op school, lerarenopleiding 3D-printen', '3ducation' ),
		),
		'over-ons'             => array(
			'title'       => __( 'Over 3DUCATION · 3D-printen zonder zorgen, op school en thuis', '3ducation' ),
			'description' => __( '3DUCATION maakt 3D-printen praktisch en direct inzetbaar: voorgemonteerde printers, opleiding en support voor scholen en gezinnen. Je koopt geen doos, je koopt vertrouwen.', '3ducation' ),
			'keywords'    => __( 'over 3ducation, 3D-printen op school, 3D-printer thuis, STEM onderwijs 3D-printen, 3D-printen zonder zorgen', '3ducation' ),
		),
		'contact'              => array(
			'title'       => __( 'Contact & bezoek · 3DUCATION in Nieuwkerken-Waas', '3ducation' ),
			'description' => __( 'Contacteer 3DUCATION: bezoek onze showroom in Nieuwkerken-Waas, bel +32 468 11 82 42, mail info@3ducation.be of laat een bericht na. Bekijk openingsuren en route.', '3ducation' ),
			'keywords'    => __( '3ducation contact, 3D-printen winkel Nieuwkerken-Waas, showroom 3D-printer, 3D-printen Waasland, contact 3D-printshop', '3ducation' ),
		),
	);
}

/** Return the SEO slug for the current page, or '' if it isn't a pillar page. */
function threeducation_current_pillar_slug() {
	if ( ! is_page() ) {
		return '';
	}
	$object = get_queried_object();
	$slug   = ( $object && isset( $object->post_name ) ) ? $object->post_name : '';
	return array_key_exists( $slug, threeducation_pillar_seo() ) ? $slug : '';
}

/** Override the document <title> for pillar pages. */
function threeducation_pillar_title_parts( $parts ) {
	$slug = threeducation_current_pillar_slug();
	if ( $slug ) {
		$seo            = threeducation_pillar_seo();
		$parts['title'] = $seo[ $slug ]['title'];
	}
	return $parts;
}
add_filter( 'document_title_parts', 'threeducation_pillar_title_parts' );

/** Output <meta name="description"> and <meta name="keywords"> for pillar pages. */
function threeducation_pillar_meta_tags() {
	$slug = threeducation_current_pillar_slug();
	if ( ! $slug ) {
		return;
	}
	$seo = threeducation_pillar_seo();
	printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $seo[ $slug ]['description'] ) );
	printf( '<meta name="keywords" content="%s" />' . "\n", esc_attr( $seo[ $slug ]['keywords'] ) );
}
add_action( 'wp_head', 'threeducation_pillar_meta_tags', 1 );

/**
 * Webshop product sorting.
 *
 * Replace WooCommerce's catalog "sorteer op" options with the set the shop
 * needs — Aanbevolen (default on /shop), A→Z, Z→A, gemiddelde beoordeling,
 * prijs (beide richtingen) en
 * releasedatum — and implement the A→Z / Z→A title ordering that WooCommerce
 * doesn't ship out of the box.
 *
 * The archive-product template's Product Collection block inherits the main
 * query, so the catalog-sorting dropdown drives it via the ?orderby= param and
 * WC_Query's catalog ordering.
 */
function threeducation_catalog_orderby_options( $options ) {
	return array(
		'aanbevolen' => __( 'Aanbevolen', '3ducation' ),
		'title'      => __( 'Naam: A → Z', '3ducation' ),
		'title-desc' => __( 'Naam: Z → A', '3ducation' ),
		'rating'     => __( 'Gemiddelde beoordeling', '3ducation' ),
		'price'      => __( 'Prijs: laag → hoog', '3ducation' ),
		'price-desc' => __( 'Prijs: hoog → laag', '3ducation' ),
		'date'       => __( 'Releasedatum: nieuwste eerst', '3ducation' ),
	);
}
add_filter( 'woocommerce_catalog_orderby', 'threeducation_catalog_orderby_options' );
add_filter( 'woocommerce_default_catalog_orderby_options', 'threeducation_catalog_orderby_options' );

/**
 * Show 20 products per page (4×5 grid on desktop, 2×10 on mobile)
 * on shop, category, tag and product-search archives instead of WC's 4×4 (16).
 */
function threeducation_shop_per_page() {
	return 20;
}
add_filter( 'loop_shop_per_page', 'threeducation_shop_per_page', 20 );

/**
 * Default ordering: "Aanbevolen" on the main shop page and on product
 * category/tag archives (in-stock + featured + best-sellers first, out-of-stock
 * last), A → Z on search results.
 */
function threeducation_default_catalog_orderby() {
	if ( ! is_search() && function_exists( 'is_woocommerce' ) && ( is_shop() || is_product_taxonomy() ) ) {
		return 'aanbevolen';
	}
	return 'title';
}
add_filter( 'woocommerce_default_catalog_orderby', 'threeducation_default_catalog_orderby' );

/**
 * Implement the custom orderings. WooCommerce resolves the request/default
 * value and splits 'title-desc' on the hyphen before this filter runs, so we
 * read the raw request value to tell A→Z from Z→A. Runs late (priority 20) to
 * win over WC's own args.
 */
function threeducation_catalog_ordering_args( $args, $orderby = '' ) {
	$raw = isset( $_GET['orderby'] ) ? wc_clean( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( is_array( $raw ) ) {
		$raw = (string) reset( $raw );
	}
	if ( '' === $raw ) {
		$raw = (string) $orderby;
	}
	if ( 'title' === $raw || 'title-desc' === $raw ) {
		$args['orderby']  = 'title';
		$args['order']    = ( 'title-desc' === $raw ) ? 'DESC' : 'ASC';
		$args['meta_key'] = ''; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	} elseif ( 'aanbevolen' === $raw ) {
		$args['orderby']  = 'title';
		$args['order']    = 'ASC';
		$args['meta_key'] = ''; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		add_filter( 'posts_clauses', 'threeducation_aanbevolen_post_clauses', 20, 2 );
	}
	return $args;
}
add_filter( 'woocommerce_get_catalog_ordering_args', 'threeducation_catalog_ordering_args', 20, 2 );

/**
 * "Aanbevolen" ordering, in tiers:
 *   1. products the client can't really show (out of stock or no product photo) last;
 *   2. within the rest: products marked "Uitgelicht" (⭐ in Producten) first;
 *   3. then best-sellers (total_sales from wc_product_meta_lookup);
 *   4. then A → Z as a stable tie-breaker (so pagination never repeats).
 * Applied to the main query only and removed after use, like WC's own price/popularity clauses.
 */
function threeducation_aanbevolen_post_clauses( $clauses, $query ) {
	global $wpdb;

	// Only the catalog's main query: helper product queries that run earlier in
	// the request (visibility window, spotlights) must not consume this filter.
	if ( ! $query->is_main_query() ) {
		return $clauses;
	}
	remove_filter( 'posts_clauses', 'threeducation_aanbevolen_post_clauses', 20 );

	if ( false === strpos( $clauses['join'], 'wc_product_meta_lookup' ) ) {
		$clauses['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
	}
	$clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} threedu_thumb ON ( threedu_thumb.post_id = {$wpdb->posts}.ID AND threedu_thumb.meta_key = '_thumbnail_id' ) ";

	$featured = get_term_by( 'slug', 'featured', 'product_visibility' );
	$featured_sql = '0';
	if ( $featured && ! is_wp_error( $featured ) ) {
		$featured_sql = $wpdb->prepare(
			"EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} threedu_tr WHERE threedu_tr.object_id = {$wpdb->posts}.ID AND threedu_tr.term_taxonomy_id = %d )",
			(int) $featured->term_taxonomy_id
		);
	}

	$clauses['orderby'] = "( wc_product_meta_lookup.stock_status = 'outofstock' OR COALESCE( threedu_thumb.meta_value, '' ) IN ( '', '0' ) ) ASC, "
		. "{$featured_sql} DESC, "
		. "COALESCE( wc_product_meta_lookup.total_sales, 0 ) DESC, "
		. "{$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";

	return $clauses;
}

/**
 * Spotlight products (shop).
 *
 * Up to three products featured in the strip at the top of the shop, chosen in
 * wp-admin under Settings -> Uitgelichte producten. Replaces the old single
 * flagship banner so the storefront leads with three products, not one.
 */

/** The selected spotlight product IDs, in order (max three, valid ints only). */
function threeducation_spotlight_ids() {
	$ids = (array) get_option( 'threeducation_spotlights', array() );
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	return array_slice( $ids, 0, 3 );
}

/**
 * Resolve a list of spotlight product IDs into published, in-window products.
 * Shared by the global and the per-category spotlight resolvers.
 *
 * @param int[] $ids Ordered product IDs (max three are used).
 * @return WC_Product[]
 */
function threeducation_resolve_spotlight_products( array $ids ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return array();
	}
	$out = array();
	foreach ( $ids as $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			continue;
		}
		// Spotlights load products by ID (not a WP_Query), so the visibility
		// window's pre_get_posts filter never runs — honour it here. Managers
		// still see out-of-window products, matching the rest of the site.
		if ( ! current_user_can( 'edit_products' ) && ! threeducation_product_in_window( $id ) ) {
			continue;
		}
		$product = wc_get_product( $id );
		if ( $product && 'publish' === $product->get_status() ) {
			$out[] = $product;
		}
	}
	return array_slice( $out, 0, 3 );
}

/**
 * Resolve the globally selected spotlight products. Falls back to the three
 * newest published products so the strip is never empty out of the box.
 *
 * @return WC_Product[]
 */
function threeducation_spotlight_products() {
	$out = threeducation_resolve_spotlight_products( threeducation_spotlight_ids() );
	if ( empty( $out ) && function_exists( 'wc_get_products' ) ) {
		$fallback = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'visible',
				'limit'      => 3,
				'orderby'    => 'date',
				'order'      => 'DESC',
			)
		);
		$out = is_array( $fallback ) ? $fallback : array();
	}
	return array_slice( $out, 0, 3 );
}

/** Register the spotlights option with the Settings API. */
function threeducation_spotlights_register_settings() {
	register_setting(
		'threeducation_spotlights',
		'threeducation_spotlights',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_spotlights_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'threeducation_spotlights_register_settings' );

/** Sanitize the submitted spotlight IDs: up to three unique positive ints. */
function threeducation_spotlights_sanitize( $input ) {
	$ids = array();
	foreach ( (array) $input as $value ) {
		$value = absint( $value );
		if ( $value ) {
			$ids[] = $value;
		}
	}
	return array_slice( array_values( array_unique( $ids ) ), 0, 3 );
}

/** Add the settings screen under the Settings menu. */
function threeducation_spotlights_admin_menu() {
	add_options_page(
		__( 'Uitgelichte producten', '3ducation' ),
		__( 'Uitgelichte producten', '3ducation' ),
		'manage_options',
		'threeducation-spotlights',
		'threeducation_spotlights_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_spotlights_admin_menu' );

/** Load WooCommerce's searchable product <select> on our settings screen only. */
function threeducation_spotlights_admin_assets( $hook ) {
	if ( 'settings_page_threeducation-spotlights' !== $hook || ! function_exists( 'WC' ) ) {
		return;
	}
	wp_enqueue_script( 'wc-enhanced-select' );
	wp_enqueue_style( 'woocommerce_admin_styles' );
	wp_enqueue_style( 'select2' );
}
add_action( 'admin_enqueue_scripts', 'threeducation_spotlights_admin_assets' );

/** Render the settings screen: three searchable product pickers. */
function threeducation_spotlights_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$ids     = array_pad( threeducation_spotlight_ids(), 3, 0 );
	$has_wc  = function_exists( 'wc_get_product' );
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Uitgelichte producten', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'Kies tot drie producten die bovenaan de webshop worden uitgelicht. Laat een veld leeg om minder producten te tonen; laat alles leeg om automatisch de drie nieuwste producten te tonen.', '3ducation' ); ?></p>

		<?php if ( ! $has_wc ) : ?>
			<div class="notice notice-warning"><p><?php echo esc_html__( 'WooCommerce is niet actief, dus er zijn geen producten om te kiezen.', '3ducation' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_spotlights' ); ?>
			<table class="form-table" role="presentation">
				<?php
				for ( $i = 0; $i < 3; $i++ ) :
					$id    = (int) $ids[ $i ];
					$label = '';
					if ( $id && $has_wc ) {
						$product = wc_get_product( $id );
						if ( $product ) {
							$label = wp_strip_all_tags( $product->get_formatted_name() );
						}
					}
					?>
					<tr>
						<th scope="row"><label for="tds-<?php echo esc_attr( $i ); ?>"><?php printf( esc_html__( 'Product %d', '3ducation' ), (int) $i + 1 ); ?></label></th>
						<td>
							<select
								id="tds-<?php echo esc_attr( $i ); ?>"
								class="wc-product-search"
								style="width:400px;"
								name="threeducation_spotlights[<?php echo esc_attr( $i ); ?>]"
								data-placeholder="<?php echo esc_attr__( 'Zoek een product…', '3ducation' ); ?>"
								data-action="woocommerce_json_search_products_and_variations"
								data-allow_clear="true">
								<?php if ( $id && '' !== $label ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" selected="selected"><?php echo esc_html( $label ); ?></option>
								<?php endif; ?>
							</select>
						</td>
					</tr>
				<?php endfor; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* ------------------------------------------------------------------ *
 * Uitgelichte producten per categorie (product_cat term meta)
 *
 * Elke productcategorie kan drie eigen uitgelichte producten kiezen op het
 * bewerkscherm van de categorie (Producten → Categorieën). Zo tonen we op een
 * categorie-archief de meest relevante toppers voor díe categorie — handig om
 * bijvoorbeeld het ideale starterspakket voor scholen of een topfilament voor
 * thuis vooraan te zetten. Zijn er geen producten gekozen, dan valt de webshop
 * in cascade terug: eerst op de producten die met WooCommerce's ⭐-ster als
 * "Uitgelicht" zijn gemarkeerd én in deze categorie zitten, dan op de globale
 * selectie (Instellingen → Uitgelichte producten), en ten slotte op de nieuwste
 * producten — zo staat de spotlight-strip nooit leeg. De handmatige keuze wordt
 * opgeslagen in term meta `threeducation_spotlights`.
 * ------------------------------------------------------------------ */

/** De per-categorie gekozen product-ID's (max drie, alleen geldige ints). */
function threeducation_category_spotlight_ids( $term_id ) {
	$ids = get_term_meta( (int) $term_id, 'threeducation_spotlights', true );
	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	return array_slice( $ids, 0, 3 );
}

/**
 * De product-ID's die met WooCommerce's ⭐-ster als "Uitgelicht" zijn gemarkeerd
 * én in de gegeven categorie vallen. Max drie, op sorteervolgorde (menu_order)
 * zodat de beheerder de volgorde kan sturen. Leeg als WooCommerce ontbreekt of
 * de categorie geen sterproducten heeft.
 *
 * @param int $term_id Term-ID van de productcategorie.
 * @return int[]
 */
function threeducation_category_featured_ids( $term_id ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$term = get_term( (int) $term_id, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) ) {
		return array();
	}
	$ids = wc_get_products(
		array(
			'status'     => 'publish',
			'visibility' => 'visible',
			'featured'   => true,
			'category'   => array( $term->slug ),
			'limit'      => 3,
			'orderby'    => 'menu_order',
			'order'      => 'ASC',
			'return'     => 'ids',
		)
	);
	return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
}

/**
 * Bepaal de uitgelichte producten voor één categorie, in cascade:
 *   1. de eigen keuze van de categorie (term meta) — precieze, geordende controle;
 *   2. anders de "Uitgelicht"-sterproducten (⭐) uit deze categorie — zo kan een
 *      beheerder de vertrouwde sterknop gebruiken zonder de custom velden te openen;
 *   3. anders de globale spotlight-selectie (die zelf terugvalt op de nieuwste
 *      producten).
 * Elke stap wordt door dezelfde resolver gehaald, dus zichtbaarheidsvensters en
 * publicatiestatus blijven overal gerespecteerd.
 *
 * @param int $term_id Term-ID van de productcategorie.
 * @return WC_Product[]
 */
function threeducation_get_category_spotlight_products( $term_id ) {
	// 1. Handmatig gekozen producten voor deze categorie.
	$out = threeducation_resolve_spotlight_products( threeducation_category_spotlight_ids( $term_id ) );
	if ( ! empty( $out ) ) {
		return $out;
	}

	// 2. WooCommerce "Uitgelicht" (ster) ∩ deze categorie.
	$out = threeducation_resolve_spotlight_products( threeducation_category_featured_ids( $term_id ) );
	if ( ! empty( $out ) ) {
		return $out;
	}

	// Geen terugval op globale spotlights op een categoriepagina: toon de strook
	// enkel wanneer er relevante uitgelichte producten voor deze categorie zijn.
	return array();
}

/** Laad WooCommerce's zoekbare product-<select> op het categorie-bewerkscherm. */
function threeducation_cat_spotlights_admin_assets( $hook ) {
	if ( ! in_array( $hook, array( 'term.php', 'edit-tags.php' ), true ) ) {
		return;
	}
	$taxonomy = isset( $_REQUEST['taxonomy'] ) ? sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check, no data mutated.
	if ( 'product_cat' !== $taxonomy || ! function_exists( 'WC' ) ) {
		return;
	}
	wp_enqueue_script( 'wc-enhanced-select' );
	wp_enqueue_style( 'woocommerce_admin_styles' );
	wp_enqueue_style( 'select2' );
}
add_action( 'admin_enqueue_scripts', 'threeducation_cat_spotlights_admin_assets' );

/** Render drie zoekbare product-selects, voorgevuld met de huidige keuze. */
function threeducation_cat_spotlights_selects( $ids ) {
	$ids    = array_pad( array_slice( array_map( 'absint', (array) $ids ), 0, 3 ), 3, 0 );
	$has_wc = function_exists( 'wc_get_product' );
	for ( $i = 0; $i < 3; $i++ ) {
		$id    = (int) $ids[ $i ];
		$label = '';
		if ( $id && $has_wc ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$label = wp_strip_all_tags( $product->get_formatted_name() );
			}
		}
		echo '<p style="margin:0 0 8px;">';
		printf(
			'<select id="tds-cat-%1$d" class="wc-product-search" style="width:400px;max-width:100%%;" name="threeducation_cat_spotlights[%1$d]" data-placeholder="%2$s" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">',
			(int) $i,
			esc_attr__( 'Zoek een product…', '3ducation' )
		);
		if ( $id && '' !== $label ) {
			printf( '<option value="%d" selected="selected">%s</option>', $id, esc_html( $label ) );
		}
		echo '</select></p>';
	}
}

/** Veld op het "categorie toevoegen"-scherm. */
function threeducation_cat_spotlights_add_field() {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	?>
	<div class="form-field">
		<label><?php esc_html_e( 'Uitgelichte producten (deze categorie)', '3ducation' ); ?></label>
		<?php threeducation_cat_spotlights_selects( array() ); ?>
		<p class="description"><?php esc_html_e( 'Kies tot drie producten die bovenaan deze categorie worden uitgelicht. Laat alles leeg om automatisch de globale selectie (Instellingen → Uitgelichte producten) te gebruiken.', '3ducation' ); ?></p>
	</div>
	<?php
}
add_action( 'product_cat_add_form_fields', 'threeducation_cat_spotlights_add_field' );

/** Veld op het "categorie bewerken"-scherm. */
function threeducation_cat_spotlights_edit_field( $term ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$ids = threeducation_category_spotlight_ids( $term->term_id );
	?>
	<tr class="form-field">
		<th scope="row"><label><?php esc_html_e( 'Uitgelichte producten (deze categorie)', '3ducation' ); ?></label></th>
		<td>
			<?php threeducation_cat_spotlights_selects( $ids ); ?>
			<p class="description"><?php esc_html_e( 'Kies tot drie producten die bovenaan deze categorie worden uitgelicht. Laat alles leeg om automatisch de globale selectie (Instellingen → Uitgelichte producten) te gebruiken.', '3ducation' ); ?></p>
		</td>
	</tr>
	<?php
}
add_action( 'product_cat_edit_form_fields', 'threeducation_cat_spotlights_edit_field' );

/**
 * Sla de per-categorie keuze op als term meta. De core term-controller heeft de
 * nonce (add-tag / update-tag_{id}) al gecontroleerd voordat deze hooks vuren;
 * hier checken we nog de capability en saniteren we de invoer (max drie unieke
 * positieve ints, hergebruik van de globale sanitizer). Een lege keuze wissen we,
 * zodat de terugval naar de globale selectie schoon werkt.
 */
function threeducation_save_cat_spotlights( $term_id ) {
	if ( ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}
	if ( ! isset( $_POST['threeducation_cat_spotlights'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- core term controller already verified the nonce before this hook fires.
		return;
	}
	$ids = threeducation_spotlights_sanitize( wp_unslash( $_POST['threeducation_cat_spotlights'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( empty( $ids ) ) {
		delete_term_meta( $term_id, 'threeducation_spotlights' );
	} else {
		update_term_meta( $term_id, 'threeducation_spotlights', $ids );
	}
}
add_action( 'created_product_cat', 'threeducation_save_cat_spotlights' );
add_action( 'edited_product_cat', 'threeducation_save_cat_spotlights' );

/* ------------------------------------------------------------------ *
 * Ingekorte "Beschrijving"-kolom (Producten → Categorieën)
 *
 * Onze categoriebeschrijvingen zijn volledige markdown-teksten (met ###-koppen
 * enz.), die door Parsedown op het archief worden gerenderd. WordPress' eigen
 * "Beschrijving"-kolom in de categorielijst dumpt die ruwe tekst integraal in de
 * cel, wat de lijst onleesbaar maakt. De kernkolom kent geen inkort-optie, dus
 * we vervangen hem door een eigen kolom die de markdown strippen en tot ~15
 * woorden inkort. Alleen de admin-lijst verandert; de front-end blijft ongemoeid.
 * ------------------------------------------------------------------ */

/** Vervang de kern-kolom "description" door onze ingekorte variant (zelfde plek/label). */
function threeducation_cat_description_column( $columns ) {
	if ( ! isset( $columns['description'] ) ) {
		return $columns;
	}
	$new = array();
	foreach ( $columns as $key => $label ) {
		if ( 'description' === $key ) {
			$new['threeducation_short_description'] = $label; // hergebruik het "Beschrijving"-label.
		} else {
			$new[ $key ] = $label;
		}
	}
	return $new;
}
add_filter( 'manage_edit-product_cat_columns', 'threeducation_cat_description_column' );

/** Render de ingekorte, van markdown ontdane beschrijving (~15 woorden). */
function threeducation_cat_description_column_content( $content, $column_name, $term_id ) {
	if ( 'threeducation_short_description' !== $column_name ) {
		return $content;
	}
	$term = get_term( (int) $term_id, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) || '' === trim( (string) $term->description ) ) {
		return '';
	}
	$text = wp_strip_all_tags( $term->description );
	$text = preg_replace( '/[#*_>`~\[\]()]+/', '', $text ); // strip veelvoorkomende markdown-tekens.
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );     // koppen/regeleindes samentrekken tot één stroom.
	return esc_html( wp_trim_words( $text, 15, '…' ) );
}
add_filter( 'manage_product_cat_custom_column', 'threeducation_cat_description_column_content', 10, 3 );

/**
 * Geef de kolom een expliciete breedte. Admin-lijsten zijn table-layout:fixed en
 * core's breedteregels hangen aan `.column-description`; door de kolom te
 * hernoemen vielen die weg, waardoor de cel dichtklapte en de tekst één letter
 * per regel afbrak. Eén regel met ellipsis houdt de lijst leesbaar.
 */
function threeducation_cat_admin_column_css() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-product_cat' !== $screen->id ) {
		return;
	}
	echo '<style>
		.wp-list-table th.column-threeducation_short_description,
		.wp-list-table td.column-threeducation_short_description { width: 30%; }
		.wp-list-table td.column-threeducation_short_description {
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	</style>' . "\n";
}
add_action( 'admin_head', 'threeducation_cat_admin_column_css' );

/* ------------------------------------------------------------------ *
 * Product trust badges (Settings → Vertrouwensbadges)
 *
 * The three reassurance badges shown next to the Add-to-Cart button (rendered
 * by patterns/product-trust.php). Each slot's icon and brand accent are fixed
 * by design; only the title + description are editable here. An empty field
 * falls back to that slot's default text, so the strip always shows three badges.
 * Stored in option `threeducation_trust_badges`.
 * ------------------------------------------------------------------ */

/**
 * The three badge slots with their fixed icon + accent and default copy.
 * The SVG markup is theme-controlled (not user input), so it is echoed as-is.
 *
 * @return array[]
 */
function threeducation_trust_badge_defaults() {
	return array(
		array(
			'accent' => 'magenta',
			'icon'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
			'title'  => __( 'Lokale support', '3ducation' ),
			'text'   => __( 'Advies en herstelling vanuit Vlaanderen', '3ducation' ),
		),
		array(
			'accent' => 'cyan',
			'icon'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
			'title'  => __( 'Vooraf gemonteerd', '3ducation' ),
			'text'   => __( 'Optioneel klaar-om-te-printen geleverd', '3ducation' ),
		),
		array(
			'accent' => 'amber',
			'icon'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15a5 5 0 1 0-5-5"/><circle cx="12" cy="10" r="1"/><path d="M8.5 20.5 12 15l3.5 5.5L12 19Z"/></svg>',
			'title'  => __( 'Officieel verkooppunt', '3ducation' ),
			'text'   => __( '[Merk] partner, echte garantie', '3ducation' ),
		),
	);
}

/**
 * Resolve the three badges: saved title/text where present, defaults otherwise.
 *
 * @return array[]
 */
function threeducation_trust_badges() {
	$defaults = threeducation_trust_badge_defaults();
	$saved    = get_option( 'threeducation_trust_badges', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$badges = array();
	foreach ( $defaults as $i => $badge ) {
		if ( isset( $saved[ $i ]['title'] ) && '' !== trim( (string) $saved[ $i ]['title'] ) ) {
			$badge['title'] = trim( (string) $saved[ $i ]['title'] );
		}
		if ( isset( $saved[ $i ]['text'] ) && '' !== trim( (string) $saved[ $i ]['text'] ) ) {
			$badge['text'] = trim( (string) $saved[ $i ]['text'] );
		}
		$badges[] = $badge;
	}
	return $badges;
}

/** Register the trust-badges option with the Settings API. */
function threeducation_trust_badges_register_settings() {
	register_setting(
		'threeducation_trust_badges',
		'threeducation_trust_badges',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_trust_badges_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'threeducation_trust_badges_register_settings' );

/** Sanitize the submitted badge titles/descriptions (three slots, plain text). */
function threeducation_trust_badges_sanitize( $input ) {
	$out = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$out[ $i ] = array(
			'title' => isset( $input[ $i ]['title'] ) ? sanitize_text_field( wp_unslash( $input[ $i ]['title'] ) ) : '',
			'text'  => isset( $input[ $i ]['text'] ) ? sanitize_text_field( wp_unslash( $input[ $i ]['text'] ) ) : '',
		);
	}
	return $out;
}

/** Add the settings screen under the Settings menu. */
function threeducation_trust_badges_admin_menu() {
	add_options_page(
		__( 'Vertrouwensbadges', '3ducation' ),
		__( 'Vertrouwensbadges', '3ducation' ),
		'manage_options',
		'threeducation-trust-badges',
		'threeducation_trust_badges_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_trust_badges_admin_menu' );

/** Render the settings screen: title + description for each of the three badges. */
function threeducation_trust_badges_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$badges   = threeducation_trust_badges();
	$swatches = array(
		'magenta' => '#e6186c',
		'cyan'    => '#0fb1bf',
		'amber'   => '#f7941e',
	);
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Vertrouwensbadges', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'Bewerk de drie vertrouwensbadges die naast de “In winkelwagen”-knop op productpagina’s verschijnen. Het pictogram en de kleur per badge liggen vast; laat een veld leeg om de standaardtekst te gebruiken.', '3ducation' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_trust_badges' ); ?>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $badges as $i => $badge ) :
					$swatch = isset( $swatches[ $badge['accent'] ] ) ? $swatches[ $badge['accent'] ] : '#8c8f94';
					?>
					<tr>
						<th scope="row">
							<span style="display:inline-block;width:11px;height:11px;border-radius:50%;vertical-align:baseline;margin-right:6px;background:<?php echo esc_attr( $swatch ); ?>;"></span>
							<?php printf( esc_html__( 'Badge %d', '3ducation' ), (int) $i + 1 ); ?>
						</th>
						<td>
							<p style="margin:0 0 .5rem;">
								<label for="tdt-<?php echo esc_attr( $i ); ?>-title" style="display:block;font-weight:600;"><?php echo esc_html__( 'Titel', '3ducation' ); ?></label>
								<input type="text" id="tdt-<?php echo esc_attr( $i ); ?>-title" class="regular-text"
									name="threeducation_trust_badges[<?php echo esc_attr( $i ); ?>][title]"
									value="<?php echo esc_attr( $badge['title'] ); ?>">
							</p>
							<p style="margin:0;">
								<label for="tdt-<?php echo esc_attr( $i ); ?>-text" style="display:block;font-weight:600;"><?php echo esc_html__( 'Omschrijving', '3ducation' ); ?></label>
								<input type="text" id="tdt-<?php echo esc_attr( $i ); ?>-text" class="regular-text"
									name="threeducation_trust_badges[<?php echo esc_attr( $i ); ?>][text]"
									value="<?php echo esc_attr( $badge['text'] ); ?>">
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * Pre-order integration — "Pre-Orders for WooCommerce" (XootiX).
 *
 * On the single product page the plugin echoes its "Available on {date}" line
 * as bare text on woocommerce_before_add_to_cart_form. Wrap it in our branded
 * .preorder-availability-notice panel (styled in custom.css) so it reads as a
 * deliberate reassurance about dispatch rather than a stray sentence.
 *
 * Uses the plugin's own filter (note the plugin's spelling, "avaiable"). If the
 * plugin is inactive the filter never fires — harmless. Enable the line itself
 * under Pre-Orders → available-date position = single product.
 */
function threeducation_wrap_preorder_available_date( $text ) {
	if ( '' === trim( wp_strip_all_tags( (string) $text ) ) ) {
		return $text;
	}
	return '<p class="preorder-availability-notice">' . $text . '</p>';
}
add_filter( 'preorder_avaiable_date_text', 'threeducation_wrap_preorder_available_date' );

/**
 * Place the pre-order flag ON the product image (single product), matching the
 * Aanbieding (sale) badge. By default the plugin prints it on
 * woocommerce_before_single_product_summary — at the top of the product group,
 * away from the image. We suppress that instance and inject an identical
 * <span class="onsale on-preorder"> inside the product-image-gallery block,
 * where WooCommerce's sale flash sits, so both flags share the same corner.
 */
/**
 * Normalise the single-product sale badge text ("Aanbieding!" -> "Aanbieding")
 * so it matches the shop grid's block sale badge word-for-word.
 */
function threeducation_sale_flash_text( $html ) {
	return '<span class="onsale">' . esc_html__( 'Aanbieding', '3ducation' ) . '</span>';
}
add_filter( 'woocommerce_sale_flash', 'threeducation_sale_flash_text', 20 );

function threeducation_is_single_preorder_product( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return false;
	}
	$id = $product->get_id();
	if ( 'yes' !== get_post_meta( $id, '_is_pre_order', true ) ) {
		return false;
	}
	$date = get_post_meta( $id, '_pre_order_date', true );
	return $date && strtotime( $date ) > time();
}

/**
 * Suppress the plugin's single-product badge (the one printed at the top of the
 * product summary); it is re-rendered inside the gallery instead. The loop/shop
 * badge — same filter, different context — is left untouched.
 */
function threeducation_suppress_single_preorder_badge( $html ) {
	if ( is_product() && doing_action( 'woocommerce_before_single_product_summary' ) ) {
		return '';
	}
	return $html;
}
add_filter( 'woocommerce_preorder_badge', 'threeducation_suppress_single_preorder_badge', 20 );

/**
 * Inject the pre-order flag just inside the product-image-gallery wrapper so it
 * overlays the image exactly like the sale badge.
 */
function threeducation_inject_preorder_badge_in_gallery( $content, $block ) {
	if ( empty( $block['blockName'] ) || 'woocommerce/product-image-gallery' !== $block['blockName'] ) {
		return $content;
	}
	global $product;
	$p = ( $product instanceof WC_Product ) ? $product : wc_get_product( get_queried_object_id() );
	if ( ! threeducation_is_single_preorder_product( $p ) ) {
		return $content;
	}
	$badge = '<span class="onsale on-preorder">' . esc_html( get_option( 'wc_preorders_badge_text', 'Preorder' ) ) . '</span>';
	return preg_replace(
		'/(<div\b[^>]*\bwp-block-woocommerce-product-image-gallery\b[^>]*>)/',
		'$1' . $badge,
		$content,
		1
	);
}
add_filter( 'render_block', 'threeducation_inject_preorder_badge_in_gallery', 10, 2 );

/**
 * Mark pre-order stock lines with an explicit class so CSS keeps them neutral
 * grey (like backorders) instead of green "in stock". The Pre-Orders plugin
 * rewrites the availability text while keeping WooCommerce's "in-stock" class.
 */
function threeducation_preorder_stock_class( $class, $product ) {
	if ( $product instanceof WC_Product && 'yes' === $product->get_meta( '_is_pre_order', true ) ) {
		return trim( $class . ' is-preorder' );
	}
	return $class;
}
add_filter( 'woocommerce_get_availability_class', 'threeducation_preorder_stock_class', 20, 2 );

/**
 * Add a short explanatory line under the "Beschikbaar via nabestelling" stock
 * pill on the product page (works for simple products and variations).
 */
function threeducation_backorder_stock_note( $html, $product ) {
	if ( '' === $html || false === strpos( $html, 'available-on-backorder' ) ) {
		return $html;
	}
	$note = '<p class="stock-note">' . esc_html__( 'Dit product wordt besteld bij de leverancier.', '3ducation' ) . '</p>';
	return $html . $note;
}
add_filter( 'woocommerce_get_stock_html', 'threeducation_backorder_stock_note', 20, 2 );

/* ------------------------------------------------------------------ *
 * Product visibility window — show a product only between two dates
 *
 * Adds "Zichtbaar vanaf" / "Zichtbaar tot" date fields to each product
 * (Product data → Algemeen). Outside that window the product is FULLY hidden:
 * dropped from the shop grid, search and Store API (AJAX filter) results, its
 * single page 404s, and it can't be added to the cart. Shop managers
 * (edit_products capability) always see everything so they can preview/manage.
 *
 * Dates are inclusive and compared as site-local Y-m-d strings; an empty field
 * means "no bound on that side". Empty values are deleted (never stored as ''),
 * so the out-of-window query can rely on key existence + a non-empty value.
 * ------------------------------------------------------------------ */

/**
 * Render the two date inputs in the General product-data tab.
 */
function threeducation_visibility_fields() {
	echo '<div class="options_group">';
	woocommerce_wp_text_input( array(
		'id'          => '_visible_from',
		'label'       => __( 'Zichtbaar vanaf', '3ducation' ),
		'description' => __( 'Laat leeg voor geen startdatum. Vóór deze datum is het product volledig verborgen.', '3ducation' ),
		'desc_tip'    => true,
		'type'        => 'date',
	) );
	woocommerce_wp_text_input( array(
		'id'          => '_visible_until',
		'label'       => __( 'Zichtbaar tot', '3ducation' ),
		'description' => __( 'Laat leeg voor geen einddatum. Ná deze datum is het product volledig verborgen.', '3ducation' ),
		'desc_tip'    => true,
		'type'        => 'date',
	) );
	echo '</div>';
}
add_action( 'woocommerce_product_options_general_product_data', 'threeducation_visibility_fields' );

/**
 * Persist the fields (CRUD hook). Keep only valid Y-m-d values; delete the meta
 * when empty so an empty string is never mistaken for an ancient date.
 */
function threeducation_visibility_save( $product ) {
	foreach ( array( '_visible_from', '_visible_until' ) as $key ) {
		$val = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		if ( $val && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
			$product->update_meta_data( $key, $val );
		} else {
			$product->delete_meta_data( $key );
		}
	}
}
add_action( 'woocommerce_admin_process_product_object', 'threeducation_visibility_save' );

/**
 * Render a markdown string to HTML via the vendored Parsedown (inc/Parsedown.php).
 *
 * Used for the SEO-rich product-category descriptions (see the category-intro
 * pattern). Category descriptions are authored by trusted admins, so raw HTML in
 * the source is allowed. Falls back to wpautop() if Parsedown is not present yet,
 * so nothing fatals before the library is added.
 */
function threeducation_render_markdown( $markdown ) {
	$markdown = trim( (string) $markdown );
	if ( '' === $markdown ) {
		return '';
	}

	$parsedown_file = get_theme_file_path( 'inc/Parsedown.php' );
	if ( ! class_exists( 'Parsedown' ) && is_readable( $parsedown_file ) ) {
		require_once $parsedown_file;
	}

	if ( class_exists( 'Parsedown' ) ) {
		static $parser = null;
		if ( null === $parser ) {
			$parser = new Parsedown();
			$parser->setBreaksEnabled( true );
		}
		return $parser->text( $markdown );
	}

	// Parsedown not installed yet — keep the page working with plain paragraphs.
	return wpautop( wp_kses_post( $markdown ) );
}

/**
 * True when today falls inside a product's visibility window (or it has none).
 */
function threeducation_product_in_window( $product_id ) {
	$from  = get_post_meta( $product_id, '_visible_from', true );
	$until = get_post_meta( $product_id, '_visible_until', true );
	if ( empty( $from ) && empty( $until ) ) {
		return true;
	}
	$today = current_time( 'Y-m-d' );
	if ( ! empty( $from ) && $today < $from ) {
		return false;
	}
	if ( ! empty( $until ) && $today > $until ) {
		return false;
	}
	return true;
}

/**
 * IDs of products currently OUTSIDE their window. Direct SQL (no WP_Query, so it
 * can't recurse through pre_get_posts); memoised per request and cached per day.
 */
function threeducation_hidden_product_ids() {
	static $ids = null;
	if ( null !== $ids ) {
		return $ids;
	}
	$today = current_time( 'Y-m-d' );
	$cache = get_transient( 'threeducation_hidden_products' );
	if ( is_array( $cache ) && isset( $cache['day'] ) && $cache['day'] === $today ) {
		$ids = $cache['ids'];
		return $ids;
	}
	global $wpdb;
	$rows = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
		 WHERE p.post_type = 'product'
		   AND ( ( m.meta_key = '_visible_from'  AND m.meta_value <> '' AND m.meta_value > %s )
		      OR ( m.meta_key = '_visible_until' AND m.meta_value <> '' AND m.meta_value < %s ) )",
		$today,
		$today
	) );
	$ids = array_map( 'intval', $rows );
	set_transient( 'threeducation_hidden_products', array( 'day' => $today, 'ids' => $ids ), DAY_IN_SECONDS );
	return $ids;
}

/**
 * Flush the cache whenever a product is saved so window edits take effect at once.
 */
function threeducation_clear_hidden_cache() {
	delete_transient( 'threeducation_hidden_products' );
}
add_action( 'woocommerce_update_product', 'threeducation_clear_hidden_cache' );
add_action( 'woocommerce_new_product', 'threeducation_clear_hidden_cache' );

/**
 * Exclude out-of-window products from front-end product queries — the shop grid,
 * category/tag archives, search, and the Store API (its internal WP_Query fires
 * pre_get_posts too). Managers are exempt so they can still browse/manage.
 */
function threeducation_filter_product_queries( $query ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	if ( current_user_can( 'edit_products' ) ) {
		return;
	}
	$pt         = $query->get( 'post_type' );
	$is_product = ( 'product' === $pt )
		|| ( is_array( $pt ) && in_array( 'product', $pt, true ) )
		|| ( empty( $pt ) && ( $query->is_post_type_archive( 'product' ) || $query->is_tax( get_object_taxonomies( 'product' ) ) ) );
	if ( ! $is_product ) {
		return;
	}
	$hidden = threeducation_hidden_product_ids();
	if ( empty( $hidden ) ) {
		return;
	}
	$existing = (array) $query->get( 'post__not_in' );
	$query->set( 'post__not_in', array_values( array_unique( array_merge( $existing, $hidden ) ) ) );
}
add_action( 'pre_get_posts', 'threeducation_filter_product_queries' );

/**
 * 404 the single product page when it is out of window (non-managers only).
 */
function threeducation_404_hidden_product() {
	if ( ! is_product() || current_user_can( 'edit_products' ) ) {
		return;
	}
	if ( ! threeducation_product_in_window( get_queried_object_id() ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
add_action( 'template_redirect', 'threeducation_404_hidden_product' );

/**
 * Belt-and-braces: make an out-of-window product non-purchasable and reject a
 * direct add-to-cart, in case one is reached outside the normal catalog path.
 */
function threeducation_purchasable_window( $purchasable, $product ) {
	if ( current_user_can( 'edit_products' ) ) {
		return $purchasable;
	}
	return $purchasable && threeducation_product_in_window( $product->get_id() );
}
add_filter( 'woocommerce_is_purchasable', 'threeducation_purchasable_window', 10, 2 );

function threeducation_add_to_cart_window( $passed, $product_id ) {
	if ( current_user_can( 'edit_products' ) ) {
		return $passed;
	}
	if ( ! threeducation_product_in_window( $product_id ) ) {
		wc_add_notice( __( 'Dit product is momenteel niet beschikbaar.', '3ducation' ), 'error' );
		return false;
	}
	return $passed;
}
add_filter( 'woocommerce_add_to_cart_validation', 'threeducation_add_to_cart_window', 10, 2 );

/**
 * Keep hidden products out of the "related products" strip as well.
 */
function threeducation_filter_related_products( $related ) {
	if ( current_user_can( 'edit_products' ) ) {
		return $related;
	}
	return array_values( array_diff( (array) $related, threeducation_hidden_product_ids() ) );
}
add_filter( 'woocommerce_related_products', 'threeducation_filter_related_products', 10, 1 );

/**
 * Admin Products list: a "Zichtbaarheid" column that summarises each product's
 * visibility window at a glance — an "Actief" / "Ingepland" / "Verlopen" badge
 * plus the date range — so scheduled products are scannable without opening each.
 */
function threeducation_visibility_admin_column( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'price' === $key ) {
			$new['visibility_window'] = __( 'Zichtbaarheid', '3ducation' );
		}
	}
	if ( ! isset( $new['visibility_window'] ) ) {
		$new['visibility_window'] = __( 'Zichtbaarheid', '3ducation' );
	}
	return $new;
}
add_filter( 'manage_edit-product_columns', 'threeducation_visibility_admin_column' );

function threeducation_visibility_admin_column_content( $column, $post_id ) {
	if ( 'visibility_window' !== $column ) {
		return;
	}
	$from  = get_post_meta( $post_id, '_visible_from', true );
	$until = get_post_meta( $post_id, '_visible_until', true );

	if ( empty( $from ) && empty( $until ) ) {
		echo '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'Altijd zichtbaar', '3ducation' ) . '</span>';
		return;
	}

	$fmt   = get_option( 'date_format' );
	$today = current_time( 'Y-m-d' );

	// Status badge — muted admin tints (wp-admin chrome, not front-end theme).
	if ( ! empty( $from ) && $today < $from ) {
		$label = __( 'Ingepland', '3ducation' );
		$bg    = '#fcf0e0';
		$fg    = '#8a5300';
	} elseif ( ! empty( $until ) && $today > $until ) {
		$label = __( 'Verlopen', '3ducation' );
		$bg    = '#e9e9ec';
		$fg    = '#646970';
	} else {
		$label = __( 'Actief', '3ducation' );
		$bg    = '#e3f4ef';
		$fg    = '#0a7a66';
	}

	if ( ! empty( $from ) && ! empty( $until ) ) {
		$range = date_i18n( $fmt, strtotime( $from ) ) . ' &ndash; ' . date_i18n( $fmt, strtotime( $until ) );
	} elseif ( ! empty( $from ) ) {
		/* translators: %s: date */
		$range = sprintf( __( 'vanaf %s', '3ducation' ), date_i18n( $fmt, strtotime( $from ) ) );
	} else {
		/* translators: %s: date */
		$range = sprintf( __( 'tot %s', '3ducation' ), date_i18n( $fmt, strtotime( $until ) ) );
	}

	printf(
		'<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:600;line-height:1.6;background:%1$s;color:%2$s;">%3$s</span><br><span style="color:#50575e;font-size:12px;">%4$s</span>',
		esc_attr( $bg ),
		esc_attr( $fg ),
		esc_html( $label ),
		wp_kses( $range, array() )
	);
}
add_action( 'manage_product_posts_custom_column', 'threeducation_visibility_admin_column_content', 10, 2 );

/**
 * Productlijst in wp-admin: laat de kolommen naar hun inhoud meten.
 *
 * WordPress zet de lijsttabel op table-layout:fixed. WooCommerce geeft
 * Naam/SKU/Categorieën/Tags/Datum een percentage-breedte en Voorraad/Prijs
 * een vaste breedte (ch); plugins (MonsterInsights "Views", PPOM, SureRank
 * "SEO Checks") voegen nog kolommen met vaste breedte toe. Zodra de som van
 * die vaste breedtes de tabel vult, knijpt Chrome eerst de
 * percentage-kolommen dicht — vandaar productnamen en categorieën die
 * letter per letter afbreken terwijl de pluginkolommen hun ruimte houden.
 *
 * Met table-layout:auto verdeelt de browser de breedte naar inhoud: de
 * naamkolom krijgt weer ruimte, koppen blijven op één regel en smalle
 * kolommen (ster, type) worden niet breder dan nodig. Alleen boven de
 * 782px-grens van WordPress, daaronder toont core de lijst gestapeld.
 * Past de tabel dan nog niet (smal scherm, veel kolommen), dan scrolt
 * alleen de tabel horizontaal: een klein script wikkelt hem in een div met
 * overflow-x. Zo blijft het beheermenu links staan in plaats van mee weg te
 * scrollen. Het kader is position:relative: de tabel zit vol absoluut
 * gepositioneerde .screen-reader-text-spans (sorteerkoppen, ster, labels)
 * die anders aan #wpbody hangen en de hele pagina toch nog breder maken
 * dan het venster. Niet op #posts-filter zetten: dat formulier wordt dan een block
 * formatting context die naast de links-zwevende statuslinks gaat staan,
 * waardoor de hele lijst naar rechts schuift (v0.18.27-fout).
 * Scoped op de Productenlijst; de kolom "Zichtbaarheid" krijgt hier ook
 * haar breedte.
 */
function threeducation_products_list_admin_css() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-product' !== $screen->id ) {
		return;
	}
	echo '<style>
		@media (min-width: 783px) {
			.post-type-product table.wp-list-table.posts { table-layout: auto !important; }
			.post-type-product table.wp-list-table.posts thead th,
			.post-type-product table.wp-list-table.posts tfoot th { white-space: nowrap; }
			.post-type-product table.wp-list-table .column-name { min-width: 16em; }
			.post-type-product table.wp-list-table .column-sku { min-width: 7em; }
			.post-type-product table.wp-list-table .column-price { min-width: 7em; width: auto; }
			.post-type-product table.wp-list-table .column-is_in_stock { min-width: 8em; width: auto; }
			.post-type-product table.wp-list-table .column-product_cat,
			.post-type-product table.wp-list-table .column-product_tag { min-width: 8em; width: auto !important; }
			.post-type-product table.wp-list-table .column-date { min-width: 9em; }
			.post-type-product table.wp-list-table .column-visibility_window { min-width: 9em; }
			.post-type-product .threeducation-tabel-scroll { overflow-x: auto; clear: both; position: relative; }
		}
	</style>
	<script>
	document.addEventListener( "DOMContentLoaded", function () {
		var tabel = document.querySelector( ".post-type-product table.wp-list-table.posts" );
		if ( ! tabel || tabel.parentNode.classList.contains( "threeducation-tabel-scroll" ) ) {
			return;
		}
		var wikkel = document.createElement( "div" );
		wikkel.className = "threeducation-tabel-scroll";
		tabel.parentNode.insertBefore( wikkel, tabel );
		wikkel.appendChild( tabel );
	} );
	</script>' . "\n";
}
add_action( 'admin_head', 'threeducation_products_list_admin_css' );

/**
 * Admin Products list: a "Gewicht"-filter (Alle / Zonder gewicht / Met gewicht).
 * bpost rekent verzendkosten op gewicht, dus een product zonder gewicht valt
 * stilzwijgend in het goedkoopste tarief. Met dit filter werk je die lijst
 * af zonder elk product te openen. Virtuele producten (workshops, bonnen)
 * worden niet verzonden en tellen dus niet mee als "zonder gewicht"; staat een
 * workshop hier toch tussen, dan is die niet als virtueel aangevinkt en
 * betaalt de klant er verzendkosten op — vink "Virtueel" aan.
 */
function threeducation_weight_admin_filter( $post_type ) {
	if ( 'product' !== $post_type ) {
		return;
	}
	$current = isset( $_GET['3du_weight'] ) ? sanitize_key( wp_unslash( $_GET['3du_weight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$options = array(
		''     => __( 'Alle gewichten', '3ducation' ),
		'none' => __( 'Zonder gewicht', '3ducation' ),
		'has'  => __( 'Met gewicht', '3ducation' ),
	);
	echo '<select name="3du_weight" id="3du_weight">';
	foreach ( $options as $value => $label ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $value ),
			selected( $current, $value, false ),
			esc_html( $label )
		);
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'threeducation_weight_admin_filter' );

function threeducation_weight_admin_filter_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
		return;
	}
	$mode = isset( $_GET['3du_weight'] ) ? sanitize_key( wp_unslash( $_GET['3du_weight'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'none' !== $mode && 'has' !== $mode ) {
		return;
	}

	// "Geen gewicht" = meta ontbreekt, leeg, of 0 — WooCommerce behandelt die
	// drie gevallen allemaal als "geen gewicht" bij het berekenen van verzending.
	$no_weight = array(
		'relation' => 'OR',
		array( 'key' => '_weight', 'compare' => 'NOT EXISTS' ),
		array( 'key' => '_weight', 'value' => array( '', '0' ), 'compare' => 'IN' ),
	);
	$not_virtual = array(
		'relation' => 'OR',
		array( 'key' => '_virtual', 'compare' => 'NOT EXISTS' ),
		array( 'key' => '_virtual', 'value' => 'yes', 'compare' => '!=' ),
	);

	if ( 'none' === $mode ) {
		$clause = array( 'relation' => 'AND', $no_weight, $not_virtual );
		// PW-cadeaubon: het bedrag zit in virtuele variaties, dus het
		// hoofdproduct zonder gewicht is geen probleem — niet tonen.
		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = array(
			'taxonomy' => 'product_type',
			'field'    => 'slug',
			'terms'    => array( 'pw-gift-card' ),
			'operator' => 'NOT IN',
		);
		$query->set( 'tax_query', $tax_query );
	} else {
		$clause = array(
			array( 'key' => '_weight', 'value' => array( '', '0' ), 'compare' => 'NOT IN' ),
		);
	}

	$meta_query = (array) $query->get( 'meta_query' );
	if ( empty( $meta_query ) ) {
		$meta_query = array( $clause );
	} else {
		$meta_query = array( 'relation' => 'AND', $meta_query, $clause );
	}
	$query->set( 'meta_query', $meta_query );
}
add_action( 'pre_get_posts', 'threeducation_weight_admin_filter_query', 20 );

/**
 * Resolve a product's visibility-window status for admin display.
 * Returns null when the product has no window (always visible), else an array
 * of { key: active|scheduled|expired, label, range }.
 */
function threeducation_visibility_status( $product_id ) {
	$from  = get_post_meta( $product_id, '_visible_from', true );
	$until = get_post_meta( $product_id, '_visible_until', true );
	if ( empty( $from ) && empty( $until ) ) {
		return null;
	}
	$fmt   = get_option( 'date_format' );
	$today = current_time( 'Y-m-d' );

	if ( ! empty( $from ) && $today < $from ) {
		$key = 'scheduled';
		$label = __( 'Ingepland', '3ducation' );
	} elseif ( ! empty( $until ) && $today > $until ) {
		$key = 'expired';
		$label = __( 'Verlopen', '3ducation' );
	} else {
		$key = 'active';
		$label = __( 'Actief', '3ducation' );
	}

	if ( ! empty( $from ) && ! empty( $until ) ) {
		$range = date_i18n( $fmt, strtotime( $from ) ) . ' &ndash; ' . date_i18n( $fmt, strtotime( $until ) );
	} elseif ( ! empty( $from ) ) {
		/* translators: %s: date */
		$range = sprintf( __( 'vanaf %s', '3ducation' ), date_i18n( $fmt, strtotime( $from ) ) );
	} else {
		/* translators: %s: date */
		$range = sprintf( __( 'tot %s', '3ducation' ), date_i18n( $fmt, strtotime( $until ) ) );
	}

	return array( 'key' => $key, 'label' => $label, 'range' => $range );
}

/**
 * Show the visibility-window status inside the Publiceren (submit) box on the
 * product edit screen — right next to WordPress' own Status/Zichtbaarheid lines
 * — so it's obvious when a product is currently hidden from visitors. (Core's
 * Status/Zichtbaarheid stay Gepubliceerd/Openbaar: this window is a runtime
 * overlay, not a post-status change.)
 */
function threeducation_visibility_submitbox() {
	global $post;
	if ( ! $post || 'product' !== $post->post_type ) {
		return;
	}
	$status = threeducation_visibility_status( $post->ID );

	echo '<div class="misc-pub-section" style="border-top:1px solid #dcdcde;">';
	echo '<span class="dashicons dashicons-visibility" style="color:#8c8f94;vertical-align:middle;"></span> ';

	if ( null === $status ) {
		echo esc_html__( 'Zichtbaarheidsvenster: altijd zichtbaar', '3ducation' );
	} else {
		$colors = array(
			'active'    => '#0a7a66',
			'scheduled' => '#8a5300',
			'expired'   => '#b32d2e',
		);
		printf(
			'%1$s: <strong style="color:%2$s">%3$s</strong><br><span style="margin-left:24px;color:#50575e;">%4$s</span>',
			esc_html__( 'Zichtbaarheidsvenster', '3ducation' ),
			esc_attr( $colors[ $status['key'] ] ),
			esc_html( $status['label'] ),
			wp_kses( $status['range'], array() )
		);
		if ( 'active' !== $status['key'] ) {
			echo '<br><span style="margin-left:24px;color:#b32d2e;font-style:italic;">'
				. esc_html__( 'Nu verborgen voor bezoekers.', '3ducation' ) . '</span>';
		}
	}
	echo '</div>';
}
add_action( 'post_submitbox_misc_actions', 'threeducation_visibility_submitbox' );

/**
 * ------------------------------------------------------------------
 * Intake forms — contact / service / workshops
 *
 * The three intake patterns (contact-form, service-intake, workshops-intake)
 * POST to admin-post.php; this handler validates (nonce + honeypot), e-mails the
 * submission to the shop and redirects back with a success/error flag — no form
 * plugin needed, the hand-styled markup stays. Delivery uses wp_mail(): FluentSMTP
 * handles delivery on the live host. Each form type mails its own address (see the
 * `recipient` key below); the `threeducation_intake_recipient` filter still wins.
 * ------------------------------------------------------------------
 */

/**
 * Field map per form type: POST key => label (order sets the e-mail order).
 * `recipient` is the address the form mails; `attachments` flags the service
 * form's photo/video uploads.
 *
 * @return array
 */
function threeducation_intake_config() {
	return array(
		'contact'   => array(
			'subject'   => __( 'Nieuw contactbericht', '3ducation' ),
			'anchor'    => 'contact-form',
			'recipient' => 'info@3ducation.be',
			'fields'    => array(
				'name'    => __( 'Naam', '3ducation' ),
				'email'   => __( 'E-mailadres', '3ducation' ),
				'phone'   => __( 'Telefoonnummer', '3ducation' ),
				'subject' => __( 'Onderwerp', '3ducation' ),
				'message' => __( 'Bericht', '3ducation' ),
			),
		),
		'service'   => array(
			'subject'     => __( 'Nieuwe service-aanvraag', '3ducation' ),
			'anchor'      => 'service-form',
			'recipient'   => 'repair@3ducation.be',
			'attachments' => true,
			'fields'      => array(
				'name'          => __( 'Naam', '3ducation' ),
				'email'         => __( 'E-mailadres', '3ducation' ),
				'phone'         => __( 'Telefoonnummer', '3ducation' ),
				'printer'       => __( 'Type printer', '3ducation' ),
				'serial'        => __( 'Serienummer', '3ducation' ),
				'invoice'       => __( 'Factuurnummer', '3ducation' ),
				'purchase_date' => __( 'Aankoopdatum', '3ducation' ),
				'message'       => __( 'Probleembeschrijving', '3ducation' ),
			),
		),
		'workshops' => array(
			'subject'   => __( 'Nieuwe workshop-aanvraag', '3ducation' ),
			'anchor'    => 'intake',
			'recipient' => 'workshops@3ducation.be',
			'fields'    => array(
				'name'         => __( 'Naam', '3ducation' ),
				'email'        => __( 'E-mailadres', '3ducation' ),
				'organisation' => __( 'Organisatie', '3ducation' ),
				'audience'     => __( 'Doelgroep', '3ducation' ),
				'message'      => __( 'Je vraag', '3ducation' ),
			),
		),
	);
}

/**
 * Hidden inputs + honeypot printed inside each intake <form>.
 *
 * @param string $type Form type (contact|service|workshops).
 */
function threeducation_intake_hidden_fields( $type ) {
	$redirect = home_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' );
	echo '<input type="hidden" name="action" value="threeducation_intake" />';
	printf( '<input type="hidden" name="intake_type" value="%s" />', esc_attr( $type ) );
	printf( '<input type="hidden" name="_redirect" value="%s" />', esc_url( $redirect ) );
	wp_nonce_field( 'threeducation_intake', '_intake_nonce' );
	// Honeypot: off-screen (not display:none, which bots skip), tempting to fill.
	echo '<div class="intake-hp" aria-hidden="true"><label>Website<input type="text" name="threeducation_hp" tabindex="-1" autocomplete="off" /></label></div>';
}

/**
 * Success / error banner shown at the top of a form after submit.
 *
 * @return string Escaped HTML (empty when no result flag is present).
 */
function threeducation_intake_notice() {
	if ( empty( $_GET['intake'] ) ) {
		return '';
	}
	$ok  = ( 'ok' === $_GET['intake'] );
	$msg = $ok
		? __( 'Bedankt! Je bericht is verstuurd — we nemen zo snel mogelijk contact met je op.', '3ducation' )
		: __( 'Er ging iets mis. Controleer je gegevens en probeer opnieuw, of mail ons rechtstreeks.', '3ducation' );
	return sprintf(
		'<p class="intake-form__status intake-form__status--%1$s" role="status">%2$s</p>',
		$ok ? 'ok' : 'err',
		esc_html( $msg )
	);
}

/**
 * Bewaarde kopie van een formulier weer werkend maken.
 *
 * Wie een sjabloon met een intakeformulier bewaart in de editor, bevriest de
 * HTML van dat moment in de database: de nonce van die beheerder (ongeldig
 * voor bezoekers, verloopt na een dag), een _redirect naar wp-admin en geen
 * resultaatmelding. Elke inzending gaf dan "Er ging iets mis" en er vertrok
 * geen mail (service-pagina, 16-10-2026). Daarom krijgt elk gerenderd blok
 * met een intakeformulier hier verse verborgen velden en een verse melding.
 * Idempotent: geneste blokken passeren hier meermaals, met hetzelfde resultaat.
 *
 * @param string $block_content Gerenderde HTML van het blok.
 * @return string
 */
function threeducation_intake_refresh_form( $block_content ) {
	if ( false === strpos( $block_content, 'name="_intake_nonce"' ) ) {
		return $block_content;
	}

	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	$fields = array(
		'_intake_nonce'    => '<input type="hidden" id="_intake_nonce" name="_intake_nonce" value="' . esc_attr( wp_create_nonce( 'threeducation_intake' ) ) . '" />',
		'_redirect'        => '<input type="hidden" name="_redirect" value="' . esc_url( home_url( $uri ) ) . '" />',
		'_wp_http_referer' => '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( remove_query_arg( '_wp_http_referer', $uri ) ) . '" />',
	);
	foreach ( $fields as $name => $input ) {
		$block_content = preg_replace_callback(
			'/<input\b[^>]*\bname="' . preg_quote( $name, '/' ) . '"[^>]*>/',
			static function () use ( $input ) {
				return $input;
			},
			$block_content
		);
	}

	// Melding: een bevroren (of ontbrekende) melding vervangen door de huidige.
	$block_content = preg_replace( '#<p class="intake-form__status[^"]*"[^>]*>.*?</p>#s', '', $block_content );
	$notice        = threeducation_intake_notice();
	if ( '' !== $notice ) {
		$block_content = preg_replace_callback(
			'/<form\b[^>]*\bclass="intake-form"[^>]*>/',
			static function ( $m ) use ( $notice ) {
				return $m[0] . $notice;
			},
			$block_content
		);
	}

	return $block_content;
}
add_filter( 'render_block', 'threeducation_intake_refresh_form' );

/**
 * admin-post handler: validate, e-mail, redirect back to the form.
 */
function threeducation_handle_intake() {
	$config = threeducation_intake_config();
	$type   = isset( $_POST['intake_type'] ) ? sanitize_key( wp_unslash( $_POST['intake_type'] ) ) : '';
	$back   = isset( $_POST['_redirect'] ) ? wp_validate_redirect( wp_unslash( $_POST['_redirect'] ), home_url( '/' ) ) : home_url( '/' );

	// Nooit terug naar wp-admin of de loginpagina: een in de editor bewaard of
	// uit de cache geserveerd formulier kan een _redirect naar de editor dragen,
	// en dan belandt een bezoeker op wp-login (service-pagina, 16-10-2026).
	// Dan de pagina waar het formulier stond (referer), anders de eigen pagina.
	$is_admin_url = static function ( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return false !== strpos( $path, '/wp-admin' ) || false !== strpos( $path, 'wp-login.php' );
	};
	if ( $is_admin_url( $back ) ) {
		$referer = wp_get_raw_referer() ? wp_validate_redirect( wp_get_raw_referer(), '' ) : '';
		if ( $referer && ! $is_admin_url( $referer ) ) {
			$back = $referer;
		} else {
			$back = isset( $config[ $type ] ) ? home_url( '/' . $type . '/' ) : home_url( '/' );
		}
	}

	$redirect = function ( $flag ) use ( $back, $config, $type ) {
		$anchor = isset( $config[ $type ]['anchor'] ) ? $config[ $type ]['anchor'] : '';
		$url    = add_query_arg( 'intake', $flag, $back ) . ( $anchor ? '#' . $anchor : '' );
		wp_safe_redirect( $url );
		exit;
	};

	// Unknown form or bad nonce → error.
	if ( ! isset( $config[ $type ] )
		|| ! isset( $_POST['_intake_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_intake_nonce'] ) ), 'threeducation_intake' ) ) {
		$redirect( 'err' );
	}

	// Honeypot filled → silently accept (don't tip off the bot), send nothing.
	if ( ! empty( $_POST['threeducation_hp'] ) ) {
		$redirect( 'ok' );
	}

	$fields  = $config[ $type ]['fields'];
	$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

	// Minimal required set.
	if ( '' === $name || ! is_email( $email ) || '' === $message ) {
		$redirect( 'err' );
	}

	// Build the plain-text body from the field map.
	$lines = array();
	foreach ( $fields as $key => $label ) {
		if ( ! isset( $_POST[ $key ] ) ) {
			continue;
		}
		$raw = wp_unslash( $_POST[ $key ] );
		$val = ( 'message' === $key ) ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
		if ( '' !== $val ) {
			$lines[] = $label . ': ' . $val;
		}
	}
	$body = implode( "\n", $lines );

	// Attachments (service form): images/videos only, capped at 5 × 8 MB.
	$attachments = array();
	if ( ! empty( $config[ $type ]['attachments'] ) && ! empty( $_FILES['attachments']['name'][0] ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$files = $_FILES['attachments'];
		$count = min( count( (array) $files['name'] ), 5 );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( empty( $files['name'][ $i ] ) || UPLOAD_ERR_OK !== (int) $files['error'][ $i ] ) {
				continue;
			}
			if ( (int) $files['size'][ $i ] > 8 * MB_IN_BYTES ) {
				continue;
			}
			$ftype = wp_check_filetype( sanitize_file_name( $files['name'][ $i ] ) );
			$mime  = (string) $ftype['type'];
			if ( ! $ftype['ext'] || ( 0 !== strpos( $mime, 'image/' ) && 0 !== strpos( $mime, 'video/' ) ) ) {
				continue;
			}
			$single = array(
				'name'     => $files['name'][ $i ],
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
			$moved = wp_handle_upload( $single, array( 'test_form' => false ) );
			if ( ! empty( $moved['file'] ) && empty( $moved['error'] ) ) {
				$attachments[] = $moved['file'];
			}
		}
	}

	$recipient = ! empty( $config[ $type ]['recipient'] ) ? $config[ $type ]['recipient'] : 'info@3ducation.be';
	$recipient = apply_filters( 'threeducation_intake_recipient', $recipient, $type );
	$host      = wp_parse_url( home_url(), PHP_URL_HOST );
	$host      = $host ? preg_replace( '/^www\./', '', $host ) : 'localhost';
	$subject   = sprintf( '[%s] %s', get_bloginfo( 'name' ), $config[ $type ]['subject'] );
	$headers   = array(
		'From: 3DUCATION website <no-reply@' . $host . '>',
		'Reply-To: ' . $name . ' <' . $email . '>',
		'Content-Type: text/plain; charset=UTF-8',
	);

	$sent = wp_mail( $recipient, $subject, $body, $headers, $attachments );

	// The uploaded copies were only needed for the e-mail — remove them again.
	foreach ( $attachments as $path ) {
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	$redirect( $sent ? 'ok' : 'err' );
}
add_action( 'admin_post_nopriv_threeducation_intake', 'threeducation_handle_intake' );
add_action( 'admin_post_threeducation_intake', 'threeducation_handle_intake' );

/**
 * Subcategorieën inspringen in het categoriefilter van de webshop.
 * ---------------------------------------------------------------
 * `woocommerce/product-filter-taxonomy` levert de volledige boom al aan — elk
 * item in de blok-context krijgt een `depth` — maar het weergavelaagje
 * (`product-filter-checkbox-list`) doet daar niets mee en rendert elke term op
 * hetzelfde niveau. Een subcategorie is dan niet te onderscheiden van een
 * hoofdcategorie.
 *
 * Waarom hier, en niet netter?
 * - WooCommerce biedt geen enkel filter in dit renderpad (geen hooks in
 *   ProductFilterTaxonomy/-CheckboxList).
 * - `get_terms` haakt niet aan: voor hiërarchische taxonomieën haalt WooCommerce
 *   de termen uit een eigen, gecachete `TaxonomyHierarchyData`-map i.p.v. via
 *   `get_terms()`.
 * Blijft over: de gerenderde HTML nabewerken. Dat is genoeg, want de lijst wordt
 * na een filterklik client-side opnieuw opgebouwd uit `state.items`, en die
 * items komen uit exact dezelfde `data-wp-context` die we hier aanpassen.
 *
 * Er wordt op twee plekken ingesprongen:
 * 1. elke `data-wp-context` (het wrapper-item-array én de context per item) —
 *    dit voedt de client-side her-render;
 * 2. de zichtbare `__text`-spans van de server-gerenderde items — dit is wat je
 *    bij de eerste paint ziet. Die worden op volgorde gekoppeld aan de items,
 *    zodat dubbele categorienamen (bv. twee keer "Bambulab") niet verwisselen.
 */
const THREEDUCATION_CAT_INDENT_MAX = 3;

/**
 * Bouw het inspringvoorvoegsel voor een gegeven diepte.
 *
 * @param int $depth Nestdiepte (0 = hoofdcategorie).
 * @return string Voorvoegsel; leeg voor hoofdcategorieën.
 */
function threeducation_cat_indent_prefix( $depth ) {
	$depth = (int) $depth;
	if ( $depth < 1 ) {
		return '';
	}
	// Diepe takken worden afgekapt — de zijbalk is te smal voor acht niveaus.
	$depth = min( $depth, THREEDUCATION_CAT_INDENT_MAX );
	// Non-breaking spaces + en-dash: overleeft JSON-encoding en de client-side
	// her-render, in tegenstelling tot een CSS-klasse op het server-gerenderde
	// item (dat blijft bij een her-render niet staan).
	return str_repeat( "\xc2\xa0\xc2\xa0", $depth ) . "\xe2\x80\x93\xc2\xa0";
}

/**
 * Spring subcategorieën in binnen het gerenderde categoriefilter.
 *
 * @param string $content Gerenderde blok-HTML.
 * @param array  $block   Blokgegevens.
 * @return string
 */
function threeducation_indent_cat_filter( $content, $block ) {
	if ( empty( $block['blockName'] ) || 'woocommerce/product-filter-taxonomy' !== $block['blockName'] ) {
		return $content;
	}
	if ( 'product_cat' !== ( $block['attrs']['taxonomy'] ?? 'product_cat' ) ) {
		return $content;
	}
	if ( false === strpos( $content, '"depth"' ) ) {
		return $content; // Vlakke boom: niets in te springen.
	}
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $content; // WordPress < 6.2 — laat het filter dan gewoon plat.
	}

	// De labels op volgorde, zodat de zichtbare tekst straks positioneel — en
	// dus eenduidig — vervangen kan worden.
	$ordered_labels = array();

	$processor = new WP_HTML_Tag_Processor( $content );
	while ( $processor->next_tag() ) {
		$raw = $processor->get_attribute( 'data-wp-context' );
		// Let op: hoofdcategorieën hebben géén `depth`-sleutel. Ze moeten tóch
		// meegeteld worden, anders loopt de positionele koppeling met de
		// zichtbare tekst hieronder uit de pas.
		if ( ! is_string( $raw ) || false === strpos( $raw, '"label"' ) ) {
			continue;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			continue;
		}

		$indent = static function ( array $item ) {
			$prefix = threeducation_cat_indent_prefix( $item['depth'] ?? 0 );
			if ( '' === $prefix ) {
				return $item;
			}
			foreach ( array( 'label', 'ariaLabel' ) as $key ) {
				if ( isset( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
					$item[ $key ] = $prefix . $item[ $key ];
				}
			}
			return $item;
		};

		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			// Wrapper: de volledige itemlijst die `state.items` voedt.
			foreach ( $data['items'] as $i => $item ) {
				if ( is_array( $item ) ) {
					$data['items'][ $i ] = $indent( $item );
				}
			}
		} elseif ( isset( $data['item'] ) && is_array( $data['item'] ) ) {
			// Context van één server-gerenderd item.
			$original            = $data['item']['label'] ?? '';
			$data['item']        = $indent( $data['item'] );
			$ordered_labels[]    = array( $original, $data['item']['label'] ?? $original );
		} else {
			continue;
		}

		$processor->set_attribute( 'data-wp-context', wp_json_encode( $data ) );
	}
	$content = $processor->get_updated_html();

	// Zichtbare tekst van de server-gerenderde items, op volgorde.
	if ( $ordered_labels ) {
		$index   = 0;
		$content = preg_replace_callback(
			'#(<span class="wc-block-product-filter-checkbox-list__text">)(\s*)(.*?)(\s*</span>)#s',
			static function ( $matches ) use ( &$index, $ordered_labels ) {
				if ( ! isset( $ordered_labels[ $index ] ) ) {
					return $matches[0];
				}
				list( $original, $indented ) = $ordered_labels[ $index ];
				++$index;
				// Alleen vervangen als de tekst is wat we verwachten; zo blijft
				// een gewijzigde WooCommerce-markup ongemoeid i.p.v. verminkt.
				if ( html_entity_decode( $matches[3], ENT_QUOTES, 'UTF-8' ) !== $original ) {
					return $matches[0];
				}
				return $matches[1] . $matches[2] . esc_html( $indented ) . $matches[4];
			},
			$content
		);
	}

	return $content;
}
add_filter( 'render_block', 'threeducation_indent_cat_filter', 10, 2 );

/**
 * BTW-nummer (VAT) op klanten en bestellingen — één veld.
 *
 * Het enige btw-veld is dat van de EU VAT-plugin (map eu-vat-for-woocommerce):
 * user meta `billing_eu_vat_number`, order meta `_billing_eu_vat_number`. Dat is
 * het veld dat de webshop-checkout vult (met VIES-controle), waar WCPOS zijn
 * btw-nummers naartoe schrijft en dat OnFact op de factuur zet.
 *
 * Tot v0.18.35 had het thema een eigen veld daarnaast (`billing_vat` /
 * `_billing_vat`). Twee velden gaven twee waarheden per klant: op 07-10-2026
 * zette de kassa het btw-nummer van de winkel in het pluginveld, ons veld bleef
 * leeg, en de facturen gingen naar de eigen Peppol-inbox.
 *
 * De plugin zet zelf het veld op het orderscherm, op het profiel en in
 * "Factuuradres laden". Dit thema vult aan wat de plugin niet doet:
 * - het veld staat direct onder Bedrijfsnaam (de plugin hangt het achteraan);
 * - normalisatie bij opslaan in wp-admin: BE 0772.923.417 -> BE0772923417;
 * - de Klant:-zoeker toont en vindt het btw-nummer;
 * - zonder de plugin blijft hetzelfde veld bestaan (zelfde sleutels), zodat er
 *   nooit opnieuw een tweede veld ontstaat.
 *
 * Het oude veld:
 * - klanten zet je eenmalig over via Gereedschap → BTW-Nummers, alleen waar het
 *   pluginveld leeg is; een verschil wordt getoond en niet overschreven, en de
 *   oude waarde blijft staan als terugvalpunt;
 * - bestellingen worden bewust niet omgezet: elke opgeslagen bestelling vuurt de
 *   OnFact-webhook af. Een oude bestelling houdt haar `_billing_vat` (een factuur
 *   houdt het nummer waarmee hij is uitgeschreven) en toont het als
 *   "BTW-nummer (oud veld)" zolang het gevuld is.
 */
if ( ! defined( 'THREEDUCATION_VAT_META' ) ) {
	define( 'THREEDUCATION_VAT_META', 'billing_eu_vat_number' );
}
if ( ! defined( 'THREEDUCATION_VAT_META_LEGACY' ) ) {
	define( 'THREEDUCATION_VAT_META_LEGACY', 'billing_vat' );
}

/** De veldsleutel zonder `billing_`, zoals WooCommerce' adresvelden hem gebruiken: `eu_vat_number`. */
function threeducation_vat_field_key() {
	return substr( THREEDUCATION_VAT_META, strlen( 'billing_' ) );
}

/** Normalise a BTW number: uppercase, strip spaces, dots and dashes. */
function threeducation_normalize_vat( $vat ) {
	return strtoupper( preg_replace( '/[^0-9A-Za-z]/', '', (string) $vat ) );
}

/** Het btw-nummer van een klant: het pluginveld, met het oude themaveld als terugval zolang de klant niet is overgezet. */
function threeducation_customer_vat( $user_id ) {
	$vat = (string) get_user_meta( $user_id, THREEDUCATION_VAT_META, true );
	if ( '' === $vat ) {
		$vat = (string) get_user_meta( $user_id, THREEDUCATION_VAT_META_LEGACY, true );
	}
	return $vat;
}

/** Insert $insert into $fields directly after $after_key (append if absent). */
function threeducation_insert_after_key( array $fields, $after_key, array $insert ) {
	$position = array_search( $after_key, array_keys( $fields ), true );
	if ( false === $position ) {
		return $fields + $insert;
	}
	return array_slice( $fields, 0, $position + 1, true )
		+ $insert
		+ array_slice( $fields, $position + 1, null, true );
}

/**
 * Het btw-veld in de kolom Facturering van het orderscherm, direct onder
 * Bedrijfsnaam.
 *
 * We nemen het veld van de plugin over (label, validatie-instellingen) en
 * hangen er alleen de normalisatie aan. Het veld toont wat er op de bestelling
 * staat, zonder terugval op het klantprofiel: wat je hier ziet is wat OnFact
 * krijgt. Voor een nieuwe bestelling vult "Factuuradres laden" het nummer in.
 */
function threeducation_admin_billing_vat_field( $fields, $order = false, $context = 'edit' ) {
	$key   = threeducation_vat_field_key();
	$field = isset( $fields[ $key ] ) && is_array( $fields[ $key ] )
		? $fields[ $key ]
		: array( 'label' => __( 'BTW-Nummer', '3ducation' ) );
	unset( $fields[ $key ] );

	$field['update_callback'] = 'threeducation_save_order_vat';
	$insert                   = array( $key => $field );

	if ( $order instanceof WC_Order && '' !== (string) $order->get_meta( '_' . THREEDUCATION_VAT_META_LEGACY ) ) {
		$insert['vat'] = array(
			'label'           => __( 'BTW-Nummer (oud veld)', '3ducation' ),
			'update_callback' => 'threeducation_save_order_vat',
		);
	}

	return threeducation_insert_after_key( $fields, 'company', $insert );
}
add_filter( 'woocommerce_admin_billing_fields', 'threeducation_admin_billing_vat_field', PHP_INT_MAX, 3 );

/**
 * Store the order's BTW number normalised. Core saves the order itself right
 * after running this callback, so update_meta_data() is enough here.
 */
function threeducation_save_order_vat( $field_id, $value, $order ) {
	$order->update_meta_data( $field_id, threeducation_normalize_vat( $value ) );
}

/** Send the customer's BTW along with "Factuuradres laden" (fills #_billing_eu_vat_number). */
function threeducation_ajax_customer_vat( $data, $customer, $user_id ) {
	if ( isset( $data['billing'] ) && is_array( $data['billing'] ) ) {
		$data['billing'][ threeducation_vat_field_key() ] = threeducation_customer_vat( $user_id );
	}
	return $data;
}
add_filter( 'woocommerce_ajax_get_customer_details', 'threeducation_ajax_customer_vat', PHP_INT_MAX, 3 );

/**
 * Show the BTW number in the Klant: lookup labels.
 *
 * The AJAX search passes an array keyed by user ID; the already-selected
 * customer on the order screen goes through the same filter as a single
 * unkeyed label, so fall back to reading the "(#123 ..." out of the string.
 */
function threeducation_customer_search_labels( $customers ) {
	foreach ( $customers as $key => $label ) {
		$user_id = is_numeric( $key ) ? (int) $key : 0;
		if ( ! $user_id && preg_match( '/#(\d+)/', (string) $label, $matches ) ) {
			$user_id = (int) $matches[1];
		}
		if ( ! $user_id ) {
			continue;
		}
		$vat = threeducation_customer_vat( $user_id );
		if ( $vat ) {
			/* translators: %1$s: customer label, %2$s: BTW number. */
			$customers[ $key ] = sprintf( __( '%1$s · BTW-Nummer %2$s', '3ducation' ), $label, $vat );
		}
	}
	return $customers;
}
add_filter( 'woocommerce_json_search_found_customers', 'threeducation_customer_search_labels' );

/**
 * Let the Klant: lookup find customers by BTW number. WooCommerce runs a second
 * user query for meta matches, which is the one we extend. Both fields are
 * searched (the old one until every customer is moved over), with the
 * normalised term and with the term as typed, because a number entered at the
 * checkout is stored as the customer wrote it.
 */
function threeducation_customer_search_by_vat( $query, $term, $limit, $context ) {
	if ( 'meta_query' !== $context || empty( $query['meta_query'] ) ) {
		return $query;
	}
	$vat = threeducation_normalize_vat( $term );
	if ( strlen( $vat ) < 3 ) {
		return $query;
	}
	foreach ( array_unique( array( $vat, trim( (string) $term ) ) ) as $value ) {
		foreach ( array( THREEDUCATION_VAT_META, THREEDUCATION_VAT_META_LEGACY ) as $meta_key ) {
			$query['meta_query'][] = array(
				'key'     => $meta_key,
				'value'   => $value,
				'compare' => 'LIKE',
			);
		}
	}
	return $query;
}
add_filter( 'woocommerce_customer_search_customers', 'threeducation_customer_search_by_vat', 10, 4 );

/**
 * Het btw-veld op het profielscherm, direct onder Bedrijfsnaam. De plugin
 * voegt het veld zelf toe (met een link "Validate VAT ID"); wij verplaatsen het
 * alleen, of maken het aan als de plugin er niet is.
 */
function threeducation_customer_meta_vat_field( $fields ) {
	if ( ! isset( $fields['billing']['fields'] ) || ! is_array( $fields['billing']['fields'] ) ) {
		return $fields;
	}
	$billing = $fields['billing']['fields'];
	$field   = isset( $billing[ THREEDUCATION_VAT_META ] ) && is_array( $billing[ THREEDUCATION_VAT_META ] )
		? $billing[ THREEDUCATION_VAT_META ]
		: array( 'label' => __( 'BTW-Nummer', '3ducation' ) );
	unset( $billing[ THREEDUCATION_VAT_META ] );

	if ( empty( $field['description'] ) ) {
		$field['description'] = __( 'Bijvoorbeeld BE0772923417. Verschijnt op de bestelling, de factuur en in de klantenzoeker.', '3ducation' );
	}

	$fields['billing']['fields'] = threeducation_insert_after_key(
		$billing,
		'billing_company',
		array( THREEDUCATION_VAT_META => $field )
	);
	return $fields;
}
add_filter( 'woocommerce_customer_meta_fields', 'threeducation_customer_meta_vat_field', 20 );

/** Normalise the BTW number saved from the user profile (runs after WooCommerce). */
function threeducation_normalize_saved_vat( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		return;
	}
	$vat        = get_user_meta( $user_id, THREEDUCATION_VAT_META, true );
	$normalised = threeducation_normalize_vat( $vat );
	if ( $vat !== $normalised ) {
		update_user_meta( $user_id, THREEDUCATION_VAT_META, $normalised );
	}
}
add_action( 'personal_options_update', 'threeducation_normalize_saved_vat', 20 );
add_action( 'edit_user_profile_update', 'threeducation_normalize_saved_vat', 20 );

/**
 * Overzetten van het oude veld (Gereedschap → BTW-Nummers).
 *
 * Elke klant met een oud btw-nummer valt in één van drie groepen:
 * - `copy`     — het pluginveld is leeg: de knop zet het oude nummer erin;
 * - `same`     — beide velden hebben hetzelfde nummer: niets te doen;
 * - `conflict` — beide velden zijn gevuld en verschillen: iemand kiest op het
 *                profiel, de knop raakt ze niet aan.
 * De oude waarde wordt nooit gewist. Klantmeta raakt geen bestelling, dus dit
 * stuurt niets naar OnFact.
 *
 * @return array{copy:array,same:array,conflict:array} Per groep een lijst van
 *         array( 'user_id' => int, 'legacy' => string, 'current' => string ).
 */
function threeducation_vat_migration_status() {
	global $wpdb;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT o.user_id, o.meta_value AS legacy, n.meta_value AS current
			FROM {$wpdb->usermeta} o
			LEFT JOIN {$wpdb->usermeta} n ON n.user_id = o.user_id AND n.meta_key = %s
			WHERE o.meta_key = %s AND o.meta_value <> ''
			ORDER BY o.user_id",
			THREEDUCATION_VAT_META,
			THREEDUCATION_VAT_META_LEGACY
		),
		ARRAY_A
	);

	$status = array(
		'copy'     => array(),
		'same'     => array(),
		'conflict' => array(),
	);
	foreach ( (array) $rows as $row ) {
		$legacy  = threeducation_normalize_vat( $row['legacy'] );
		$current = (string) $row['current'];
		if ( '' === $legacy ) {
			continue;
		}
		$entry = array(
			'user_id' => (int) $row['user_id'],
			'legacy'  => $legacy,
			'current' => $current,
		);
		if ( '' === trim( $current ) ) {
			$status['copy'][ $entry['user_id'] ] = $entry;
		} elseif ( threeducation_normalize_vat( $current ) === $legacy ) {
			$status['same'][ $entry['user_id'] ] = $entry;
		} else {
			$status['conflict'][ $entry['user_id'] ] = $entry;
		}
	}
	return $status;
}

/** Register Gereedschap → BTW-Nummers. */
function threeducation_vat_migration_menu() {
	add_management_page(
		__( 'BTW-Nummers', '3ducation' ),
		__( 'BTW-Nummers', '3ducation' ),
		'manage_woocommerce',
		'threeducation-btw-nummers',
		'threeducation_vat_migration_page'
	);
}
add_action( 'admin_menu', 'threeducation_vat_migration_menu' );

/** Render Gereedschap → BTW-Nummers. */
function threeducation_vat_migration_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$status = threeducation_vat_migration_status();
	$copied = isset( $_GET['gekopieerd'] ) ? absint( $_GET['gekopieerd'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$wiped  = isset( $_GET['gewist'] ) ? get_userdata( absint( $_GET['gewist'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'BTW-Nummers', '3ducation' ); ?></h1>
		<p><?php esc_html_e( 'Het BTW-Nummer van een klant staat in één veld: dat van de EU VAT-plugin. Dat veld leest OnFact, de kassa schrijft erin en de webshop vult het bij het afrekenen. Het oude veld van het thema wordt niet meer gebruikt; hier zet je de oude nummers over.', '3ducation' ); ?></p>

		<?php if ( null !== $copied ) : ?>
			<div class="notice notice-success"><p>
				<?php
				/* translators: %d: number of customers */
				echo esc_html( sprintf( _n( '%d BTW-Nummer overgezet.', '%d BTW-Nummers overgezet.', $copied, '3ducation' ), $copied ) );
				?>
			</p></div>
		<?php endif; ?>

		<?php if ( $wiped ) : ?>
			<div class="notice notice-success"><p>
				<?php
				/* translators: %s: customer name */
				echo esc_html( sprintf( __( 'Oud nummer van %s gewist.', '3ducation' ), $wiped->display_name ) );
				?>
			</p></div>
		<?php endif; ?>

		<table class="widefat striped" style="max-width:40rem">
			<tbody>
				<tr>
					<td><?php esc_html_e( 'Klaar om over te zetten (nieuw veld leeg)', '3ducation' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( count( $status['copy'] ) ) ); ?></strong></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Al gelijk in beide velden', '3ducation' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( count( $status['same'] ) ) ); ?></strong></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Verschillend — kies zelf op het profiel', '3ducation' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( count( $status['conflict'] ) ) ); ?></strong></td>
				</tr>
			</tbody>
		</table>

		<?php if ( $status['copy'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="threeducation_vat_migrate" />
				<?php wp_nonce_field( 'threeducation_vat_migrate' ); ?>
				<p>
					<?php
					submit_button(
						/* translators: %d: number of customers */
						sprintf( _n( 'Zet %d BTW-Nummer over', 'Zet %d BTW-Nummers over', count( $status['copy'] ), '3ducation' ), count( $status['copy'] ) ),
						'primary',
						'submit',
						false
					);
					?>
				</p>
				<p class="description"><?php esc_html_e( 'Alleen klanten met een leeg nieuw veld. Het oude veld blijft bewaard. Bestellingen worden niet aangeraakt, dus OnFact krijgt niets door.', '3ducation' ); ?></p>
			</form>
		<?php endif; ?>

		<?php
		// Per groep wie het is, zodat je vóór de klik ziet welke klanten de knop raakt.
		$groups = array(
			'conflict' => array(
				__( 'Verschillende nummers', '3ducation' ),
				__( 'Open het profiel en vul in het veld BTW-Nummer het juiste nummer in. Het oude nummer staat hier alleen ter vergelijking.', '3ducation' ),
			),
			'copy'     => array(
				__( 'Klaar om over te zetten', '3ducation' ),
				__( 'Deze klanten krijgen het nummer uit het oude veld in het nieuwe veld. Alleen hun profiel verandert, geen bestelling.', '3ducation' ),
			),
			'same'     => array(
				__( 'Al gelijk', '3ducation' ),
				__( 'Niets te doen.', '3ducation' ),
			),
		);
		foreach ( $groups as $group => $texts ) :
			if ( ! $status[ $group ] ) {
				continue;
			}
			?>
			<h2><?php echo esc_html( $texts[0] ); ?></h2>
			<p><?php echo esc_html( $texts[1] ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Klant', '3ducation' ); ?></th>
						<th><?php esc_html_e( 'E-mailadres', '3ducation' ); ?></th>
						<th><?php esc_html_e( 'BTW-Nummer (huidig)', '3ducation' ); ?></th>
						<th><?php esc_html_e( 'Oud veld', '3ducation' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $status[ $group ] as $entry ) : ?>
						<?php $user = get_userdata( $entry['user_id'] ); ?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_user_link( $entry['user_id'] ) ); ?>"><?php echo esc_html( $user ? $user->display_name : '#' . $entry['user_id'] ); ?></a></td>
							<td><?php echo esc_html( $user ? $user->user_email : '' ); ?></td>
							<td><?php echo '' !== $entry['current'] ? '<code>' . esc_html( $entry['current'] ) . '</code>' : '—'; ?></td>
							<td><code><?php echo esc_html( $entry['legacy'] ); ?></code></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Het oude nummer van deze klant wissen? Het nieuwe veld blijft zoals het is.', '3ducation' ) ) ); ?>);">
									<input type="hidden" name="action" value="threeducation_vat_clear_legacy" />
									<input type="hidden" name="user_id" value="<?php echo esc_attr( $entry['user_id'] ); ?>" />
									<?php wp_nonce_field( 'threeducation_vat_clear_legacy_' . $entry['user_id'] ); ?>
									<button type="submit" class="button button-small"><?php esc_html_e( 'Oud nummer wissen', '3ducation' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
	</div>
	<?php
}

/** Handle the "Zet … over" button: copy the old number where the new field is still empty. */
function threeducation_vat_migrate() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Je hebt geen toegang tot deze pagina.', '3ducation' ), 403 );
	}
	check_admin_referer( 'threeducation_vat_migrate' );

	$copied = 0;
	foreach ( threeducation_vat_migration_status()['copy'] as $entry ) {
		// Opnieuw kijken: tussen het laden van de pagina en de klik kan iemand het veld al gevuld hebben.
		if ( '' !== trim( (string) get_user_meta( $entry['user_id'], THREEDUCATION_VAT_META, true ) ) ) {
			continue;
		}
		update_user_meta( $entry['user_id'], THREEDUCATION_VAT_META, $entry['legacy'] );
		++$copied;
	}

	wp_safe_redirect( add_query_arg( 'gekopieerd', $copied, admin_url( 'tools.php?page=threeducation-btw-nummers' ) ) );
	exit;
}
add_action( 'admin_post_threeducation_vat_migrate', 'threeducation_vat_migrate' );

/**
 * Handle "Oud nummer wissen": delete one customer's old `billing_vat`, for a
 * number that must not be copied over (bijvoorbeeld het winkelnummer op de
 * eigen beheeraccount). Raakt het nieuwe veld en bestellingen niet.
 */
function threeducation_vat_clear_legacy() {
	$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	if ( ! $user_id || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html__( 'Je hebt geen toegang tot deze pagina.', '3ducation' ), 403 );
	}
	check_admin_referer( 'threeducation_vat_clear_legacy_' . $user_id );

	delete_user_meta( $user_id, THREEDUCATION_VAT_META_LEGACY );

	wp_safe_redirect( add_query_arg( 'gewist', $user_id, admin_url( 'tools.php?page=threeducation-btw-nummers' ) ) );
	exit;
}
add_action( 'admin_post_threeducation_vat_clear_legacy', 'threeducation_vat_clear_legacy' );

/*
 * De 301-redirects voor de oude Duda-webshop-URLs stonden hier, maar zijn
 * verhuisd naar wp-content/mu-plugins/3ducation-legacy-redirects.php (de bron
 * staat in mu-plugins/ in deze repo, buiten het thema-zip). Redirects zijn
 * site-infrastructuur en moeten een themawissel overleven; een mu-plugin laadt
 * altijd. Zet ze hier niet terug — dat geeft een fatal error over dubbele
 * functiedeclaraties zolang de mu-plugin er ook staat.
 */

/**
 * Boekingslinks (Instellingen → Boekingslinks).
 *
 * Achter de twee boekingsknoppen op /workshops ("Boek een workshop" en
 * "Reserveer je feestje") kiest de klant zelf wat er gebeurt. Per knop is er
 * één doel van drie soorten:
 * - `url`      — een boekingspagina, in de praktijk Cal.com maar elke website
 *                mag. Alleen een `cal.com/<user>/<event-slug>`-link krijgt de
 *                popup-embed (zie threeducation_calcom_popup_path_for_url());
 *                al de rest opent in een nieuw tabblad. Cal.com's vaste-datum
 *                **Events** zitten op de root (`cal.com/<slug>`) en horen dus
 *                bij "de rest" — opzettelijk, want de embed kan die vorm niet aan.
 * - `email`    — een e-mailadres (met optioneel onderwerp); de knop wordt een
 *                mailto:-link en opent het mailprogramma van de bezoeker.
 * - `category` — een productcategorie in de webshop, voor wie de sessies als
 *                product verkoopt. De knop linkt naar het categorie-archief op
 *                de site zelf (geen nieuw tabblad).
 *
 * Opslag: één optie `threeducation_calcom_urls` met per event een array
 * (`type`, `url`, `email`, `subject`, `category`). Een oudere installatie
 * heeft daar nog een platte URL-string staan; threeducation_booking_setting()
 * leest beide vormen. De optienaam en de functienamen threeducation_calcom_*
 * blijven bestaan zodat een mu-plugin of filter niet breekt.
 *
 * Laat de klant het doel leeg, of wijst het naar iets dat niet meer bestaat
 * (verwijderde categorie, ongeldig adres), dan valt de knop terug op de
 * Cal.com-standaardlink hieronder — een knop zonder werkende href komt er nooit.
 * Het filter `threeducation_calcom_url` heeft altijd het laatste woord over de
 * uiteindelijke href (voor een staging-omgeving of een mu-plugin).
 */
function threeducation_calcom_url_defaults() {
	return array(
		'workshop' => 'https://cal.com/3d-print-workshop',
		'feestje'  => 'https://cal.com/3ducation/verjaardagsfeestje-3d-printen',
	);
}

/** De drie soorten doel die een boekingsknop kan hebben, met hun label in wp-admin. */
function threeducation_booking_types() {
	return array(
		'url'      => __( 'Boekingspagina (Cal.com of een andere website)', '3ducation' ),
		'email'    => __( 'E-mailadres', '3ducation' ),
		'category' => __( 'Categorie in de webshop', '3ducation' ),
	);
}

/**
 * De opgeslagen instelling voor één event, genormaliseerd naar de arrayvorm.
 *
 * Leest zowel de huidige opslag (array per event) als de oude (platte URL-string
 * per event, van vóór de keuze tussen soorten doel).
 *
 * @param string $event `workshop` of `feestje`.
 * @return array{type:string,url:string,email:string,subject:string,category:int}
 */
function threeducation_booking_setting( $event ) {
	$empty = array(
		'type'     => 'url',
		'url'      => '',
		'email'    => '',
		'subject'  => '',
		'category' => 0,
	);

	$saved = get_option( 'threeducation_calcom_urls', array() );
	if ( ! is_array( $saved ) || ! isset( $saved[ $event ] ) ) {
		return $empty;
	}

	$row = $saved[ $event ];
	if ( is_string( $row ) ) {
		$empty['url'] = trim( $row );
		return $empty;
	}
	if ( ! is_array( $row ) ) {
		return $empty;
	}

	$out             = array_merge( $empty, array_intersect_key( $row, $empty ) );
	$out['type']     = array_key_exists( (string) $out['type'], threeducation_booking_types() ) ? (string) $out['type'] : 'url';
	$out['url']      = trim( (string) $out['url'] );
	$out['email']    = trim( (string) $out['email'] );
	$out['subject']  = trim( (string) $out['subject'] );
	$out['category'] = absint( $out['category'] );

	return $out;
}

/**
 * Het opgeloste boekingsdoel voor één event: wat de knop uiteindelijk doet.
 *
 * Volgorde: de keuze in wp-admin als die geldig is, anders de standaard
 * Cal.com-link (met `fallback` = true zodat het scherm dat kan melden), en het
 * filter `threeducation_calcom_url` over de uiteindelijke href.
 *
 * `external` bepaalt of de knop `target="_blank"` krijgt: nee voor mailto: en
 * voor een link binnen de eigen site, ja voor elke andere website.
 *
 * @param string $event `workshop` of `feestje`.
 * @return array{type:string,href:string,external:bool,popup:string,fallback:bool,term:?WP_Term}
 */
function threeducation_booking_link( $event ) {
	$defaults = threeducation_calcom_url_defaults();
	$setting  = threeducation_booking_setting( $event );

	$link = array(
		'type'     => 'url',
		'href'     => isset( $defaults[ $event ] ) ? $defaults[ $event ] : 'https://cal.com/3ducation',
		'external' => true,
		'popup'    => '',
		'fallback' => true,
		'term'     => null,
	);

	switch ( $setting['type'] ) {
		case 'email':
			if ( is_email( $setting['email'] ) ) {
				$href = 'mailto:' . $setting['email'];
				if ( '' !== $setting['subject'] ) {
					$href .= '?subject=' . rawurlencode( $setting['subject'] );
				}
				$link['type']     = 'email';
				$link['href']     = $href;
				$link['fallback'] = false;
			}
			break;

		case 'category':
			$term = $setting['category'] && taxonomy_exists( 'product_cat' )
				? get_term( $setting['category'], 'product_cat' )
				: null;
			if ( $term instanceof WP_Term ) {
				$url = get_term_link( $term );
				if ( ! is_wp_error( $url ) ) {
					$link['type']     = 'category';
					$link['href']     = $url;
					$link['term']     = $term;
					$link['fallback'] = false;
				}
			}
			break;

		default:
			if ( '' !== $setting['url'] ) {
				$link['href']     = $setting['url'];
				$link['fallback'] = false;
			}
	}

	$link['href'] = (string) apply_filters( 'threeducation_calcom_url', $link['href'], $event );

	// Nieuw tabblad of niet, en popup of niet, beslissen we op de definitieve
	// href — het filter kan hem immers veranderd hebben.
	$scheme = strtolower( (string) wp_parse_url( $link['href'], PHP_URL_SCHEME ) );
	$host   = strtolower( (string) wp_parse_url( $link['href'], PHP_URL_HOST ) );
	$site   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );

	$link['external'] = 'mailto' !== $scheme && '' !== $host && $host !== $site;
	$link['popup']    = threeducation_calcom_popup_path_for_url( $link['href'] );

	return $link;
}

/**
 * De href van de boekingsknop voor één event.
 *
 * Bestaat om compatibiliteit: patterns en mu-plugins kennen deze naam. Nieuwe
 * code gebruikt threeducation_booking_button_attrs() zodat target/rel en de
 * popup-attributen meekomen.
 *
 * @param string $event `workshop` of `feestje`.
 * @return string
 */
function threeducation_calcom_url( $event ) {
	$link = threeducation_booking_link( $event );
	return $link['href'];
}

/** Registreer de boekingslinks bij de Settings API. */
function threeducation_calcom_register_settings() {
	register_setting(
		'threeducation_calcom_urls',
		'threeducation_calcom_urls',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_calcom_urls_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'threeducation_calcom_register_settings' );

/**
 * Saneer het formulier: per event de gekozen soort plus alle drie de velden.
 *
 * Alle velden worden bewaard, ook die van de niet-gekozen soorten, zodat de
 * klant kan wisselen zonder zijn eerdere invoer kwijt te raken. Een leeg of
 * ongeldig doel is geen fout maar de manier om terug te vallen op de
 * standaardlink; het scherm meldt dat dan. options.php heeft de invoer al
 * ge-unslasht, dus dat gebeurt hier niet nog een keer.
 */
function threeducation_calcom_urls_sanitize( $input ) {
	$out   = array();
	$types = threeducation_booking_types();

	foreach ( array_keys( threeducation_calcom_url_defaults() ) as $event ) {
		$row = isset( $input[ $event ] ) && is_array( $input[ $event ] ) ? $input[ $event ] : array();

		$type = isset( $row['type'] ) && array_key_exists( (string) $row['type'], $types ) ? (string) $row['type'] : 'url';

		$url = isset( $row['url'] ) ? trim( (string) $row['url'] ) : '';
		if ( '' !== $url ) {
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
		}

		// "mailto:adres" plakken mag ook; we bewaren alleen het adres.
		$email = isset( $row['email'] ) ? trim( (string) $row['email'] ) : '';
		$email = preg_replace( '/^mailto:/i', '', $email );
		$email = sanitize_email( $email );
		if ( '' !== $email && ! is_email( $email ) ) {
			$email = '';
		}

		$subject  = isset( $row['subject'] ) ? sanitize_text_field( (string) $row['subject'] ) : '';
		$category = isset( $row['category'] ) ? absint( $row['category'] ) : 0;
		if ( $category && ( ! taxonomy_exists( 'product_cat' ) || ! get_term( $category, 'product_cat' ) instanceof WP_Term ) ) {
			$category = 0;
		}

		$out[ $event ] = array(
			'type'     => $type,
			'url'      => $url,
			'email'    => $email,
			'subject'  => $subject,
			'category' => $category,
		);
	}

	return $out;
}

/** Voeg het instellingenscherm toe onder het menu Instellingen. */
function threeducation_calcom_admin_menu() {
	add_options_page(
		__( 'Boekingslinks', '3ducation' ),
		__( 'Boekingslinks', '3ducation' ),
		'manage_options',
		'threeducation-boekingslinks',
		'threeducation_calcom_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_calcom_admin_menu' );

/**
 * Leesbare omschrijving van wat een knop nu doet, voor het instellingenscherm.
 *
 * @param array $link Uitvoer van threeducation_booking_link().
 * @return string Platte tekst (wordt door de aanroeper ge-escaped).
 */
function threeducation_booking_link_describe( $link ) {
	if ( 'email' === $link['type'] ) {
		return __( 'opent het e-mailprogramma van de bezoeker met dit adres ingevuld.', '3ducation' );
	}
	if ( 'category' === $link['type'] && $link['term'] instanceof WP_Term ) {
		/* translators: %s: naam van de productcategorie. */
		return sprintf( __( 'opent de webshopcategorie “%s” op de site zelf.', '3ducation' ), $link['term']->name );
	}
	if ( '' !== $link['popup'] ) {
		return __( 'opent de Cal.com-agenda in een popup op de site.', '3ducation' );
	}
	if ( $link['external'] ) {
		return __( 'opent in een nieuw tabblad (dat is normaal voor een Cal.com-Event met vaste datum, en voor elke andere website).', '3ducation' );
	}
	return __( 'opent op de site zelf.', '3ducation' );
}

/** Render het scherm: per knop een keuze uit drie soorten doel, met uitleg over het knopgedrag. */
function threeducation_calcom_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$defaults = threeducation_calcom_url_defaults();
	$types    = threeducation_booking_types();
	$has_cats = taxonomy_exists( 'product_cat' );

	$labels = array(
		'workshop' => __( 'Workshop 3D-printen', '3ducation' ),
		'feestje'  => __( 'Verjaardagsfeestje', '3ducation' ),
	);
	$pages  = array(
		'workshop' => __( 'Knop “Boek een workshop” op /workshops', '3ducation' ),
		'feestje'  => __( 'Knop “Reserveer je feestje” op /workshops', '3ducation' ),
	);
	?>
	<div class="wrap tdc-booking">
		<style>
			.tdc-booking .tdc-booking-choice { margin: 0 0 1.25em; }
			.tdc-booking .tdc-booking-choice > label { display: block; font-weight: 600; margin-bottom: .35em; }
			.tdc-booking .tdc-booking-choice .description { margin-top: .35em; }
			.tdc-booking .tdc-booking-inline { display: flex; flex-wrap: wrap; gap: .5em; }
			.tdc-booking .tdc-booking-inline input[type="email"] { flex: 1 1 18em; }
			.tdc-booking .tdc-booking-inline input[type="text"] { flex: 1 1 14em; }
			.tdc-booking .tdc-booking-status { border-left: 4px solid #72aee6; background: #f6f7f7; padding: .6em .9em; margin: .5em 0 0; }
			.tdc-booking .tdc-booking-status.is-fallback { border-left-color: #dba617; }
		</style>

		<h1><?php echo esc_html__( 'Boekingslinks', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'Achter elke boekingsknop op de workshops-pagina kies je zelf wat er gebeurt als een bezoeker erop klikt. Er zijn drie mogelijkheden:', '3ducation' ); ?></p>
		<ul class="ul-disc">
			<li><strong><?php echo esc_html__( 'Boekingspagina', '3ducation' ); ?></strong> — <?php echo esc_html__( 'de bezoeker gaat naar een boekingspagina, bijvoorbeeld een Cal.com-agenda of -Event, maar het mag elke website zijn. Plak de volledige link (beginnend met https://).', '3ducation' ); ?></li>
			<li><strong><?php echo esc_html__( 'E-mailadres', '3ducation' ); ?></strong> — <?php echo esc_html__( 'de knop opent het e-mailprogramma van de bezoeker met jouw adres al ingevuld; handig als je aanvragen liever per mail afhandelt. Een onderwerp is optioneel.', '3ducation' ); ?></li>
			<li><strong><?php echo esc_html__( 'Categorie in de webshop', '3ducation' ); ?></strong> — <?php echo esc_html__( 'de knop stuurt door naar een categorie van de webshop, bijvoorbeeld als je de workshopsessies als product verkoopt. Kies de categorie uit de lijst.', '3ducation' ); ?></li>
		</ul>
		<p><?php echo esc_html__( 'Kies per knop één mogelijkheid en vul het bijbehorende veld in; de andere velden mogen leeg blijven en worden genegeerd. Laat je het gekozen veld leeg, dan valt de knop terug op de standaard Cal.com-link.', '3ducation' ); ?></p>
		<p><?php echo esc_html__( 'Tip voor Cal.com: een “Event” met een vaste datum krijgt per sessie een nieuwe link. Plan je een nieuwe workshop, plak dan de nieuwe link hier — de knop op de site volgt meteen. Een gewone Cal.com-agenda (link in de vorm cal.com/naam/afspraak) opent in een popup op de site; elke andere link opent in een nieuw tabblad.', '3ducation' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_calcom_urls' ); ?>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $defaults as $event => $default ) :
					$setting = threeducation_booking_setting( $event );
					$link    = threeducation_booking_link( $event );
					$name    = 'threeducation_calcom_urls[' . $event . ']';
					$id      = 'tdc-' . $event;
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $labels[ $event ] ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html( $labels[ $event ] ); ?></legend>
								<p class="description" style="margin-bottom:1em"><?php echo esc_html( $pages[ $event ] ); ?></p>

								<div class="tdc-booking-choice" data-tdc-choice>
									<label for="<?php echo esc_attr( $id ); ?>-type-url">
										<input type="radio" id="<?php echo esc_attr( $id ); ?>-type-url" name="<?php echo esc_attr( $name ); ?>[type]" value="url" <?php checked( 'url', $setting['type'] ); ?>>
										<?php echo esc_html( $types['url'] ); ?>
									</label>
									<input type="url" id="<?php echo esc_attr( $id ); ?>-url" class="large-text code"
										name="<?php echo esc_attr( $name ); ?>[url]"
										value="<?php echo esc_attr( $setting['url'] ); ?>"
										placeholder="<?php echo esc_attr( $default ); ?>">
									<p class="description">
										<?php
										printf(
											/* translators: %s: de standaard Cal.com-link. */
											esc_html__( 'Leeg = de standaardlink %s.', '3ducation' ),
											'<code>' . esc_html( $default ) . '</code>'
										);
										?>
									</p>
								</div>

								<div class="tdc-booking-choice" data-tdc-choice>
									<label for="<?php echo esc_attr( $id ); ?>-type-email">
										<input type="radio" id="<?php echo esc_attr( $id ); ?>-type-email" name="<?php echo esc_attr( $name ); ?>[type]" value="email" <?php checked( 'email', $setting['type'] ); ?>>
										<?php echo esc_html( $types['email'] ); ?>
									</label>
									<div class="tdc-booking-inline">
										<input type="email" id="<?php echo esc_attr( $id ); ?>-email" class="regular-text code"
											name="<?php echo esc_attr( $name ); ?>[email]"
											value="<?php echo esc_attr( $setting['email'] ); ?>"
											placeholder="workshops@3ducation.be"
											aria-label="<?php echo esc_attr__( 'E-mailadres', '3ducation' ); ?>">
										<input type="text" id="<?php echo esc_attr( $id ); ?>-subject" class="regular-text"
											name="<?php echo esc_attr( $name ); ?>[subject]"
											value="<?php echo esc_attr( $setting['subject'] ); ?>"
											placeholder="<?php echo esc_attr__( 'Onderwerp (optioneel)', '3ducation' ); ?>"
											aria-label="<?php echo esc_attr__( 'Onderwerp van de e-mail (optioneel)', '3ducation' ); ?>">
									</div>
									<p class="description"><?php echo esc_html__( 'De bezoeker krijgt een nieuwe e-mail met dit adres (en het onderwerp) al ingevuld.', '3ducation' ); ?></p>
								</div>

								<div class="tdc-booking-choice" data-tdc-choice>
									<label for="<?php echo esc_attr( $id ); ?>-type-category">
										<input type="radio" id="<?php echo esc_attr( $id ); ?>-type-category" name="<?php echo esc_attr( $name ); ?>[type]" value="category" <?php checked( 'category', $setting['type'] ); ?> <?php disabled( ! $has_cats ); ?>>
										<?php echo esc_html( $types['category'] ); ?>
									</label>
									<?php if ( $has_cats ) : ?>
										<?php
										wp_dropdown_categories(
											array(
												'taxonomy'          => 'product_cat',
												'hide_empty'        => false,
												'hierarchical'      => true,
												'show_option_none'  => __( '— Kies een categorie —', '3ducation' ),
												'option_none_value' => 0,
												'selected'          => $setting['category'],
												'name'              => $name . '[category]',
												'id'                => $id . '-category',
												'class'             => '',
												'orderby'           => 'name',
											)
										);
										?>
										<p class="description"><?php echo esc_html__( 'De knop linkt naar het overzicht van deze categorie in de webshop.', '3ducation' ); ?></p>
									<?php else : ?>
										<p class="description"><?php echo esc_html__( 'WooCommerce is niet actief, dus er zijn geen webshopcategorieën om uit te kiezen.', '3ducation' ); ?></p>
									<?php endif; ?>
								</div>
							</fieldset>

							<p class="tdc-booking-status<?php echo $link['fallback'] ? ' is-fallback' : ''; ?>">
								<?php
								if ( $link['fallback'] && 'url' !== $setting['type'] ) {
									echo esc_html__( 'Het gekozen doel is leeg of bestaat niet meer, dus de knop gebruikt voorlopig de standaardlink.', '3ducation' );
									echo '<br>';
								}
								printf(
									/* translators: %s: de href die de knop nu heeft. */
									esc_html__( 'Nu actief: %s', '3ducation' ),
									'<code>' . esc_html( $link['href'] ) . '</code>'
								);
								echo ' — ' . esc_html( threeducation_booking_link_describe( $link ) );
								?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<script>
		// Wie in een veld typt of een categorie kiest, bedoelt die soort: zet het
		// bijbehorende keuzerondje meteen aan zodat de opgeslagen keuze klopt.
		document.querySelectorAll( '.tdc-booking [data-tdc-choice]' ).forEach( function ( box ) {
			var radio = box.querySelector( 'input[type="radio"]' );
			if ( ! radio || radio.disabled ) {
				return;
			}
			box.querySelectorAll( 'input:not([type="radio"]), select' ).forEach( function ( field ) {
				field.addEventListener( 'input', function () { radio.checked = true; } );
				field.addEventListener( 'change', function () { radio.checked = true; } );
			} );
		} );
	</script>
	<?php
}

/**
 * Het pad dat Cal.com's popup-embed kan openen voor deze URL, of '' als dat niet kan.
 *
 * Cal.com's embed.js verwacht een cal.com-link met een pad van de vorm
 * `<user>/<event-slug>`. Twee gevallen vallen daarbuiten en krijgen dus géén
 * popup — de knop blijft dan een gewone link:
 * - een pad van één segment: dat is een Events-pagina (`cal.com/<slug>`, de
 *   nieuwe vaste-datum ticketpagina's);
 * - een pad met een `events`-segment (`cal.com/<user>/events`): het overzicht
 *   van alle vaste-datum events, geen event type — de popup toont daar
 *   "Error Code: 404. Cal Link seems to be wrong.";
 * - een link naar een andere host, want de klant kan in wp-admin elke URL
 *   invullen en die hoeft geen Cal.com te zijn (mailto: en de eigen webshop
 *   vallen hier vanzelf ook af).
 *
 * Deze check niet "repareren" door hem weg te halen: dan laadt embed.js wel,
 * haalt cal-embed.js de href weg en doet de knop helemaal niets meer.
 *
 * @param string $url De definitieve href.
 * @return string Pad zonder schuine strepen aan de randen, of ''.
 */
function threeducation_calcom_popup_path_for_url( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( 'cal.com' !== $host && 'app.cal.com' !== $host && 'www.cal.com' !== $host ) {
		return '';
	}

	$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	if ( '' === $path || false === strpos( $path, '/' ) ) {
		return '';
	}
	if ( in_array( 'events', array_map( 'strtolower', explode( '/', $path ) ), true ) ) {
		return '';
	}

	return $path;
}

/**
 * Het popup-pad voor één event, of '' als de knop geen popup krijgt.
 *
 * @param string $event `workshop` of `feestje`.
 * @return string
 */
function threeducation_calcom_popup_path( $event ) {
	$link = threeducation_booking_link( $event );
	return $link['popup'];
}

/**
 * Attributen voor een knop die de Cal.com-popup opent.
 *
 * Rendert de data-attributen die `assets/cal-embed.js` (en Cal.com's embed.js)
 * verwachten, en zet het script in de wachtrij. Alleen aanroepen op een knop die
 * ook een `href` naar dezelfde agenda heeft, zodat de link blijft werken als het
 * externe script niet laadt. threeducation_booking_button_attrs() doet dat
 * allebei in één keer.
 *
 * @param string $event `workshop` of `feestje`.
 * @return string Ge-escapete attributenreeks, of '' als de URL geen popup-embed aankan.
 */
function threeducation_calcom_button_attrs( $event ) {
	$path = threeducation_calcom_popup_path( $event );
	if ( '' === $path ) {
		return '';
	}

	$parts     = explode( '/', $path );
	$namespace = sanitize_key( end( $parts ) );

	// Accentkleur van de popup, als theme.json-tokenslug i.p.v. een hex: de
	// workshop volgt de cyan workshops-pijler, het feestje staat magenta.
	$brands = array(
		'workshop' => 'cyan',
		'feestje'  => 'magenta',
	);
	$brand  = isset( $brands[ $event ] ) ? $brands[ $event ] : 'cyan';
	$brand  = (string) apply_filters( 'threeducation_calcom_brand', $brand, $event );

	wp_enqueue_script(
		'threeducation-cal-embed',
		threeducation_asset_url( 'cal-embed.js' ),
		array(),
		THREEDUCATION_VERSION,
		true
	);

	return sprintf(
		' data-cal-link="%s" data-cal-namespace="%s" data-cal-brand="%s" data-cal-config="%s"',
		esc_attr( $path ),
		esc_attr( $namespace ),
		esc_attr( sanitize_key( $brand ) ),
		esc_attr( wp_json_encode( array( 'layout' => 'month_view', 'useSlotsViewOnSmallScreen' => 'true' ) ) )
	);
}

/**
 * Alle attributen voor een boekingsknop in één keer: href, target/rel en — als
 * het doel een Cal.com-agenda is — de popup-attributen.
 *
 * Een externe website opent in een nieuw tabblad; een mailto:-link en een link
 * binnen de eigen site niet (een leeg tabblad naast het mailprogramma is
 * precies wat je niet wilt). De patterns op /workshops gebruiken dit.
 *
 * @param string $event `workshop` of `feestje`.
 * @return string Ge-escapete attributenreeks, begint met een spatie.
 */
function threeducation_booking_button_attrs( $event ) {
	$link  = threeducation_booking_link( $event );
	$attrs = ' href="' . esc_url( $link['href'] ) . '"';
	if ( $link['external'] ) {
		$attrs .= ' target="_blank" rel="noopener"';
	}
	return $attrs . threeducation_calcom_button_attrs( $event );
}

/* -------------------------------------------------------------------------
 * Paginacache legen na het bewaren van een instellingenscherm
 *
 * Live draait WP Super Cache: bezoekers krijgen een bewaarde HTML-kopie. Die
 * plugin leegt zijn cache bij het bewaren van een bericht, niet bij het
 * wijzigen van een optie — dus na een nieuwe boekingslink, footertekst,
 * melding, … bleef de oude versie staan tot de kopie verliep. Elke optie hier
 * komt in de HTML van (bijna) elke pagina terecht, dus we legen alles.
 * ---------------------------------------------------------------------- */

/** De opties van de instellingenschermen van het thema. */
function threeducation_page_cache_options() {
	return array(
		'threeducation_notice',
		'threeducation_popup',
		'threeducation_cookies',
		'threeducation_spotlights',
		'threeducation_trust_badges',
		'threeducation_calcom_urls',
		'threeducation_footer',
	);
}

/** Leeg de paginacache (WP Super Cache) als die plugin actief is. */
function threeducation_clear_page_cache() {
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
}

foreach ( threeducation_page_cache_options() as $threeducation_option ) {
	add_action( 'add_option_' . $threeducation_option, 'threeducation_clear_page_cache' );
	add_action( 'update_option_' . $threeducation_option, 'threeducation_clear_page_cache' );
}
unset( $threeducation_option );

/* -------------------------------------------------------------------------
 * Footer-gegevens (Instellingen -> Footer)
 *
 * De vier blokjes in de footer die in de praktijk wijzigen: openingsuren,
 * adres, telefoon/mail en de merkenrij. Ze staan hier als optie zodat de klant
 * ze kan aanpassen zonder de Site Editor te openen — dat laatste schrijft een
 * wp_template_part in de database en blokkeert daarna elke theme-update van de
 * footer. De structuur van de footer blijft dus van het thema; alleen deze
 * teksten komen uit de database. Gerenderd door patterns/footer.php.
 * ---------------------------------------------------------------------- */

/** De standaardteksten; een leeg veld valt hierop terug. */
function threeducation_footer_defaults() {
	return array(
		'openingsuren' => "Maandag & dinsdag: gesloten\nWoensdag: 14:00–18:00\nDonderdag: 10:00–13:00 & 14:00–18:00\nVrijdag: 10:00–13:00 & 14:00–18:00\nZaterdag: 10:00–17:00\nZondag: gesloten",
		'adres'        => "Vrasenestraat 40\n9100 Nieuwkerken-Waas",
		'telefoon'     => '+32 468 11 82 42',
		'email'        => 'info@3ducation.be',
		'merken'       => 'Verkooppunt van Creality · Elegoo · Bambu Lab · Polymaker · Winkle · SUNLU · Snapmaker · AURAPOL',
	);
}

/** Welke velden meerdere regels mogen bevatten. */
function threeducation_footer_multiline_keys() {
	return array( 'openingsuren', 'adres' );
}

/**
 * De actieve waarden: opgeslagen tekst, of de standaard als het veld leeg is.
 *
 * @return array<string,string>
 */
function threeducation_footer_values() {
	$defaults = threeducation_footer_defaults();
	$saved    = get_option( 'threeducation_footer', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$out = array();
	foreach ( $defaults as $key => $default ) {
		$value       = isset( $saved[ $key ] ) ? trim( (string) $saved[ $key ] ) : '';
		$out[ $key ] = ( '' === $value ) ? $default : $value;
	}

	return (array) apply_filters( 'threeducation_footer_values', $out );
}

/** Zet meerregelige tekst om naar veilige HTML met <br> ertussen. */
function threeducation_footer_multiline( $text ) {
	$lines = explode( "\n", (string) $text );
	$lines = array_filter( array_map( 'trim', $lines ), 'strlen' );

	return implode( '<br>', array_map( 'esc_html', $lines ) );
}

/** Het telefoonnummer als tel:-href, dus zonder spaties. */
function threeducation_footer_tel_href( $telefoon ) {
	return preg_replace( '/[^0-9+]/', '', (string) $telefoon );
}

/**
 * De betaalmethodes in de footer: bestandsnaam in assets/images/betaal/ =>
 * naam (alt-tekst). Dezelfde methodes en icoontjes als Mollie in de checkout
 * toont (de SVG's komen van Mollie). Cash staat er bewust niet bij: dat kan
 * alleen in de winkel via de kassa.
 */
function threeducation_footer_betaalmethodes() {
	return (array) apply_filters(
		'threeducation_footer_betaalmethodes',
		array(
			'bancontact'     => __( 'Bancontact', '3ducation' ),
			'kbc'            => __( 'KBC/CBC-Betaalknop', '3ducation' ),
			'belfius'        => __( 'Belfius Pay Button', '3ducation' ),
			'overschrijving' => __( 'Overschrijving', '3ducation' ),
			'ideal-wero'     => __( 'iDEAL | Wero', '3ducation' ),
		)
	);
}

/** Registreer de footergegevens bij de Settings API. */
function threeducation_footer_register_settings() {
	register_setting(
		'threeducation_footer',
		'threeducation_footer',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'threeducation_footer_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'threeducation_footer_register_settings' );

/**
 * Saneer de invoer: platte tekst, geen HTML.
 *
 * Leeg blijft leeg — dat is de manier om terug te vallen op de standaardtekst,
 * niet een fout. Regeleindes blijven alleen staan in de meerregelige velden.
 */
function threeducation_footer_sanitize( $input ) {
	$multiline = threeducation_footer_multiline_keys();
	$out       = array();

	foreach ( array_keys( threeducation_footer_defaults() ) as $key ) {
		$raw = isset( $input[ $key ] ) ? (string) wp_unslash( $input[ $key ] ) : '';

		if ( 'email' === $key ) {
			$raw         = trim( $raw );
			$out[ $key ] = ( '' === $raw ) ? '' : sanitize_email( $raw );
			continue;
		}

		if ( in_array( $key, $multiline, true ) ) {
			$raw         = str_replace( array( "\r\n", "\r" ), "\n", $raw );
			$out[ $key ] = trim( sanitize_textarea_field( $raw ) );
			continue;
		}

		$out[ $key ] = trim( sanitize_text_field( $raw ) );
	}

	return $out;
}

/** Voeg het instellingenscherm toe onder het menu Instellingen. */
function threeducation_footer_admin_menu() {
	add_options_page(
		__( 'Footer', '3ducation' ),
		__( 'Footer', '3ducation' ),
		'manage_options',
		'threeducation-footer',
		'threeducation_footer_render_admin_page'
	);
}
add_action( 'admin_menu', 'threeducation_footer_admin_menu' );

/** Render het scherm: één veld per footerblokje, met de standaard als placeholder. */
function threeducation_footer_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$defaults  = threeducation_footer_defaults();
	$multiline = threeducation_footer_multiline_keys();
	$saved     = get_option( 'threeducation_footer', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$labels = array(
		'openingsuren' => __( 'Openingsuren', '3ducation' ),
		'adres'        => __( 'Adres', '3ducation' ),
		'telefoon'     => __( 'Telefoonnummer', '3ducation' ),
		'email'        => __( 'E-mailadres', '3ducation' ),
		'merken'       => __( 'Merkenrij', '3ducation' ),
	);
	$hints  = array(
		'openingsuren' => __( 'Eén dag per regel. Enter maakt een nieuwe regel in de footer.', '3ducation' ),
		'adres'        => __( 'Straat op de eerste regel, postcode en gemeente op de tweede.', '3ducation' ),
		'telefoon'     => __( 'Zoals je het wil tonen, met spaties. De belknop maakt er zelf een geldig nummer van.', '3ducation' ),
		'email'        => __( 'Het adres onderaan de footer. Dit verandert niets aan waar de formulieren naartoe mailen.', '3ducation' ),
		'merken'       => __( 'Eén regel. Scheid de merken met " · ".', '3ducation' ),
	);
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Footer', '3ducation' ); ?></h1>
		<p><?php echo esc_html__( 'De teksten in de footer die je zelf kan bijwerken. Laat een veld leeg om terug te vallen op de standaardtekst.', '3ducation' ); ?></p>
		<p><?php echo esc_html__( 'Pas de footer niet aan via Vormgeving → Editor: die bewaart een eigen kopie in de database en dan komen latere aanpassingen aan de website niet meer door.', '3ducation' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'threeducation_footer' ); ?>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $defaults as $key => $default ) :
					$value = isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';
					?>
					<tr>
						<th scope="row">
							<label for="tdf-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></label>
						</th>
						<td>
							<?php if ( in_array( $key, $multiline, true ) ) : ?>
								<textarea id="tdf-<?php echo esc_attr( $key ); ?>" class="large-text" rows="<?php echo ( 'openingsuren' === $key ) ? 6 : 3; ?>"
									name="threeducation_footer[<?php echo esc_attr( $key ); ?>]"
									placeholder="<?php echo esc_attr( $default ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
							<?php else : ?>
								<input type="<?php echo ( 'email' === $key ) ? 'email' : 'text'; ?>" id="tdf-<?php echo esc_attr( $key ); ?>" class="large-text"
									name="threeducation_footer[<?php echo esc_attr( $key ); ?>]"
									value="<?php echo esc_attr( $value ); ?>"
									placeholder="<?php echo esc_attr( $default ); ?>">
							<?php endif; ?>
							<p class="description"><?php echo esc_html( $hints[ $key ] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Winkel-URL's opzoeken in plaats van hardcoderen
 *
 * WooCommerce' categoriebasis komt uit een VERTAALBARE string: zodra de
 * NL-vertaling actief is wordt "product-category" stilletjes
 * "product-categorie", en elk vast pad in een pattern geeft een 404. Datzelfde
 * geldt voor de account-, winkelwagen- en afrekenpagina, die bovendien door de
 * beheerder verplaatst kunnen worden. Daarom worden ze hier opgezocht.
 * ---------------------------------------------------------------------- */

/**
 * De URL van een productcategorie, opgezocht op slug.
 *
 * @param string $slug     De categorie-slug, bv. 'filamenten'.
 * @param string $fallback Waar de link heen gaat als de categorie niet bestaat.
 *                         Leeg = de winkelpagina.
 * @return string
 */
function threeducation_product_cat_url( $slug, $fallback = '' ) {
	if ( '' === $fallback ) {
		$fallback = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'shop' )
			: home_url( '/' );
	}

	if ( ! taxonomy_exists( 'product_cat' ) ) {
		return $fallback;
	}

	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) ) {
		return $fallback;
	}

	$url = get_term_link( $term );

	return is_wp_error( $url ) ? $fallback : $url;
}

/**
 * De URL van een WooCommerce-winkelpagina (shop, cart, checkout, myaccount).
 *
 * Valt terug op de home-URL als WooCommerce niet actief is, zodat een pattern
 * nooit een lege href rendert.
 */
function threeducation_wc_page_url( $page ) {
	if ( ! function_exists( 'wc_get_page_permalink' ) ) {
		return home_url( '/' );
	}

	$url = wc_get_page_permalink( $page );

	return $url ? $url : home_url( '/' );
}

/* -------------------------------------------------------------------------
 * Kleurvlakjes in de filter-zijbalk (Producten -> Attributen -> Kleur)
 *
 * Voegt een kleurkiezer toe bij elke term van het attribuut "Kleur" (pa_kleur)
 * en toont de bijhorende kleurbolletjes automatisch in WooCommerce's eigen
 * filter-zijbalk (desktop én mobiele overlay, incl. "Meer tonen"), zonder
 * extra plugin of front-end JavaScript. Bekende kleurnamen krijgen meteen een
 * standaardkleur; onbekende termen (zoals "basis pakket") blijven zonder bolletje.
 * ---------------------------------------------------------------------- */

/** Zoek de attribuutnaam (bv. 'kleur') van het kleur-attribuut op. */
function threeducation_color_attribute_name() {
	if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
		return '';
	}
	$candidates = array( 'kleur', 'color', 'colour' );
	foreach ( wc_get_attribute_taxonomies() as $tax ) {
		$name  = strtolower( $tax->attribute_name );
		$label = strtolower( trim( $tax->attribute_label ) );
		if ( in_array( $name, $candidates, true ) || 'kleur' === $label ) {
			return $tax->attribute_name;
		}
	}
	return '';
}

/**
 * Standaardkleuren (CSS background-waarde) per slug voor bestaande kleuren.
 * Een handmatig gekozen hex-kleur in wp-admin heeft altijd voorrang.
 *
 * @return array<string,string>
 */
function threeducation_color_swatch_defaults() {
	return array(
		'wit'              => '#ffffff',
		'zwart'            => '#18191f',
		'grijs'            => '#8a8d99',
		'zilver'           => 'linear-gradient(135deg, #e5e7eb 0%, #9ca3af 55%, #f3f4f6 100%)',
		'beige'            => '#dcc9a6',
		'bruin'            => '#7a4b2a',
		'brons'            => 'linear-gradient(135deg, #c68b59 0%, #7d4e24 60%, #d9a06c 100%)',
		'koper'            => 'linear-gradient(135deg, #d97a4a 0%, #9b4722 60%, #e6956a 100%)',
		'goud'             => 'linear-gradient(135deg, #f3d27a 0%, #b8860b 60%, #f7e3a1 100%)',
		'geel'             => '#f5c518',
		'oranje'           => '#f77f00',
		'rood'             => '#dc2626',
		'roze'             => '#ec4899',
		'magenta'          => '#e6186c',
		'paars'            => '#7c3aed',
		'blauw'            => '#2563eb',
		'lichtblauw'       => '#38bdf8',
		'donkerblauw'      => '#1e3a8a',
		'turquoise'        => '#0fb1bf',
		'cyaan'            => '#0fb1bf',
		'groen'            => '#16a34a',
		'lichtgroen'       => '#84cc16',
		'donkergroen'      => '#166534',
		'multicolor'       => 'conic-gradient(#e6186c, #f7941e, #f5c518, #16a34a, #0fb1bf, #7c3aed, #e6186c)',
		'regenboog'        => 'conic-gradient(#e6186c, #f7941e, #f5c518, #16a34a, #0fb1bf, #7c3aed, #e6186c)',
		'rainbow'          => 'conic-gradient(#e6186c, #f7941e, #f5c518, #16a34a, #0fb1bf, #7c3aed, #e6186c)',
		'transparant'      => 'repeating-conic-gradient(#d4d4d8 0% 25%, #ffffff 0% 50%) 50% / 8px 8px',
		'doorzichtig'      => 'repeating-conic-gradient(#d4d4d8 0% 25%, #ffffff 0% 50%) 50% / 8px 8px',
		'glow-in-the-dark' => 'radial-gradient(circle, #bef264 0%, #4ade80 100%)',
	);
}

/** Los de CSS background-waarde voor één kleurterm op (opgeslagen hex of standaard). */
function threeducation_resolve_color_swatch( WP_Term $term ) {
	$saved = sanitize_hex_color( (string) get_term_meta( $term->term_id, '_3du_swatch_color', true ) );
	if ( $saved ) {
		return $saved;
	}
	$defaults = threeducation_color_swatch_defaults();
	$slug     = strtolower( $term->slug );
	return isset( $defaults[ $slug ] ) ? $defaults[ $slug ] : '';
}

/** Registreer het kleurkiezer-veld en de voorbeeldkolom voor het kleur-attribuut in wp-admin. */
function threeducation_register_color_swatch_admin_hooks() {
	$attr_name = threeducation_color_attribute_name();
	if ( '' === $attr_name ) {
		return;
	}
	$taxonomy = wc_attribute_taxonomy_name( $attr_name );
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return;
	}

	add_action( "{$taxonomy}_add_form_fields", 'threeducation_color_swatch_add_field' );
	add_action( "{$taxonomy}_edit_form_fields", 'threeducation_color_swatch_edit_field', 10, 2 );
	add_action( "created_{$taxonomy}", 'threeducation_color_swatch_save_field' );
	add_action( "edited_{$taxonomy}", 'threeducation_color_swatch_save_field' );
	add_filter( "manage_edit-{$taxonomy}_columns", 'threeducation_color_swatch_admin_column' );
	add_filter( "manage_{$taxonomy}_custom_column", 'threeducation_color_swatch_admin_column_content', 10, 3 );
}
add_action( 'admin_init', 'threeducation_register_color_swatch_admin_hooks' );

/** Veld bij "Nieuwe kleur toevoegen". */
function threeducation_color_swatch_add_field() {
	wp_nonce_field( 'threeducation_save_swatch', 'threeducation_swatch_nonce' );
	?>
	<div class="form-field">
		<label for="threeducation-swatch-hex"><?php echo esc_html__( 'Kleurvlakje (filter-zijbalk)', '3ducation' ); ?></label>
		<div style="display:flex;align-items:center;gap:8px;margin-top:4px;">
			<input type="color" id="threeducation-swatch-picker" value="#e6186c" style="width:42px;height:32px;padding:2px;cursor:pointer;" oninput="document.getElementById('threeducation-swatch-hex').value=this.value;">
			<input type="text" id="threeducation-swatch-hex" name="threeducation_swatch_color" value="" placeholder="#rrggbb" style="width:110px;" oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)){document.getElementById('threeducation-swatch-picker').value=this.value;}">
			<button type="button" class="button" onclick="document.getElementById('threeducation-swatch-hex').value='';"><?php echo esc_html__( 'Leeg / standaard', '3ducation' ); ?></button>
		</div>
		<p class="description"><?php echo esc_html__( 'Laat leeg om de automatische kleur (voor standaardkleuren) te gebruiken, of kies zelf een kleur.', '3ducation' ); ?></p>
	</div>
	<?php
}

/** Veld bij "Kleur bewerken". */
function threeducation_color_swatch_edit_field( $term ) {
	$saved   = sanitize_hex_color( (string) get_term_meta( $term->term_id, '_3du_swatch_color', true ) );
	$preview = $saved ? $saved : threeducation_resolve_color_swatch( $term );
	$picker  = ( $saved && preg_match( '/^#[0-9a-fA-F]{6}$/', $saved ) ) ? $saved : ( preg_match( '/^#[0-9a-fA-F]{6}$/', $preview ) ? $preview : '#e6186c' );
	wp_nonce_field( 'threeducation_save_swatch', 'threeducation_swatch_nonce' );
	?>
	<tr class="form-field">
		<th scope="row"><label for="threeducation-swatch-hex"><?php echo esc_html__( 'Kleurvlakje (filter-zijbalk)', '3ducation' ); ?></label></th>
		<td>
			<div style="display:flex;align-items:center;gap:8px;">
				<input type="color" id="threeducation-swatch-picker" value="<?php echo esc_attr( $picker ); ?>" style="width:42px;height:32px;padding:2px;cursor:pointer;" oninput="document.getElementById('threeducation-swatch-hex').value=this.value;">
				<input type="text" id="threeducation-swatch-hex" name="threeducation_swatch_color" value="<?php echo esc_attr( $saved ); ?>" placeholder="#rrggbb" style="width:110px;" oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)){document.getElementById('threeducation-swatch-picker').value=this.value;}">
				<button type="button" class="button" onclick="document.getElementById('threeducation-swatch-hex').value='';"><?php echo esc_html__( 'Leeg / standaard', '3ducation' ); ?></button>
			</div>
			<p class="description"><?php echo esc_html__( 'Kies een kleur voor het bolletje in de webshop-zijbalk. Laat leeg voor de standaardkleur (of geen bolletje bij niet-kleuren).', '3ducation' ); ?></p>
		</td>
	</tr>
	<?php
}

/** Sla het gekozen kleurvlakje op. */
function threeducation_color_swatch_save_field( $term_id ) {
	if ( ! isset( $_POST['threeducation_swatch_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['threeducation_swatch_nonce'] ) ), 'threeducation_save_swatch' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}
	$raw   = isset( $_POST['threeducation_swatch_color'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['threeducation_swatch_color'] ) ) ) : '';
	$color = sanitize_hex_color( $raw );
	if ( $color ) {
		update_term_meta( $term_id, '_3du_swatch_color', $color );
	} else {
		delete_term_meta( $term_id, '_3du_swatch_color' );
	}
}

/** Toon een kleine kleurstip-kolom in het overzicht van Kleur-termen. */
function threeducation_color_swatch_admin_column( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'name' === $key ) {
			$new['swatch'] = __( 'Kleur', '3ducation' );
		}
	}
	return $new;
}

function threeducation_color_swatch_admin_column_content( $content, $column, $term_id ) {
	if ( 'swatch' !== $column ) {
		return $content;
	}
	$attr_name = threeducation_color_attribute_name();
	if ( '' === $attr_name ) {
		return $content;
	}
	$term = get_term( $term_id, wc_attribute_taxonomy_name( $attr_name ) );
	if ( ! $term instanceof WP_Term || is_wp_error( $term ) ) {
		return $content;
	}
	$bg = threeducation_resolve_color_swatch( $term );
	if ( '' === $bg ) {
		return '<span style="color:#8a8d99;">—</span>';
	}
	return '<span style="display:inline-block;width:18px;height:18px;border-radius:50%;background:' . esc_attr( $bg ) . ';box-shadow:inset 0 0 0 1px rgba(20,21,26,0.22);vertical-align:middle;"></span>';
}

/**
 * Print dynamische CSS-regels voor elk kleurbolletje in de filter-zijbalk.
 * Werkt zowel voor server-rendered items als dynamisch via WooCommerce's
 * Interactivity API ("Meer tonen", filteren en de mobiele filter-overlay).
 */
function threeducation_output_color_swatch_css() {
	if ( ! function_exists( 'is_woocommerce' ) || ! ( is_shop() || is_product_taxonomy() || is_search() ) ) {
		return;
	}
	$attr_name = threeducation_color_attribute_name();
	if ( '' === $attr_name ) {
		return;
	}
	$taxonomy = wc_attribute_taxonomy_name( $attr_name );
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return;
	}

	$safe_attr = preg_replace( '/[^a-z0-9_-]/i', '', $attr_name );
	$rules     = array();
	foreach ( $terms as $term ) {
		$bg = threeducation_resolve_color_swatch( $term );
		if ( '' === $bg ) {
			continue;
		}
		$safe_slug = preg_replace( '/[^a-z0-9_-]/i', '', $term->slug );
		if ( '' === $safe_slug ) {
			continue;
		}
		$for     = 'attribute/' . $safe_attr . '-' . $safe_slug;
		$rules[] = '.shop-filters label[for="' . $for . '"] .wc-block-product-filter-checkbox-list__text::before{content:"";background:' . $bg . ';}';
	}

	if ( empty( $rules ) ) {
		return;
	}

	echo "<style id=\"3ducation-color-swatches\">\n" . implode( "\n", $rules ) . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- slugs zijn geschoond en bg komt uit sanitize_hex_color of vaste defaults.
}
add_action( 'wp_head', 'threeducation_output_color_swatch_css', 30 );
