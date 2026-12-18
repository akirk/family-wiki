/* Relationship dialog using Agentree's path and layout functions (see lib/agentree). */
( function () {
	'use strict';
	window.FamilypediaRelatedView = function ( explorer, people, selectPerson ) {
		var words = JSON.parse( explorer.querySelector( '[data-related-labels]' ).textContent );
		var model;
		var engine = window.FamilypediaKinship;
		var dialog = document.createElement( 'dialog' );
		dialog.className = 'familypedia-related';
		dialog.setAttribute( 'aria-label', words.title );
		var previousHash = '';
		var linkHash = '';
		var pendingFirst = null;
		var picking = node( 'div', '', 'familypedia-related__picking' );
		picking.hidden = true;
		picking.setAttribute( 'role', 'status' );
		picking.appendChild( node( 'span', words.pick_tree ) );
		picking.appendChild( button( words.cancel, function () {
			var first = pendingFirst; pendingFirst = null; picking.hidden = true; open( first, selects[1].value );
		} ) );
		explorer.querySelector( '.familypedia-explorer__body' ).before( picking );
		function node( tag, text, className ) {
			var result = document.createElement( tag );
			if ( text ) { result.textContent = text; }
			if ( className ) { result.className = className; }
			return result;
		}
		function button( text, action ) {
			var result = node( 'button', text, 'familypedia-button' ); result.type = 'button'; result.addEventListener( 'click', action ); return result;
		}
		var heading = node( 'header' );
		heading.appendChild( node( 'h2', words.title ) );
		var copy = button( words.copy, function () {
			var url = new URL( window.location.href ); url.hash = linkHash;
			function fallback() { window.prompt( words.link, url.href ); }
			if ( ! navigator.clipboard ) { fallback(); return; }
			navigator.clipboard.writeText( url.href ).then( function () { copy.textContent = words.copied; }, fallback );
		} );
		heading.appendChild( copy );
		heading.appendChild( button( words.close, function () { dialog.close(); } ) );
		dialog.appendChild( heading );
		var pickers = node( 'div', '', 'familypedia-related__pickers' );
		var keys = Object.keys( people ).sort( function ( a, b ) { return ( people[a].picker_label || people[a].title ).localeCompare( people[b].picker_label || people[b].title ); } );
		var selects = [words.first, words.second].map( function ( text ) {
			var label = node( 'label', text );
			var input = node( 'select' );
			var empty = node( 'option', words.choose ); empty.value = ''; input.appendChild( empty );
			keys.forEach( function ( id ) {
				var option = node( 'option', people[id].picker_label || people[id].title );
				option.value = id; input.appendChild( option );
			} );
			input.addEventListener( 'change', draw ); label.appendChild( input );
			if ( explorer.dataset.me && people[explorer.dataset.me] ) {
				var me = button( words.me, function () { input.value = explorer.dataset.me; draw(); } );
				me.className = 'familypedia-related__me';
				me.setAttribute( 'aria-label', words.use_me );
				label.appendChild( me );
			}
			pickers.appendChild( label ); return input;
		} );
		var swap = button( '', function () {
			var first = selects[0].value; selects[0].value = selects[1].value; selects[1].value = first; draw();
		} );
		swap.setAttribute( 'aria-label', words.swap ); swap.title = words.swap;
		var swapIcon = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		swapIcon.setAttribute( 'viewBox', '0 0 24 24' ); swapIcon.setAttribute( 'aria-hidden', 'true' );
		var arrows = document.createElementNS( swapIcon.namespaceURI, 'path' );
		arrows.setAttribute( 'd', 'M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4' );
		swapIcon.appendChild( arrows ); swap.appendChild( swapIcon );
		pickers.insertBefore( swap, pickers.children[1] );
		var chooseTree = button( words.choose_tree, function () {
			pendingFirst = selects[0].value || explorer.dataset.root;
			picking.hidden = false; dialog.close();
			if ( window.location.hash === linkHash ) { history.replaceState( null, '', window.location.pathname + window.location.search + previousHash ); }
			explorer.querySelector( '.familypedia-explorer__viewport' ).focus();
		} );
		pickers.appendChild( chooseTree );
		dialog.appendChild( pickers );
		var body = node( 'div', '', 'familypedia-related__body' );
		var summary = node( 'div', '', 'familypedia-related__summary' ); summary.setAttribute( 'aria-live', 'polite' );
		var chart = node( 'div', '', 'familypedia-related__chart' );
		body.appendChild( summary ); body.appendChild( chart ); dialog.appendChild( body ); explorer.appendChild( dialog );
		function format( text, values ) {
			return text.replace( /%(?:(\d+)\$)?s/g, function ( token, index ) { return String( values[index ? Number( index ) - 1 : 0] ); } );
		}
		function draw() {
			chart.replaceChildren(); summary.replaceChildren(); chart.removeAttribute( 'style' ); copy.textContent = words.copy;
			var a = selects[0].value, b = selects[1].value;
			copy.hidden = !( a && b );
			if ( ! a || ! b ) { summary.textContent = words.pick; return; }
			linkHash = '#related/' + encodeURIComponent( a ) + '/' + encodeURIComponent( b );
			history.replaceState( null, '', window.location.pathname + window.location.search + linkHash );
			var first = model.byId.get( a ), second = model.byId.get( b );
			var stretches = engine.kinStretches( model, first, second );
			if ( ! stretches ) { summary.textContent = words.none; return; }
			if ( a === b ) { summary.appendChild( node( 'h3', words.same ) ); }
			else if ( stretches.length === 1 ) {
				var blood = model.blood( first, second );
				var relationship = window.FamilypediaRelatedSummary( model, first, second );
				var sentence = relationship && words[relationship.key];
				if ( sentence && relationship.key.indexOf( 'cousin_' ) === 0 ) {
					var degree = relationship.values[2];
					relationship.values[2] = words['cousin_degree_' + degree] || format( words.cousin_degree, [degree] );
				}
				if ( sentence ) {
					summary.appendChild( node( 'h3', format( sentence, relationship.values ) ) );
				}
				// Report the recorded common ancestor and distances, without guessing
				// half-relationships when a second parent has not been recorded.
				summary.appendChild( node( sentence ? 'p' : 'h3', format( words.ancestor, [blood.ancs.map( function ( person ) { return person.n; } ).join( ', ' )] ) ) );
				summary.appendChild( node( 'p', format( words.generations, [blood.a, blood.b] ) ) );
			} else { summary.appendChild( node( 'h3', words.connected ) ); }
			var layout = engine.kinLayout( model, stretches );
			// Geometry follows upstream connectview.js: shared couples above both
			// branches, with extra horizontal room for partnership labels.
			var W = 160, H = 74, ROW = 112, GAP = 24, WED = 150;
			var columns = [0];
			for ( var c = 1; c < layout.cols; c++ ) {
				columns[c] = columns[c - 1] + W + ( layout.weds.some( function ( wed ) { return wed.b.c === c; } ) ? WED : GAP );
			}
			function x( card ) { return Number.isInteger( card.c ) ? columns[card.c] : ( columns[card.c - 0.5] + columns[card.c + 0.5] ) / 2; }
			function y( card ) { return card.y * ROW; }
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'aria-hidden', 'true' ); chart.appendChild( svg );
			function path( d, partnership ) {
				var line = document.createElementNS( svg.namespaceURI, 'path' ); line.setAttribute( 'd', d );
				if ( partnership ) { line.setAttribute( 'class', 'partnership' ); } svg.appendChild( line );
			}
			layout.lines.forEach( function ( line ) {
				var px = line.top.reduce( function ( total, parent ) { return total + x( parent ) + W / 2; }, 0 ) / line.top.length;
				var py = y( line.top[0] ) + ( line.top.length > 1 ? H / 2 : H );
				path( 'M' + px + ' ' + py + 'V' + ( y( line.kid ) - 18 ) + 'H' + ( x( line.kid ) + W / 2 ) + 'V' + y( line.kid ) );
				if ( line.top.length > 1 ) { path( 'M' + ( x( line.top[0] ) + W ) + ' ' + ( y( line.top[0] ) + H / 2 ) + 'H' + x( line.top[1] ) ); }
			} );
			layout.cards.forEach( function ( card ) {
				var control = button( '', function () { dialog.close(); selectPerson( card.n.id ); } );
				control.className = 'familypedia-related__card' + ( card.n === first || card.n === second ? ' is-endpoint' : '' );
				control.style.left = x( card ) + 'px'; control.style.top = y( card ) + 'px';
				control.appendChild( node( 'strong', people[card.n.id].title ) );
				control.appendChild( node( 'small', people[card.n.id].years ) ); chart.appendChild( control );
			} );
			layout.weds.forEach( function ( wed ) {
				path( 'M' + ( x( wed.a ) + W ) + ' ' + ( y( wed.a ) + H / 2 ) + 'H' + x( wed.b ), true );
				var label = node( 'span', wed.unwed ? words.partner : words.married, 'familypedia-related__partnership' );
				label.style.left = ( x( wed.a ) + W ) + 'px'; label.style.top = y( wed.a ) + 'px'; chart.appendChild( label );
			} );
			chart.style.width = columns[layout.cols - 1] + W + 'px'; chart.style.height = ( layout.rows - 1 ) * ROW + H + 'px';
			body.scrollTo( 0, 0 );
		}
		function open( a, b ) {
			pendingFirst = null; picking.hidden = true;
			if ( ! model ) { model = window.FamilypediaRelatedModel( people ); }
			if ( ! dialog.open ) { previousHash = window.location.hash; dialog.showModal(); }
			selects[0].value = people[a] ? a : ''; selects[1].value = people[b] ? b : ''; draw();
			selects[b ? 0 : 1].focus();
		}
		dialog.addEventListener( 'close', function () {
			if ( ! dialog.open && window.location.hash === linkHash ) { history.replaceState( null, '', window.location.pathname + window.location.search + previousHash ); }
		} );
		function route() {
			if ( ! /^#related\//.test( window.location.hash ) ) { if ( dialog.open ) { dialog.close(); } return; }
			var pair;
			try { pair = window.location.hash.slice( 9 ).split( '/' ).map( decodeURIComponent ); } catch ( error ) { return; }
			if ( pair.length === 2 && people[pair[0]] && people[pair[1]] ) {
				open( pair[0], pair[1] ); previousHash = '';
			}
		}
		// A shared link belongs to the first explorer when a page embeds several.
		if ( document.querySelector( '[data-tree-explorer]' ) === explorer ) { window.addEventListener( 'hashchange', route ); route(); }
		open.pickPerson = function ( id ) {
			if ( pendingFirst === null ) { return false; }
			open( pendingFirst, id ); return true;
		};
		return open;
	};
}() );
