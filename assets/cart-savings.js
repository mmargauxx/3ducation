/**
 * Block cart + checkout: a "Je bespaart € …" row under the totals.
 *
 * WooCommerce has no totals row for product sale prices (the subtotal is
 * already the sale price), and on phones the theme hides the sale badge and
 * the struck-through unit price to keep one price per line (custom.css). This
 * row keeps the discount visible: sum of (regular price − price) × quantity
 * over the cart items, read from the cart data store (wc/store/cart), the
 * same fields WooCommerce's own "Bespaar" badge uses. Items at price 0 are
 * skipped. Only shown when there is something to save.
 *
 * Why not a SlotFill (ExperimentalOrderMeta)? WordPress renders a Fill into
 * ONE slot only, and the checkout has two order summaries (the collapsible
 * one at the top on phones + the one near the order button). The top one
 * stayed empty. So the row is placed in every order-meta container directly
 * (the same containers the SlotFill would use), kept in sync with the store
 * and a MutationObserver for when React re-renders them. Plain JS, no build.
 */
( function () {
	var wp = window.wp || {};
	var wc = window.wc || {};
	if ( ! wp.data || ! wc.priceFormat ) {
		return;
	}

	var label = ( window.threeducationCartSavings && window.threeducationCartSavings.label ) || 'Je bespaart';
	var CLASS = 'threeducation-savings';

	function currentText() {
		var store = wp.data.select( 'wc/store/cart' );
		var cart = store && store.getCartData && store.getCartData();
		if ( ! cart || ! cart.items ) {
			return '';
		}
		var total = 0;
		cart.items.forEach( function ( item ) {
			var prices = item.prices || {};
			var regular = parseInt( prices.regular_price, 10 );
			var price = parseInt( prices.price, 10 );
			// price 0 = a bundled child priced through its parent (WPC
			// Product Bundles) or a free item: not a discount.
			if ( price > 0 && regular > price ) {
				total += ( regular - price ) * ( item.quantity || 1 );
			}
		} );
		if ( total <= 0 ) {
			return '';
		}
		return wc.priceFormat.formatPrice( total, wc.priceFormat.getCurrencyFromPriceResponse( cart.totals ) );
	}

	function buildRow( text ) {
		var row = document.createElement( 'div' );
		row.className = CLASS + ' wc-block-components-totals-wrapper';
		var item = document.createElement( 'div' );
		item.className = 'wc-block-components-totals-item';
		var lab = document.createElement( 'span' );
		lab.className = 'wc-block-components-totals-item__label';
		lab.textContent = label;
		var val = document.createElement( 'span' );
		val.className = 'wc-block-formatted-money-amount wc-block-components-formatted-money-amount wc-block-components-totals-item__value';
		val.setAttribute( 'translate', 'no' );
		val.textContent = text;
		item.appendChild( lab );
		item.appendChild( val );
		row.appendChild( item );
		return row;
	}

	var syncing = false;
	function sync() {
		if ( syncing ) {
			return;
		}
		syncing = true;
		var text = currentText();
		document.querySelectorAll( '.wc-block-components-order-meta' ).forEach( function ( meta ) {
			var rows = meta.querySelectorAll( ':scope > .' + CLASS );
			if ( ! text ) {
				rows.forEach( function ( r ) { r.remove(); } );
				return;
			}
			for ( var i = 1; i < rows.length; i++ ) {
				rows[ i ].remove();
			}
			var row = rows[ 0 ];
			if ( ! row ) {
				meta.insertBefore( buildRow( text ), meta.firstChild );
				return;
			}
			var val = row.querySelector( '.wc-block-components-totals-item__value' );
			if ( val && val.textContent !== text ) {
				val.textContent = text;
			}
		} );
		syncing = false;
	}

	var queued = false;
	function schedule() {
		if ( queued ) {
			return;
		}
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			sync();
		} );
	}

	wp.data.subscribe( schedule );
	new window.MutationObserver( function ( mutations ) {
		// Ignore mutations caused by our own rows.
		for ( var i = 0; i < mutations.length; i++ ) {
			var t = mutations[ i ].target;
			if ( ! ( t.closest && t.closest( '.' + CLASS ) ) ) {
				schedule();
				return;
			}
		}
	} ).observe( document.body, { childList: true, subtree: true } );
	schedule();
} )();
