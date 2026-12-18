<?php
/**
 * Title: Showroom &amp; fotogalerij
 * Slug: 3ducation/showroom
 * Categories: 3ducation
 * Description: Physical showroom &amp; shop introduction in Nieuwkerken-Waas paired with three showroom and product photos.
 */
?>
<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"className":"home-showroom","layout":{"type":"constrained","wideSize":"1240px"}} -->
<div class="wp-block-group alignwide home-showroom" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:group {"className":"showroom-head","layout":{"type":"default"}} -->
<div class="wp-block-group showroom-head"><!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Welkom in onze winkel</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"style":{"color":{"text":"var:preset|color|ink-soft"}},"fontSize":"large"} -->
<p class="has-text-color has-large-font-size" style="color:var(--wp--preset--color--ink-soft)">Showroom, winkel, herstellingen en workshops onder één dak. Kom printers aan het werk zien, bekijk onze filamenten met voorbeelden en krijg persoonlijk advies.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"showroom-meta","layout":{"type":"default"}} -->
<div class="wp-block-group showroom-meta"><!-- wp:paragraph {"fontSize":"small","style":{"color":{"text":"var:preset|color|ink-soft"}}} -->
<p class="has-text-color has-small-font-size" style="color:var(--wp--preset--color--ink-soft)"><strong>Vrasenestraat 40, 9100 Nieuwkerken-Waas</strong><br>Open van woensdag t.e.m. zaterdag · Parkeren voor de deur.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"fontSize":"small"} -->
<div class="wp-block-buttons has-custom-font-size has-small-font-size"><!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="/contact">Contact &amp; openingsuren</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:spacer {"height":"var:preset|spacing|40"} -->
<div style="height:var(--wp--preset--spacing--40)" aria-hidden="true" class="wp-block-spacer"></div>
<!-- /wp:spacer -->

<!-- wp:group {"className":"proof-row","layout":{"type":"default"}} -->
<div class="wp-block-group proof-row"><!-- wp:image {"className":"proof-photo","sizeSlug":"large","linkDestination":"custom"} -->
<figure class="wp-block-image size-large proof-photo"><a href="<?php echo esc_url( threeducation_product_cat_url( '3d-printers' ) ); ?>"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/home-showroom-2026.jpg' ) ); ?>" alt="<?php echo esc_attr__( 'De showroom van 3DUCATION met printers en materialen. Bekijk 3D-printers.', '3ducation' ); ?>"/></a><figcaption class="wp-element-caption"><?php echo esc_html__( '3D-printers', '3ducation' ); ?></figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"className":"proof-photo","sizeSlug":"large","linkDestination":"custom"} -->
<figure class="wp-block-image size-large proof-photo"><a href="/over-ons"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/home-print-2026.jpg' ) ); ?>" alt="<?php echo esc_attr__( 'Twee handen houden een geprinte beer vast. Lees meer over ons.', '3ducation' ); ?>"/></a><figcaption class="wp-element-caption"><?php echo esc_html__( 'Over ons', '3ducation' ); ?></figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"className":"proof-photo","sizeSlug":"large","linkDestination":"custom"} -->
<figure class="wp-block-image size-large proof-photo"><a href="<?php echo esc_url( threeducation_product_cat_url( 'filamenten' ) ); ?>"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/home-filamentwand-2026.jpg' ) ); ?>" alt="<?php echo esc_attr__( 'De filamentwand in de winkel, vol kleuren. Bekijk filamenten.', '3ducation' ); ?>"/></a><figcaption class="wp-element-caption"><?php echo esc_html__( 'Filamenten', '3ducation' ); ?></figcaption></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
