( function () {
	'use strict';
	document.querySelectorAll( '[data-relationship-swap]' ).forEach( function ( button ) {
		button.hidden = false;
		button.addEventListener( 'click', function () {
			var reversed = button.getAttribute( 'aria-pressed' ) !== 'true';
			button.setAttribute( 'aria-pressed', String( reversed ) );
			var row = button.closest( 'dd' );
			row.querySelector( '[data-relationship-summary]' ).textContent = reversed ? button.dataset.reverse : button.dataset.forward;
			var link = row.querySelector( '[data-relationship-tree]' );
			if ( link ) { link.href = reversed ? button.dataset.reverseUrl : button.dataset.forwardUrl; }
		} );
	} );
	var help = document.querySelector( '[data-identity-help]' );
	if ( help ) {
		var helpButton = help.querySelector( 'button' );
		var tip = help.querySelector( '[role="tooltip"]' );
		var pinned = false;
		var showTip = function ( visible ) {
			tip.hidden = ! visible;
			helpButton.setAttribute( 'aria-expanded', String( visible ) );
			if ( visible ) {
				tip.style.transform = '';
				var bounds = tip.getBoundingClientRect();
				var shift = Math.max( 0, 16 - bounds.left ) - Math.max( 0, bounds.right - document.documentElement.clientWidth + 16 );
				tip.style.transform = 'translateX(' + shift + 'px)';
			}
		};
		help.addEventListener( 'mouseenter', function () { showTip( true ); } );
		help.addEventListener( 'mouseleave', function () {
			if ( ! pinned && document.activeElement !== helpButton ) { showTip( false ); }
		} );
		helpButton.addEventListener( 'focus', function () { showTip( true ); } );
		helpButton.addEventListener( 'blur', function () { pinned = false; showTip( false ); } );
		helpButton.addEventListener( 'click', function () { pinned = ! pinned; showTip( pinned ); } );
		document.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) { pinned = false; showTip( false ); }
		} );
		document.addEventListener( 'click', function ( event ) {
			if ( ! help.contains( event.target ) ) { pinned = false; showTip( false ); }
		} );
	}
}() );
