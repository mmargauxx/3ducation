/**
 * Block cart + checkout: a "Je bespaart € …" row under the totals.
 *
 * WooCommerce has no totals row for product sale prices (the subtotal is
 * already the sale price), and on phones the theme hides the sale badge and
 * the struck-through unit price to keep one price per line (custom.css). This
 * row keeps the discount visible: sum of (regular price − price) × quantity
 * over the cart items, from the Store API data the blocks already have.
 * Only rendered when there is something to save.
 *
 * Plain JS (no build step): wp.element.createElement instead of JSX. Fills the
 * ExperimentalOrderMeta slot, which cart and checkout both render below the
 * totals.
 */
( function () {
	var wp = window.wp || {};
	var wc = window.wc || {};
	if ( ! wp.plugins || ! wp.element || ! wc.blocksCheckout || ! wc.priceFormat ) {
		return;
	}

	var el = wp.element.createElement;
	var checkout = wc.blocksCheckout;
	var label = ( window.threeducationCartSavings && window.threeducationCartSavings.label ) || 'Je bespaart';

	function savings( cart ) {
		var total = 0;
		( ( cart && cart.cartItems ) || [] ).forEach( function ( item ) {
			var prices = item.prices || {};
			var regular = parseInt( prices.regular_price, 10 );
			var price = parseInt( prices.price, 10 );
			if ( regular > price ) {
				total += ( regular - price ) * ( item.quantity || 1 );
			}
		} );
		return total;
	}

	function Savings( props ) {
		var cart = props.cart;
		var amount = savings( cart );
		if ( amount <= 0 ) {
			return null;
		}
		return el(
			checkout.TotalsWrapper,
			{ className: 'threeducation-savings' },
			el( checkout.TotalsItem, {
				label: label,
				value: amount,
				currency: wc.priceFormat.getCurrencyFromPriceResponse( cart.cartTotals ),
			} )
		);
	}

	wp.plugins.registerPlugin( 'threeducation-cart-savings', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( checkout.ExperimentalOrderMeta, null, el( Savings ) );
		},
	} );
} )();
