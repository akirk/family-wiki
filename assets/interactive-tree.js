/* Interactive cards are progressive enhancement; the outline works without JS. */
( function () {
	'use strict';
	document.querySelectorAll( '[data-tree-explorer]' ).forEach( function ( explorer ) {
		var people = JSON.parse( explorer.querySelector( '[data-tree-data]' ).textContent );
		var labels = explorer.querySelector( '[data-tree-labels]' ).dataset;
		var initial = String( explorer.dataset.root );
		var root = initial;
		var params = new URL( window.location.href ).searchParams;
		var requestedView = params.get( 'view' ) || params.get( 'tree_view' ) || explorer.dataset.treeViewDefault;
		var view = ['cards', 'horizontal', 'fan'].includes( requestedView ) ? requestedView : 'cards';
		var horizontalNodes = [];
		var horizontalPadding;
		var horizontalRememberTimer;
		var marked = root;
		var viewControl = explorer.querySelector( '[data-tree-view]' );
		viewControl.value = view;
		var fanModel = window.FamilypediaRelatedModel( people );
		fanModel.people.forEach( function ( person ) { person.years = people[person.id].years; } );
		var mode = explorer.dataset.mode;
		var example = explorer.dataset.example === 'true';
		var exampleBranches = ['you:parents', 'daughter:children', 'son:children'];
		var expanded = new Set( example ? exampleBranches : [] );
		var viewport = explorer.querySelector( '.familypedia-explorer__viewport' );
		var canvas = explorer.querySelector( '.familypedia-explorer__canvas' );
		var panel = explorer.querySelector( 'aside' );
		var search = explorer.querySelector( '[data-tree-search]' );
		var scale = 1;
		var canvasTopPadding = 0;
		var selected = root;
		var positions = {};
		var lastCard;
		var related = window.FamilypediaRelatedView( explorer, people, function ( id ) { details( id ); } );
		explorer.querySelector( '[data-tree-related]' ).addEventListener( 'click', function () { compare( root ); } );


		function compare( id ) {
			var me = explorer.dataset.me;
			if ( me && people[me] && String( id ) !== me ) {
				related( id, me );
			} else if ( String( id ) !== String( root ) ) {
				related( root, id );
			} else {
				related( id );
			}
		}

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

		function setTreeParams( url, id, direction ) {
			['tree_mode', 'tree_view', 'mode', 'view'].forEach( function ( key ) { url.searchParams.delete( key ); } );
			if ( direction === 'parents' && people[id].children.length ) { url.searchParams.set( 'mode', 'parents' ); }
			url.searchParams.set( 'view', viewControl.value );
		}
		function syncViewUrl() {
			if ( example || document.querySelector( '[data-tree-explorer]' ) !== explorer || ! /\/interactive-tree(?:\/|$)/.test( window.location.pathname ) ) { return; }
			var url = new URL( window.location.href );
			setTreeParams( url, root, mode );
			history.replaceState( history.state, '', url.href );
		}

		function treeLink( id, direction ) {
			var url = new URL( people[id].tree_url, window.location.href );
			setTreeParams( url, id, direction );
			return url.href;
		}
		function navigate( id ) {
			if ( example ) {
				root = id;
				mode = people[id].children.length ? 'children' : 'parents';
				panel.hidden = true;
				selected = id;
				draw(); center();
			} else {
				window.location.assign( treeLink( id, 'children' ) );
			}
		}
		function center() {
			if ( view === 'fan' ) {
				viewport.scrollLeft = Math.max( 0, ( canvas.offsetWidth - viewport.clientWidth ) / 2 );
				viewport.scrollTop = canvasTopPadding;
				return;
			}
			var point = positions[root];
			if ( point ) {
				viewport.scrollLeft = view === 'horizontal' ? Math.max( 0, point.x * scale - 24 ) : ( point.x + 80 ) * scale - viewport.clientWidth / 2;
				viewport.scrollTop = Math.max( 0, view === 'horizontal' ? ( point.y + 34 ) * scale - viewport.clientHeight / 2 : point.y * scale - 150 );
			}
		}
		function details( id, card, restoring ) {
			if ( related && related.pickPerson( id ) ) { return; }
			selected = id;
			lastCard = card || lastCard;
			if ( view === 'horizontal' ) { marked = window.FamilypediaHorizontal.connection( people, horizontalNodes, id ); }
			canvas.querySelectorAll( '[data-person]' ).forEach( function ( node ) {
				node.setAttribute( 'aria-pressed', String( node.dataset.person === ( view === 'horizontal' ? marked : id ) ) );
			} );
			panel.replaceChildren();
			panel.hidden = false;
			var header = element( 'header', '', 'familypedia-explorer__person-header' );
			var close = button( '×', function () { panel.hidden = true; rememberHorizontal(); if ( lastCard && lastCard.isConnected ) { lastCard.focus(); } } );
			close.setAttribute( 'aria-label', labels.close );
			close.dataset.treeClose = '';
			if ( view === 'horizontal' ) { panel.appendChild( close ); } else { header.appendChild( close ); }
			header.appendChild( element( 'h2', people[id].title ) );
			header.appendChild( element( 'p', people[id].years ) );
			if ( view === 'horizontal' && marked !== id ) { header.appendChild( element( 'p', marked ? labels.connection + ': ' + ( people[marked].picker_label || people[marked].title ) : labels.noConnection ) ); }
			var recenter = example ? button( labels.center, function () { navigate( id ); } ) : element( 'a', labels.center );
			if ( ! example ) { recenter.href = treeLink( id, 'children' ); }
			var actions = element( 'div', '', 'familypedia-explorer__person-actions' );
			recenter.className = 'familypedia-button';
			actions.appendChild( recenter );
			var relatedButton = button( explorer.querySelector( '[data-tree-related]' ).textContent, function () { compare( id ); } );
			relatedButton.className = 'familypedia-button';
			actions.appendChild( relatedButton );
			header.appendChild( actions );
			panel.appendChild( header );
			var body = element( 'div', '', 'familypedia-explorer__person-body' );
			if ( ! example ) {
				body.appendChild( element( 'h3', labels.story ) );
				body.appendChild( element( 'p', people[id].story ) );
				var link = element( 'a', labels.open ); link.href = people[id].url;
				body.appendChild( link );
			}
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
			if ( view === 'horizontal' && ! restoring ) { requestAnimationFrame( function () { revealHorizontal(); rememberHorizontal(); } ); }

		}
		function revealHorizontal() {
			var point = positions[marked];
			if ( ! point ) { return; }
			if ( scale < 0.5 ) { scale = 0.8; draw(); }
			var x = point.x * scale, y = point.y * scale;
			var bounds = viewport.getBoundingClientRect(), panelBounds = panel.getBoundingClientRect();
			var visibleHeight = ! panel.hidden && panelBounds.top > bounds.top && panelBounds.left < bounds.right ? Math.min( viewport.clientHeight, panelBounds.top - bounds.top ) : viewport.clientHeight;
			if ( x < viewport.scrollLeft + 12 ) { viewport.scrollLeft = x - 12; }
			if ( x + 124 * scale > viewport.scrollLeft + viewport.clientWidth - 12 ) { viewport.scrollLeft = x + 124 * scale - viewport.clientWidth + 12; }
			if ( y < viewport.scrollTop + 12 ) { viewport.scrollTop = y - 12; }
			if ( y + 68 * scale > viewport.scrollTop + visibleHeight - 12 ) { viewport.scrollTop = y + 68 * scale - visibleHeight + 12; }
		}
		function rememberHorizontal() {
			if ( view !== 'horizontal' || example || document.querySelector( '[data-tree-explorer]' ) !== explorer ) { return; }
			var state = Object.assign( {}, history.state );
			state.familypediaHorizontal = { root: root, scale: scale, left: viewport.scrollLeft, top: viewport.scrollTop, selected: selected, open: ! panel.hidden };
			history.replaceState( state, '', window.location.href );
		}
		function drawHorizontal() {
			var layout = window.FamilypediaHorizontal.layout( people, root );
			horizontalNodes = layout.nodes;
			marked = window.FamilypediaHorizontal.connection( people, horizontalNodes, selected );
			explorer.classList.toggle( 'is-horizontal-far', scale < 0.5 );
			if ( ! horizontalPadding ) { horizontalPadding = { x: Math.max( 240, viewport.clientWidth / 2 ), y: Math.max( 240, viewport.clientHeight / 2 ) }; }
			var padX = horizontalPadding.x, padY = horizontalPadding.y;
			canvasTopPadding = padY * scale;
			var width = layout.width + padX * 2, height = layout.height + padY * 2;
			canvas.replaceChildren(); positions = {};
			canvas.style.width = width * scale + 'px'; canvas.style.height = height * scale + 'px';
			var stage = element( 'div', '', 'familypedia-explorer__stage' );
			stage.style.width = width + 'px'; stage.style.height = height + 'px'; stage.style.transform = 'scale(' + scale + ')';
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'width', width ); svg.setAttribute( 'height', height ); svg.setAttribute( 'aria-hidden', 'true' );
			stage.appendChild( svg ); canvas.appendChild( stage );
			horizontalNodes.forEach( function ( node ) {
				var x = node.x + padX, y = node.y + padY;
				if ( ! positions[node.id] ) { positions[node.id] = { x: x, y: y }; }
				node.ups.forEach( function ( parent ) {
					var line = document.createElementNS( svg.namespaceURI, 'path' );
					line.setAttribute( 'd', 'M' + ( x + 124 ) + ' ' + ( y + 34 ) + 'H' + ( x + 144 ) + 'V' + ( parent.y + padY + 34 ) + 'H' + ( parent.x + padX ) );
					svg.appendChild( line );
				} );
				var card = button( '', function () { details( node.id, card ); } );
				card.className = 'familypedia-horizontal__node'; card.dataset.person = node.id;
				card.setAttribute( 'aria-pressed', String( node.id === marked ) );
				card.setAttribute( 'aria-label', people[node.id].picker_label || people[node.id].title );
				card.title = people[node.id].picker_label || people[node.id].title;
				card.style.left = x + 'px'; card.style.top = y + 'px';
				card.appendChild( element( 'b', people[node.id].title, 'familypedia-horizontal__full' ) );
				card.appendChild( element( 'small', people[node.id].years, 'familypedia-horizontal__full' ) );
				var surname = people[node.id].title.match( /((?:Ó|Uí|Ui)\s)?\S+$/ );
				card.appendChild( element( 'b', surname ? surname[0] : people[node.id].title, 'familypedia-horizontal__surname' ) );
				stage.appendChild( card );
			} );
		}
		function drawFan() {
			var fan = window.FamilypediaFan;
			var chart = fan.drawFan( fanModel, fanModel.byId.get( root ), { selected: fanModel.byId.get( selected ) } );
			var width = Math.max( viewport.clientWidth, 320 ), height = viewport.clientHeight || 720;
			// Fit every loaded ring; zoom and scroll keep deep charts readable.
			var radius = chart.radii[chart.radii.length - 1];
			var fit = Math.min( ( width - 32 ) / ( radius * 2 ), ( height - 32 ) / ( radius * 1.5 ) );
			var k = fit * scale;
			canvasTopPadding = height / 2;
			var sideSpace = width / 2;
			var w = Math.max( width, radius * 2 * k + 32 ) + sideSpace * 2, h = Math.max( height, radius * 1.5 * k + 32 ) + canvasTopPadding * 2;
			canvas.replaceChildren();
			canvas.style.width = w + 'px'; canvas.style.height = h + 'px';
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.classList.add( 'familypedia-fan' );
			svg.setAttribute( 'width', w ); svg.setAttribute( 'height', h );
			var group = document.createElementNS( svg.namespaceURI, 'g' );
			group.setAttribute( 'transform', 'translate(' + w / 2 + ' ' + ( radius * k + 16 + canvasTopPadding ) + ') scale(' + k + ')' );
			group.innerHTML = chart.svg;
			group.querySelectorAll( '.fan-gap title' ).forEach( function ( title ) { title.textContent = labels.unknown; } );
			group.querySelectorAll( '.fan-p' ).forEach( function ( node ) {
				var person = fanModel.byUid.get( node.dataset.uid );
				node.dataset.person = person.id;
				node.setAttribute( 'aria-pressed', String( person.id === selected ) );
				node.addEventListener( 'click', function () { details( person.id, node ); } );
				node.addEventListener( 'keydown', function ( event ) {
					if ( event.key === 'Enter' || event.key === ' ' ) { event.preventDefault(); details( person.id, node ); }
				} );
			} );
			svg.appendChild( group ); canvas.appendChild( svg );
		}
		function draw() {
			explorer.classList.toggle( 'is-horizontal', view === 'horizontal' );
			if ( ! people[root] ) { canvas.replaceChildren(); positions = {}; return; }
			if ( view === 'horizontal' ) { drawHorizontal(); return; }
			if ( view === 'fan' ) { drawFan(); return; }
			// Each partnership keeps its own connectors, while shared people
			// reuse one card wherever they are reached in the visible graph.
			var units = [];
			var sideFamilies = new Map();
			var branchControls = new Set();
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
			function families( id ) {
				var groups = {};
				ids( id, 'children' ).forEach( function ( child ) {
					var parents = ids( child, 'parents' ).filter( function ( parent ) { return parent !== id; } );
					var key = parents.slice().sort().join( ',' );
					if ( ! groups[key] ) { groups[key] = { parents: [id].concat( parents ), children: [] }; }
					groups[key].children.push( child );
				} );
				return Object.values( groups );
			}
			function branch( id, direction, trail, shownChildren ) {
				var repeated = trail.includes( id );
				var next = trail.concat( id );
				var open = ! repeated && expanded.has( id + ':' + direction );
				var nodes;
				if ( direction === 'children' && open ) {
					nodes = families( id ).map( function ( unit ) {
						var children = unit.children.flatMap( function ( child ) { return branch( child, direction, next ); } );
						return { row: unit.parents, children: children, direction: direction, repeated: false };
					} );
				} else {
					nodes = [{ row: [id], children: open ? ids( id, direction ).flatMap( function ( parent ) { return branch( parent, direction, next ); } ) : [], direction: direction, repeated: repeated }];
				}
				// An ancestor can also reveal children outside the path we came from.
				// Keep each partnership separate, including half siblings.
				if ( direction === 'parents' && ! repeated && ( trail.length || shownChildren ) ) {
					var otherFamilies = families( id ).map( function ( unit ) {
						return { parents: unit.parents, children: unit.children.filter( function ( child ) { return ! ( shownChildren || trail ).includes( child ); } ) };
					} ).filter( function ( unit ) { return unit.children.length; } );
					nodes[0].otherChildren = otherFamilies.reduce( function ( total, unit ) { return total + unit.children.length; }, 0 );
					nodes[0].childKeys = otherFamilies.map( function ( unit ) { return 'family-children:' + unit.parents.slice().sort().join( ',' ); } );
					otherFamilies.forEach( function ( unit, index ) {
						var key = nodes[0].childKeys[index];
						if ( expanded.has( key ) && ! sideFamilies.has( key ) ) {
							var node = { row: [], children: unit.children.flatMap( function ( child ) { return branch( child, 'children', next ); } ), direction: 'children' };
							measure( node );
							node.width = Math.max( node.width, unit.parents.length * 200 );
							sideFamilies.set( key, { parents: unit.parents, node: node, level: -trail.length } );
						}
					} );
				}
				nodes.forEach( measure );
				return nodes;
			}
			function measure( node ) {
				node.width = Math.max( node.row.length * 200, node.children.reduce( function ( total, child ) { return total + child.width; }, 0 ) );
				node.up = Math.max( 0, ...node.children.map( function ( child ) { return child.up + ( node.direction === 'parents' ? 1 : -1 ); } ) );
				node.down = Math.max( 0, ...node.children.map( function ( child ) { return child.down + ( node.direction === 'children' ? 1 : -1 ); } ) );
			}
			units.forEach( function ( unit ) {
				unit.above = unit.parents.flatMap( function ( id ) { return branch( id, 'parents', [], mode === 'parents' ? unit.children : ids( id, 'children' ) ); } );
				unit.below = unit.children.flatMap( function ( id ) { return branch( id, 'children', unit.parents ); } );
				unit.width = Math.max( ...[unit.above, unit.below].map( function ( nodes ) { return nodes.reduce( function ( total, node ) { return total + node.width; }, 0 ); } ) );
			} );
			var above = Math.max( 1, ...units.flatMap( function ( unit ) { return unit.above.map( function ( node ) { return node.up + 1; } ); } ) );
			var below = Math.max( 1, ...units.flatMap( function ( unit ) { return unit.below.map( function ( node ) { return node.down + 1; } ).concat( unit.above.map( function ( node ) { return node.down; } ) ); } ) );
			var sideBranches = Array.from( sideFamilies.values() );
			above = Math.max( above, ...sideBranches.map( function ( family ) { return 1 - family.level; } ) );
			below = Math.max( below, ...sideBranches.map( function ( family ) { return family.level + family.node.down; } ) );
			var required = units.reduce( function ( total, unit ) { return total + unit.width + 80; }, 0 ) + sideBranches.reduce( function ( total, family ) { return total + family.node.width + 80; }, 0 );
			var sideSpace = viewport.clientWidth / ( 2 * scale );
			var width = Math.max( viewport.clientWidth / scale, required, 700 ) + sideSpace * 2;
			// Keep screen-sized breathing room at every zoom level,
			// so the tree can be panned toward the center from any edge.
			canvasTopPadding = viewport.clientHeight / 2;
			var topSpace = canvasTopPadding / scale;
			var height = ( above + below ) * 280 + 80 + topSpace * 2;
			canvas.replaceChildren();
			canvas.style.width = width * scale + 'px'; canvas.style.height = height * scale + 'px';
			var stage = element( 'div', '', 'familypedia-explorer__stage' );
			stage.style.width = width + 'px'; stage.style.height = height + 'px'; stage.style.transform = 'scale(' + scale + ')';
			canvas.appendChild( stage );
			var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			svg.setAttribute( 'width', width ); svg.setAttribute( 'height', height ); svg.setAttribute( 'aria-hidden', 'true' );
			stage.appendChild( svg ); positions = {};
			function path( d ) {
				var line = document.createElementNS( svg.namespaceURI, 'path' ); line.setAttribute( 'd', d ); svg.appendChild( line );
			}
			function card( id, point, direction, repeated, otherChildren, childKeys ) {
				if ( ! positions[id] ) {
					positions[id] = point;
					var card = element( 'div', '', 'familypedia-explorer__card' );
					card.style.left = point.x + 'px'; card.style.top = point.y + 'px';
					var select = button( people[id].title, function () { details( id, select ); } );
					select.dataset.person = id; select.setAttribute( 'aria-pressed', String( selected === id ) );
					var initials = people[id].title.split( /\s+/ ).map( function ( word ) { return word[0]; } ).slice( 0, 2 ).join( '' );
					select.prepend( element( 'span', initials, 'familypedia-explorer__avatar' ) );
					card.appendChild( select ); card.appendChild( element( 'small', people[id].years ) ); stage.appendChild( card );
				}
				point = positions[id];
				if ( repeated ) { return point; }
				if ( ids( id, direction ).length ) { branchControl( id, point, direction ); }
				if ( otherChildren ) { branchControl( id, point, 'children', otherChildren, childKeys ); }
				return point;
			}
			function branchControl( id, point, direction, count, keys ) {
				var controlKey = id + ':' + direction;
				if ( branchControls.has( controlKey ) ) { return; }
				branchControls.add( controlKey );
				keys = keys || [id + ':' + direction];
				var open = keys.every( function ( key ) { return expanded.has( key ); } );
				var toggle = button( ( direction === 'parents' ? '↑ ' : '' ) + labels[direction] + ( count ? ' (' + count + ')' : '' ) + ( open ? ' −' : ' +' ), function () {
					var old = positions[id]; var left = viewport.scrollLeft; var top = viewport.scrollTop;
					keys.forEach( function ( key ) { if ( open ) { expanded.delete( key ); } else { expanded.add( key ); } } );
					draw();
					viewport.scrollLeft = left + ( positions[id].x - old.x ) * scale;
					viewport.scrollTop = top + ( positions[id].y - old.y ) * scale;
					var replacement = canvas.querySelector( '[data-owner="' + id + '"][data-branch="' + direction + '"]' );
					if ( replacement ) { replacement.focus( { preventScroll: true } ); }
				} );
				toggle.className = 'familypedia-explorer__branch'; toggle.dataset.owner = id; toggle.dataset.branch = direction;
				toggle.setAttribute( 'aria-expanded', String( open ) );
				toggle.style.left = point.x + 'px'; toggle.style.top = ( point.y + ( direction === 'parents' ? -29 : 168 ) ) + 'px'; stage.appendChild( toggle );
			}
			function bus( parents, children ) {
				if ( ! parents.length || ! children.length ) { return; }
								var y = children[0].y - 50;
				parents.forEach( function ( point ) { path( 'M' + ( point.x + 80 ) + ',' + ( point.y + 155 ) + ' V' + y ); } );
				var xs = parents.concat( children ).map( function ( point ) { return point.x + 80; } );
				path( 'M' + Math.min( ...xs ) + ',' + y + ' H' + Math.max( ...xs ) );
				children.forEach( function ( point ) { path( 'M' + ( point.x + 80 ) + ',' + y + ' V' + point.y ); } );
			}
			function forest( nodes, x, y, space ) {
				var total = nodes.reduce( function ( sum, node ) { return sum + node.width; }, 0 );
				var offset = x + ( space - total ) / 2;
				return nodes.map( function ( node ) {
					var points = node.row.map( function ( id, index ) {
						var point = { x: offset + ( node.width - node.row.length * 200 ) / 2 + index * 200, y: y };
						return card( id, point, node.direction, node.repeated || index > 0, node.otherChildren, node.childKeys );
					} );
					if ( points.length > 1 ) { path( 'M' + ( points[0].x + 80 ) + ',' + ( y + 75 ) + ' H' + ( points[points.length - 1].x + 80 ) ); }
					var outward = forest( node.children, offset, y + ( node.direction === 'parents' ? -280 : 280 ), node.width );
					if ( node.direction === 'parents' ) { bus( outward, points ); } else { bus( points, outward ); }
					offset += node.width;
					return points[0];
				} );
			}
			var offset = ( width - required ) / 2;
			units.forEach( function ( unit ) {
				var y = topSpace + 55 + ( above - 1 ) * 280;
				var parents = forest( unit.above, offset, y, unit.width );
				var children = forest( unit.below, offset, y + 280, unit.width );
				if ( parents.length > 1 ) { path( 'M' + ( parents[0].x + 80 ) + ',' + ( y + 75 ) + ' H' + ( parents[parents.length - 1].x + 80 ) ); }
				bus( parents, children ); offset += unit.width + 80;
			} );
			// Reserve separate columns for newly revealed children, while reusing
			// the ancestor cards already drawn on the path to the root.
			sideBranches.forEach( function ( family ) {
				var y = topSpace + 55 + ( above - 1 + family.level ) * 280;
				family.parents.forEach( function ( id, index ) {
					if ( ! positions[id] ) { card( id, { x: offset + index * 200, y: y }, 'parents', true ); }
				} );
				family.points = forest( family.node.children, offset, y + 280, family.node.width );
				offset += family.node.width + 80;
			} );
			sideBranches.forEach( function ( family ) {
				bus( family.parents.map( function ( id ) { return positions[id]; } ), family.points );
			} );

		}

		syncViewUrl();
		viewControl.addEventListener( 'change', function () { view = viewControl.value; syncViewUrl(); scale = view === 'horizontal' ? 0.8 : 1; draw(); center(); } );

		Object.keys( people ).sort( function ( a, b ) { return ( people[a].picker_label || people[a].title ).localeCompare( people[b].picker_label || people[b].title ); } ).forEach( function ( id ) {
			var option = element( 'option', people[id].picker_label || people[id].title ); option.value = id; search.appendChild( option );
		} );
		search.addEventListener( 'change', function () { if ( people[search.value] ) { if ( view === 'horizontal' ) { details( search.value ); } else { navigate( search.value ); } } } );
		explorer.querySelectorAll( '[data-tree-zoom]' ).forEach( function ( control ) {
			control.addEventListener( 'click', function () { scale = Math.max( 0.4, Math.min( view === 'fan' ? 12 : 1.6, view === 'fan' ? scale * Math.pow( 1.25, Number( control.dataset.treeZoom ) ) : scale + Number( control.dataset.treeZoom ) * 0.2 ) ); draw(); center(); } );
		} );
		explorer.querySelector( '[data-tree-reset]' ).addEventListener( 'click', function () { scale = 1; search.value = ''; panel.hidden = true; selected = initial; root = initial; mode = explorer.dataset.mode; expanded = new Set( example ? exampleBranches : [] ); draw(); center(); } );
		var tools = explorer.querySelector( '.familypedia-explorer__tools' );
		var toggleTools = explorer.querySelector( '[data-tree-toggle-tools]' );
		var fullscreen = explorer.querySelector( '[data-tree-fullscreen]' );
		var fullscreenScroll;
		tools.id = 'familypedia-tree-tools-' + Array.from( document.querySelectorAll( '[data-tree-explorer]' ) ).indexOf( explorer );
		toggleTools.setAttribute( 'aria-controls', tools.id );
		toggleTools.addEventListener( 'click', function () {
			tools.hidden = ! tools.hidden;
			toggleTools.setAttribute( 'aria-expanded', String( ! tools.hidden ) );
			var label = tools.hidden ? toggleTools.dataset.show : toggleTools.dataset.hide;
			toggleTools.setAttribute( 'aria-label', label );
			toggleTools.title = label;
		} );
		function setFullscreen( active ) {
			if ( active === explorer.classList.contains( 'is-fullscreen' ) ) { return; }
			if ( active ) { fullscreenScroll = { x: window.scrollX, y: window.scrollY }; }
			explorer.classList.toggle( 'is-fullscreen', active );
			document.documentElement.classList.toggle( 'familypedia-tree-fullscreen', active );
			fullscreen.setAttribute( 'aria-pressed', String( active ) );
			var label = active ? fullscreen.dataset.exit : fullscreen.dataset.enter;
			fullscreen.setAttribute( 'aria-label', label );
			fullscreen.title = label;
			fullscreen.querySelector( '[data-tree-fullscreen-icon]' ).setAttribute( 'd', active ? 'M3 8h5V3m8 0v5h5M8 21v-5H3m18 0h-5v5' : 'M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5' );
			if ( ! active ) {
				fullscreen.focus( { preventScroll: true } );
				window.scrollTo( fullscreenScroll.x, fullscreenScroll.y );
			}
		}
		function exitFullscreen() {
			if ( document.fullscreenElement === explorer && document.exitFullscreen ) {
				document.exitFullscreen().catch( function () {} );
			}
			setFullscreen( false );
		}
		fullscreen.addEventListener( 'click', function () {
			if ( explorer.classList.contains( 'is-fullscreen' ) ) { exitFullscreen(); return; }
			setFullscreen( true );
			if ( explorer.requestFullscreen ) {
				explorer.requestFullscreen().catch( function () { /* Keep the viewport fallback. */ } );
			}
		} );
		document.addEventListener( 'fullscreenchange', function () {
			if ( ! document.fullscreenElement ) { setFullscreen( false ); }
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' && mobileControls.matches && ! tools.hidden && ! explorer.querySelector( 'dialog[open]' ) ) { toggleTools.click(); toggleTools.focus(); return; }
			if ( event.key === 'Escape' && explorer.classList.contains( 'is-fullscreen' ) && ! explorer.querySelector( 'dialog[open]' ) ) { exitFullscreen(); }
		} );
		explorer.querySelector( '.familypedia-explorer__display-controls' ).hidden = false;
		explorer.querySelector( '.familypedia-explorer__tools' ).hidden = false;
		var mobileControls = window.matchMedia( '(max-width: 700px)' );
		var displayControls = explorer.querySelector( '.familypedia-explorer__display-controls' );
		var zoomControls = explorer.querySelector( '.familypedia-explorer__zoom' );
		var resetControl = explorer.querySelector( '[data-tree-reset]' );
		var zoomHome = document.createComment( 'Zoom controls' );
		var resetHome = document.createComment( 'Reset control' );
		zoomControls.before( zoomHome );
		resetControl.before( resetHome );
		function arrangeControls() {
			if ( mobileControls.matches ) {
				displayControls.insertBefore( zoomControls, fullscreen );
				displayControls.insertBefore( resetControl, fullscreen );
			} else {
				zoomHome.after( zoomControls );
				resetHome.after( resetControl );
			}
			tools.hidden = mobileControls.matches;
			toggleTools.setAttribute( 'aria-expanded', String( ! tools.hidden ) );
			var label = tools.hidden ? toggleTools.dataset.show : toggleTools.dataset.hide;
			toggleTools.setAttribute( 'aria-label', label );
			toggleTools.title = label;
		}
		arrangeControls();
		mobileControls.addEventListener( 'change', arrangeControls );

		explorer.querySelector( '.familypedia-explorer__body' ).hidden = false;
		explorer.querySelector( '[data-tree-fallback]' ).hidden = true;
		var drag;
		var touches = new Map();
		var pinch;
		var suppressClick = false;
		function midpoint() {
			var points = Array.from( touches.values() ).slice( 0, 2 );
			var bounds = viewport.getBoundingClientRect();
			return {
				x: ( points[0].x + points[1].x ) / 2 - bounds.left - viewport.clientLeft,
				y: ( points[0].y + points[1].y ) / 2 - bounds.top - viewport.clientTop,
				distance: Math.hypot( points[0].x - points[1].x, points[0].y - points[1].y )
			};
		}
		function chartOrigin() {
			if ( view === 'fan' ) {
				var matrix = canvas.querySelector( 'svg > g' ).transform.baseVal.consolidate().matrix;
				return { x: matrix.e, y: matrix.f };
			}
			return { x: positions[root].x * scale, y: positions[root].y * scale };
		}
		viewport.classList.add( 'has-touch-controls' );
		viewport.addEventListener( 'pointerdown', function ( event ) {
			if ( event.pointerType === 'touch' ) {
				if ( ! touches.size ) { suppressClick = false; }
				touches.set( event.pointerId, { x: event.clientX, y: event.clientY } );
				if ( touches.size === 2 ) {
					var middle = midpoint();
					var origin = chartOrigin();
					pinch = { distance: Math.max( 1, middle.distance ), scale: scale, x: ( viewport.scrollLeft + middle.x - origin.x ) / scale, y: ( viewport.scrollTop + middle.y - origin.y ) / scale };
					drag = null;
					suppressClick = true;
					touches.forEach( function ( point, id ) { viewport.setPointerCapture( id ); } );
					return;
				}
				if ( touches.size > 2 ) { return; }
			} else {
				if ( event.button !== 0 ) { return; }
				// A new click ends suppression from the previous drag, including on controls.
				suppressClick = false;
				if ( event.target.closest( 'button, a, [role=button]' ) ) { return; }
				viewport.setPointerCapture( event.pointerId );
			}
			drag = { id: event.pointerId, x: event.clientX, y: event.clientY, left: viewport.scrollLeft, top: viewport.scrollTop };
		} );
		viewport.addEventListener( 'pointermove', function ( event ) {
			if ( touches.has( event.pointerId ) ) { touches.set( event.pointerId, { x: event.clientX, y: event.clientY } ); }
			if ( pinch && touches.size >= 2 ) {
				var middle = midpoint();
				scale = Math.max( 0.4, Math.min( view === 'fan' ? 12 : 1.6, pinch.scale * middle.distance / pinch.distance ) );
				draw();
				var origin = chartOrigin();
				viewport.scrollLeft = origin.x + pinch.x * scale - middle.x;
				viewport.scrollTop = origin.y + pinch.y * scale - middle.y;
			} else if ( drag && drag.id === event.pointerId ) {
				if ( ! suppressClick && Math.hypot( event.clientX - drag.x, event.clientY - drag.y ) < 6 ) { return; }
				suppressClick = true;
				viewport.setPointerCapture( event.pointerId );
				viewport.scrollLeft = drag.left - event.clientX + drag.x;
				viewport.scrollTop = drag.top - event.clientY + drag.y;
			}
		} );
		function endPointer( event ) {
			touches.delete( event.pointerId );
			pinch = null;
			drag = null;
			if ( event.type === 'pointercancel' || event.type === 'lostpointercapture' ) { touches.clear(); return; }
			if ( touches.size === 1 ) {
				touches.forEach( function ( point, id ) { drag = { id: id, x: point.x, y: point.y, left: viewport.scrollLeft, top: viewport.scrollTop }; } );
			}
		}
		viewport.addEventListener( 'pointerup', endPointer );
		viewport.addEventListener( 'pointercancel', endPointer );
		viewport.addEventListener( 'lostpointercapture', function ( event ) { if ( event.target === viewport && touches.has( event.pointerId ) ) { endPointer( event ); } } );
		viewport.addEventListener( 'click', function ( event ) {
			if ( suppressClick ) { event.preventDefault(); event.stopPropagation(); }
		}, true );
		if ( view === 'horizontal' ) { scale = 0.8; }
		var restoredHorizontal = history.state && history.state.familypediaHorizontal;
		draw(); center();
		if ( view === 'horizontal' && restoredHorizontal && restoredHorizontal.root === root ) {
			scale = restoredHorizontal.scale; selected = people[restoredHorizontal.selected] ? restoredHorizontal.selected : root; draw();
			if ( restoredHorizontal.open ) { details( selected, null, true ); }
			viewport.scrollLeft = restoredHorizontal.left; viewport.scrollTop = restoredHorizontal.top;
		}
		viewport.addEventListener( 'scroll', function () { clearTimeout( horizontalRememberTimer ); horizontalRememberTimer = setTimeout( rememberHorizontal, 250 ); } );
		window.addEventListener( 'pagehide', rememberHorizontal );
		if ( typeof ResizeObserver !== 'undefined' ) {
			new ResizeObserver( function () { var left = viewport.scrollLeft, top = viewport.scrollTop; draw(); if ( view === 'horizontal' ) { viewport.scrollLeft = left; viewport.scrollTop = top; return; } center(); } ).observe( viewport );
		}
	} );
}() );
