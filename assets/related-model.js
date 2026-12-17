/* Adapt Familypedia's relationship index to the MIT-licensed Agentree engine. */
( function () {
	'use strict';
	window.FamilypediaRelatedModel = function ( people ) {
		var families = new Map();
		function family( ids ) {
			var key = JSON.stringify( ids.slice().sort() );
			if ( ! families.has( key ) ) { families.set( key, { id: key, partners: ids, children: [], unmarried: true } ); }
			return families.get( key );
		}
		Object.keys( people ).forEach( function ( id ) {
			var person = people[id];
			var parents = person.parents.map( String ).filter( function ( key ) { return people[key]; } );
			if ( parents.length ) { family( parents ).children.push( id ); }
			( person.relationships || [] ).forEach( function ( partner ) {
				if ( people[String( partner.id )] ) { family( [id, String( partner.id )] ).unmarried = ! partner.wed; }
			} );
		} );
		return window.FamilypediaKinship.buildModel( {
			people: Object.keys( people ).map( function ( id ) {
				return { id: id, name: people[id].title, sex: { Male: 'm', Female: 'f' }[people[id].sex] || 'u' };
			} ),
			families: Array.from( families.values() )
		} );
	};
}() );
