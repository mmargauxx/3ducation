<?php
/**
 * Title: Category chips (shop)
 * Slug: 3ducation/product-spotlights
 * Categories: 3ducation, woocommerce
 * Description: Compacte navigatiebalk met de hoofdcategorieën (naam + aantal producten) in de volgorde uit Producten → Categorieën. Subcategorieën worden bewust niet getoond; verfijnen per merk gebeurt via de filter-zijbalk.
 */

$default_cat = (int) get_option( 'default_product_cat' );
$terms       = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'parent'     => 0,
		'hide_empty' => true,
		'orderby'    => 'menu_order',
		'order'      => 'ASC',
		'exclude'    => array_filter( array( $default_cat ) ),
		'number'     => 12,
	)
);
if ( is_wp_error( $terms ) || empty( $terms ) ) {
	return;
}

// Markeer de actieve hoofdcategorie (ook wanneer de bezoeker op een subcategorie zit).
$active_top_id = 0;
if ( function_exists( 'is_product_category' ) && is_product_category() ) {
	$queried = get_queried_object();
	if ( $queried instanceof WP_Term ) {
		if ( 0 === (int) $queried->parent ) {
			$active_top_id = (int) $queried->term_id;
		} else {
			$ancestors     = get_ancestors( (int) $queried->term_id, 'product_cat', 'taxonomy' );
			$active_top_id = ! empty( $ancestors ) ? (int) end( $ancestors ) : (int) $queried->term_id;
		}
	}
}
?>
<!-- wp:group {"align":"wide","className":"cat-chips-wrap","layout":{"type":"constrained","wideSize":"1200px"}} -->
<div class="wp-block-group alignwide cat-chips-wrap"><!-- wp:html -->
<nav class="cat-chips category-chips-container" aria-label="<?php echo esc_attr__( 'Productcategorieën', '3ducation' ); ?>">
<?php
foreach ( $terms as $term ) :
	$link = get_term_link( $term );
	if ( is_wp_error( $link ) ) {
		continue;
	}
	$count     = number_format_i18n( (int) $term->count );
	$is_active = ( (int) $term->term_id === $active_top_id );
	$classes   = 'cat-chip cat-chip--magenta' . ( $is_active ? ' is-active' : '' );
	?>
	<a class="<?php echo esc_attr( $classes ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( $link ); ?>"><span class="cat-chip__name"><?php echo esc_html( $term->name ); ?></span> <span class="cat-chip__count"><?php echo esc_html( $count ); ?></span></a>
<?php endforeach; ?>
</nav>
<!-- /wp:html --></div>
<!-- /wp:group -->
