/* Interactive cards are progressive enhancement; the outline works without JS. */
( function () {
	'use strict';
	document.querySelectorAll( '[data-tree-explorer]' ).forEach( function ( explorer ) {
		var people = JSON.parse( explorer.querySelector( '[data-tree-data]' ).textContent );
		var labels = explorer.querySelector( '[data-tree-labels]' ).dataset;
		var initial = String( explorer.dataset.root );
		var root = initial;
		var expanded = new Set();
		var viewport = explorer.querySelector( '.familypedia-explorer__viewport' );
		var canvas = explorer.querySelector( '.familypedia-explorer__canvas' );
		var panel = explorer.querySelector( 'aside' );
		var search = explorer.querySelector( '[data-tree-search]' );
		var scale = 1;
		var selected = root;
		var positions = {};
		var lastCard;

		function element( tag, text, className ) {
			var node = document.createElement( tag );
			if ( text ) { node.textContent = text; }
			if ( className ) { node.className = className; }
			return node;
		}
		function button( text, action ) {
			var node = element( 'button', text );
			node.type = 'button';
			node.addEventListener( 'click', action );
			return node;
		}
		function relatives( id ) {
			return [].concat( people[id].partners, expanded.has( id + ':parents' ) ? people[id].parents : [], expanded.has( id + ':children' ) ? people[id].children : [] ).map( String ).filter( function ( key ) { return people[key]; } );
		}
		function center() {
			var point = positions[root];
			if ( point ) {
				viewport.scrollLeft = ( point.x + 80 ) * scale - viewport.clientWidth / 2;
				viewport.scrollTop = Math.max( 0, point.y * scale - 150 );
			}
		}
		function reroot( id ) {
			root = String( id );
			expanded = new Set( [root + ':parents', root + ':children'] );
			people[root].parents.forEach( function ( key ) { expanded.add( String( key ) + ':children' ); } );
			draw();
			center();
		}
		function details( id, card ) {
			selected = id;
			lastCard = card || lastCard;
			canvas.querySelectorAll( '[data-person]' ).forEach( function ( node ) {
				node.setAttribute( 'aria-pressed', String( node.dataset.person === id ) );
			} );
			panel.replaceChildren();
			panel.hidden = false;
			var header = element( 'header', '', 'familypedia-explorer__person-header' );
			var close = button( '×', function () { panel.hidden = true; if ( lastCard && lastCard.isConnected ) { lastCard.focus(); } } );
			close.setAttribute( 'aria-label', labels.close );
			header.appendChild( close );
			header.appendChild( element( 'h2', people[id].title ) );
			header.appendChild( element( 'p', people[id].years ) );
			header.appendChild( button( labels.center, function () { reroot( id ); } ) );
			panel.appendChild( header );
			var body = element( 'div', '', 'familypedia-explorer__person-body' );
			body.appendChild( element( 'h3', labels.story ) );
			body.appendChild( element( 'p', people[id].story ) );
			var link = element( 'a', labels.open ); link.href = people[id].url;
			body.appendChild( link );
			body.appendChild( element( 'h3', labels.family ) );
			var family = element( 'dl' );
			['parents', 'partners', 'children'].forEach( function ( group ) {
				var ids = people[id][group].map( String ).filter( function ( key ) { return people[key]; } );
				if ( ! ids.length ) { return; }
				family.appendChild( element( 'dt', labels[group] ) );
				var values = element( 'dd' );
				ids.forEach( function ( key ) {
					values.appendChild( button( people[key].title, function () { details( key ); } ) );
					values.appendChild( element( 'small', people[key].years ) );
				} );
				family.appendChild( values );
			} );
			body.appendChild( family ); panel.appendChild( body );

		}
		function draw() {
			var levels = {};
			var queue = [root];
			levels[root] = 0;
			// Only expanded people reveal neighbors. A visited map bounds cycles.
			for ( var i = 0; i < queue.length; i++ ) {
				var id = queue[i];
				relatives( id ).forEach( function ( key ) {
					if ( Object.prototype.hasOwnProperty.call( levels, key ) ) { return; }
					levels[key] = levels[id] + ( people[id].parents.map( String ).includes( key ) ? -1 : people[id].children.map( String ).includes( key ) ? 1 : 0 );
					queue.push( key );
				} );
			}
			var rows = {};
			queue.forEach( function ( id ) { ( rows[levels[id]] = rows[levels[id]] || [] ).push( id ); } );
			var minimum = Math.min.apply( null, Object.keys( rows ).map( Number ) );
			var width = Math.max( 700, viewport.clientWidth / scale, Math.max.apply( null, Object.values( rows ).map( function ( row ) { return row.length; } ) ) * 200 + 60 );
			var height = ( Math.max.apply( null, Object.keys( rows ).map( Number ) ) - minimum + 1 ) * 250 + 100;
			canvas.replaceChildren();
			canvas.style.width = width * scale + 'px';
			canvas.style.height = height * scale + 'px';
			var stage = element( 'div', '', 'familypedia-explorer__stage' );
			stage.style.width = width + 'px';
			stage.style.height = height + 'px';
			stage.style.transform = 'scale(' + scale + ')';
			canvas.appendChild( stage );
			positions = {};
			Object.keys( rows ).forEach( function ( level ) {
				rows[level].forEach( function ( id, index ) {
					positions[id] = { x: ( width - rows[level].length * 200 ) / 2 + index * 200, y: ( level - minimum ) * 250 + 55 };
				} );
			} );
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'width', width ); svg.setAttribute( 'height', height ); svg.setAttribute( 'aria-hidden', 'true' );
			stage.appendChild( svg );
			queue.forEach( function ( id ) {
				people[id].partners.map( String ).forEach( function ( partner ) {
					if ( ! positions[partner] || Number( partner ) <= Number( id ) ) { return; }
					var a = positions[id]; var b = positions[partner];
					var path = document.createElementNS( svg.namespaceURI, 'path' );
					path.setAttribute( 'd', 'M' + ( a.x + 80 ) + ',' + ( a.y + 75 ) + ' H' + ( b.x + 80 ) + ' V' + ( b.y + 75 ) );
					path.setAttribute( 'stroke-dasharray', '4 3' );
					svg.appendChild( path );
				} );
				people[id].parents.map( String ).forEach( function ( parent ) {
					if ( ! positions[parent] ) { return; }
					var a = positions[parent]; var b = positions[id];
					var path = document.createElementNS( svg.namespaceURI, 'path' );
					path.setAttribute( 'd', 'M' + ( a.x + 80 ) + ',' + ( a.y + 155 ) + ' V' + ( b.y - 38 ) + ' H' + ( b.x + 80 ) + ' V' + b.y );
					svg.appendChild( path );
				} );
				var card = element( 'div', '', 'familypedia-explorer__card' );
				card.style.left = positions[id].x + 'px'; card.style.top = positions[id].y + 'px';
				var select = button( people[id].title, function () { details( id, select ); } );
				select.dataset.person = id;
				select.setAttribute( 'aria-pressed', String( selected === id ) );
				var initials = people[id].title.split( /\s+/ ).map( function ( word ) { return word[0]; } ).slice( 0, 2 ).join( '' );
				select.prepend( element( 'span', initials, 'familypedia-explorer__avatar' ) );
				card.appendChild( select ); card.appendChild( element( 'small', people[id].years ) );
				['parents', 'children'].forEach( function ( group ) {
					if ( ! people[id][group].length ) { return; }
					var key = id + ':' + group;
					var text = ( group === 'parents' ? '↑ ' : '' ) + people[id].title + ' · ' + labels[group] + ( expanded.has( key ) ? ' −' : ' +' );
					var toggle = button( text, function () {
						if ( expanded.has( key ) ) { expanded.delete( key ); } else { expanded.add( key ); }
						draw();
						var replacement = canvas.querySelector( '[data-toggle="' + key + '"]' );
						if ( replacement ) { replacement.focus(); }
					} );
					toggle.className = 'familypedia-explorer__branch familypedia-explorer__branch--' + group;
					toggle.dataset.toggle = key;
					toggle.style.left = positions[id].x + 'px';
					toggle.style.top = ( positions[id].y + ( group === 'parents' ? -29 : 168 ) ) + 'px';
					toggle.setAttribute( 'aria-expanded', String( expanded.has( key ) ) );
					stage.appendChild( toggle );
				} );
				stage.appendChild( card );
			} );
		}
		Object.keys( people ).sort( function ( a, b ) { return people[a].title.localeCompare( people[b].title ); } ).forEach( function ( id ) {
			var option = element( 'option', people[id].title ); option.value = id; search.appendChild( option );
		} );
		search.addEventListener( 'change', function () { if ( people[search.value] ) { reroot( search.value ); details( search.value ); } } );
		explorer.querySelectorAll( '[data-tree-zoom]' ).forEach( function ( control ) {
			control.addEventListener( 'click', function () { scale = Math.max( 0.4, Math.min( 1.6, scale + Number( control.dataset.treeZoom ) * 0.2 ) ); draw(); center(); } );
		} );
		explorer.querySelector( '[data-tree-reset]' ).addEventListener( 'click', function () { scale = 1; search.value = ''; panel.hidden = true; selected = initial; reroot( initial ); } );
		explorer.querySelector( '.familypedia-explorer__tools' ).hidden = false;
		explorer.querySelector( '.familypedia-explorer__body' ).hidden = false;
		explorer.querySelector( '[data-tree-fallback]' ).hidden = true;
		var drag;
		viewport.addEventListener( 'pointerdown', function ( event ) {
			if ( event.button !== 0 || event.target.closest( 'button, a' ) ) { return; }
			drag = { x: event.clientX, y: event.clientY, left: viewport.scrollLeft, top: viewport.scrollTop };
			viewport.setPointerCapture( event.pointerId );
		} );
		viewport.addEventListener( 'pointermove', function ( event ) {
			if ( drag ) { viewport.scrollLeft = drag.left - event.clientX + drag.x; viewport.scrollTop = drag.top - event.clientY + drag.y; }
		} );
		viewport.addEventListener( 'pointerup', function () { drag = null; } );
		viewport.addEventListener( 'pointercancel', function () { drag = null; } );
		reroot( root );
		if ( typeof ResizeObserver !== 'undefined' ) {
			new ResizeObserver( function () { draw(); center(); } ).observe( viewport );
		}
	} );
}() );
