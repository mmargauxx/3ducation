<?php
/**
 * Title: Product spotlight (drie producten)
 * Slug: 3ducation/product-banner
 * Categories: 3ducation, banner, woocommerce
 * Description: Compacte horizontale rij met maximaal drie uitgelichte producten bovenaan de webshop. Op een categoriepagina enkel getoond als die categorie eigen uitgelichte producten heeft.
 */

if ( ! function_exists( 'wc_get_product' ) ) {
	return;
}

$spotlights    = threeducation_spotlight_products();
$eyebrow_label = esc_html__( 'Uitgelicht', '3ducation' );
if ( function_exists( 'is_product_category' ) && is_product_category() ) {
	$queried = get_queried_object();
	if ( $queried instanceof WP_Term ) {
		$spotlights    = threeducation_get_category_spotlight_products( $queried->term_id );
		$eyebrow_label = esc_html( $queried->name ) . ' · ' . esc_html__( 'Uitgelicht', '3ducation' );
	}
}
if ( empty( $spotlights ) ) {
	return;
}
?>
<!-- wp:group {"align":"wide","className":"spotlights-wrap","layout":{"type":"constrained","wideSize":"1200px"}} -->
<div class="wp-block-group alignwide spotlights-wrap"><!-- wp:paragraph {"className":"spotlights-label","fontSize":"small","fontFamily":"display"} -->
<p class="spotlights-label has-display-font-family has-small-font-size"><?php echo $eyebrow_label; // reeds ge-escaped ?></p>
<!-- /wp:paragraph -->

<!-- wp:html -->
<div class="spotlights">
<?php
foreach ( $spotlights as $product ) :
	$permalink = get_permalink( $product->get_id() );
	$title     = $product->get_name();
	$price     = $product->get_price_html();
	$image     = $product->get_image( 'woocommerce_thumbnail' );
	$eyebrow   = '';
	$terms     = get_the_terms( $product->get_id(), 'product_cat' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		$eyebrow = $terms[0]->name;
	}
	?>
	<a class="spotlight-card spotlight-card--magenta" href="<?php echo esc_url( $permalink ); ?>">
		<span class="spotlight-card__media"><?php echo wp_kses_post( $image ); ?></span>
		<span class="spotlight-card__body">
			<?php if ( '' !== $eyebrow ) : ?>
				<span class="spotlight-card__eyebrow"><?php echo esc_html( $eyebrow ); ?></span>
			<?php endif; ?>
			<span class="spotlight-card__title"><?php echo esc_html( $title ); ?></span>
			<span class="spotlight-card__foot">
				<?php if ( '' !== $price ) : ?>
					<span class="spotlight-card__price"><?php echo wp_kses_post( $price ); ?></span>
				<?php endif; ?>
				<span class="spotlight-card__cta" aria-hidden="true">&rarr;</span>
			</span>
		</span>
	</a>
<?php endforeach; ?>
</div>
<!-- /wp:html --></div>
<!-- /wp:group -->
