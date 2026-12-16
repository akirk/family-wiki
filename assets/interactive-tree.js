/* Interactive cards are progressive enhancement; the outline works without JS. */
( function () {
	'use strict';
	document.querySelectorAll( '[data-tree-explorer]' ).forEach( function ( explorer ) {
		var people = JSON.parse( explorer.querySelector( '[data-tree-data]' ).textContent );
		var labels = explorer.querySelector( '[data-tree-labels]' ).dataset;
		var initial = String( explorer.dataset.root );
		var root = initial;
		var mode = explorer.dataset.mode;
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
		function ids( id, group ) {
			return people[id][group].map( String ).filter( function ( key ) { return people[key]; } );
		}
		function treeLink( id, view ) {
			var url = new URL( people[id].tree_url, window.location.href );
			url.searchParams.set( 'tree_mode', view );
			return url.href;
		}
		function center() {
			var point = positions[root];
			if ( point ) {
				viewport.scrollLeft = ( point.x + 80 ) * scale - viewport.clientWidth / 2;
				viewport.scrollTop = Math.max( 0, point.y * scale - 150 );
			}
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
			var recenter = element( 'a', labels.center ); recenter.href = treeLink( id, 'children' ); header.appendChild( recenter );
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
			// Each parent group owns its own columns. A person may appear in more
			// than one group, so separate partnerships never share connector buses.
			var units = [];
			if ( mode === 'parents' && ids( root, 'parents' ).length ) {
				var parents = ids( root, 'parents' );
				var signature = parents.slice().sort().join( ',' );
				var siblings = ids( parents[0], 'children' ).filter( function ( id ) {
					return ids( id, 'parents' ).sort().join( ',' ) === signature;
				} );
				units.push( { parents: parents, children: siblings.includes( root ) ? siblings : [root] } );
			} else {
				var groups = {};
				ids( root, 'children' ).forEach( function ( child ) {
					var parents = ids( child, 'parents' ).filter( function ( id ) { return id !== root; } );
					var key = parents.slice().sort().join( ',' );
					if ( ! groups[key] ) { groups[key] = { parents: [root].concat( parents ), children: [] }; }
					groups[key].children.push( child );
				} );
				units = Object.values( groups );
				ids( root, 'partners' ).forEach( function ( partner ) {
					if ( ! units.some( function ( unit ) { return unit.parents.includes( partner ); } ) ) { units.push( { parents: [root, partner], children: [] } ); }
				} );
				if ( ! units.length ) { units.push( { parents: [root], children: [] } ); }
			}
			var required = units.reduce( function ( total, unit ) { return total + Math.max( unit.parents.length, unit.children.length ) * 200 + 80; }, 0 );
			var width = Math.max( viewport.clientWidth / scale, required, 700 );
			var height = 560;
			canvas.replaceChildren();
			canvas.style.width = width * scale + 'px'; canvas.style.height = height * scale + 'px';
			var stage = element( 'div', '', 'familypedia-explorer__stage' );
			stage.style.width = width + 'px'; stage.style.height = height + 'px'; stage.style.transform = 'scale(' + scale + ')';
			canvas.appendChild( stage );
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'width', width ); svg.setAttribute( 'height', height ); svg.setAttribute( 'aria-hidden', 'true' );
			stage.appendChild( svg );
			positions = {};
			var offset = ( width - required ) / 2;
			var visible = units.reduce( function ( all, unit ) { return all.concat( unit.parents, unit.children ); }, [] );
			function path( d ) {
				var line = document.createElementNS( svg.namespaceURI, 'path' ); line.setAttribute( 'd', d ); svg.appendChild( line );
			}
			units.forEach( function ( unit ) {
				var span = Math.max( unit.parents.length, unit.children.length ) * 200;
				var points = {};
				[unit.parents, unit.children].forEach( function ( row, rowIndex ) {
					row.forEach( function ( id, index ) {
						var point = { x: offset + ( span - row.length * 200 ) / 2 + index * 200, y: 55 + rowIndex * 280 };
						points[id] = point;
						if ( ! positions[id] ) { positions[id] = point; }
						var card = element( 'div', '', 'familypedia-explorer__card' );
						card.style.left = point.x + 'px'; card.style.top = point.y + 'px';
						var select = button( people[id].title, function () { details( id, select ); } );
						select.dataset.person = id; select.setAttribute( 'aria-pressed', String( selected === id ) );
						var initials = people[id].title.split( /\s+/ ).map( function ( word ) { return word[0]; } ).slice( 0, 2 ).join( '' );
						select.prepend( element( 'span', initials, 'familypedia-explorer__avatar' ) );
						card.appendChild( select ); card.appendChild( element( 'small', people[id].years ) ); stage.appendChild( card );
						['parents', 'children'].forEach( function ( group ) {
							var relatives = ids( id, group );
							if ( ! relatives.length || relatives.every( function ( relative ) { return visible.includes( relative ); } ) ) { return; }
							var link = element( 'a', ( group === 'parents' ? '↑ ' : '' ) + labels[group], 'familypedia-explorer__branch familypedia-explorer__branch--' + group );
							link.href = treeLink( id, group ); link.dataset.branch = group; link.dataset.owner = id;
							link.style.left = point.x + 'px'; link.style.top = ( point.y + ( group === 'parents' ? -29 : 168 ) ) + 'px';
							stage.appendChild( link );
						} );
					} );
				} );
				var middle = offset + span / 2 - 20;
				if ( unit.parents.length === 2 ) {
					var first = points[unit.parents[0]]; var last = points[unit.parents[unit.parents.length - 1]];
					path( 'M' + ( first.x + 80 ) + ',130 H' + ( last.x + 80 ) );
					// The child line starts between partners, outside their cards.
				} else if ( unit.parents.length === 1 ) { middle = points[unit.parents[0]].x + 80; } else {
					unit.parents.forEach( function ( parent ) { path( 'M' + ( points[parent].x + 80 ) + ',210 V250' ); } );
					path( 'M' + ( points[unit.parents[0]].x + 80 ) + ',250 H' + ( points[unit.parents[unit.parents.length - 1]].x + 80 ) );
				}
				if ( unit.children.length ) {
					var from = unit.parents.length === 2 ? 130 : unit.parents.length > 2 ? 250 : 210;
					path( 'M' + middle + ',' + from + ' V285' );
					var left = points[unit.children[0]].x + 80; var right = points[unit.children[unit.children.length - 1]].x + 80;
					path( 'M' + Math.min( left, middle ) + ',285 H' + Math.max( right, middle ) );
					unit.children.forEach( function ( child ) { path( 'M' + ( points[child].x + 80 ) + ',285 V335' ); } );
				}
				offset += span + 80;
			} );
		}

		Object.keys( people ).sort( function ( a, b ) { return people[a].title.localeCompare( people[b].title ); } ).forEach( function ( id ) {
			var option = element( 'option', people[id].title ); option.value = id; search.appendChild( option );
		} );
		search.addEventListener( 'change', function () { if ( people[search.value] ) { window.location.assign( treeLink( search.value, 'children' ) ); } } );
		explorer.querySelectorAll( '[data-tree-zoom]' ).forEach( function ( control ) {
			control.addEventListener( 'click', function () { scale = Math.max( 0.4, Math.min( 1.6, scale + Number( control.dataset.treeZoom ) * 0.2 ) ); draw(); center(); } );
		} );
		explorer.querySelector( '[data-tree-reset]' ).addEventListener( 'click', function () { scale = 1; search.value = ''; panel.hidden = true; selected = initial; draw(); center(); } );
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
		draw(); center();
		if ( typeof ResizeObserver !== 'undefined' ) {
			new ResizeObserver( function () { draw(); center(); } ).observe( viewport );
		}
	} );
}() );
