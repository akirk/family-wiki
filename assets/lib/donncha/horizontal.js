// SPDX-License-Identifier: GPL-2.0-or-later
// Fixed ancestor layout adapted from Donncha Ó Caoimh's tree.js; see README.md.
( function () {
	'use strict';
	window.FamilypediaHorizontal = {
		width: 124, height: 68,
		layout: function ( people, root ) {
			var nodes = [], rows = 0;
			function place( id, line ) {
				var ups = people[id].parents.map( String ).filter( function ( parent ) {
					return people[parent] && ! line.concat( id ).includes( parent );
				} ).map( function ( parent ) { return place( parent, line.concat( id ) ); } );
				var y = ups.length ? ( ups[0].y + ups[ups.length - 1].y ) / 2 : rows++ * 78;
				var node = { id: id, ups: ups, x: line.length * 164, y: y };
				nodes.push( node );
				return node;
			}
			if ( people[root] ) { place( String( root ), [] ); }
			return { nodes: nodes, width: nodes.reduce( function ( max, node ) { return Math.max( max, node.x + 124 ); }, 0 ), height: Math.max( 0, ( rows - 1 ) * 78 + 68 ) };
		},
		// Find the nearest relative on the fixed map without changing its layout.
		connection: function ( people, nodes, id ) {
			var onMap = new Set( nodes.map( function ( node ) { return node.id; } ) );
			var seen = new Set( [String( id )] ), queue = [String( id )];
			for ( var i = 0; i < queue.length; i++ ) {
				var current = queue[i];
				if ( onMap.has( current ) ) { return current; }
				if ( ! people[current] ) { continue; }
				['parents', 'partners', 'children'].forEach( function ( group ) {
					people[current][group].map( String ).forEach( function ( relative ) {
						if ( people[relative] && ! seen.has( relative ) ) { seen.add( relative ); queue.push( relative ); }
					} );
				} );
			}
			return null;
		}
	};
}() );
