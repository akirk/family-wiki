/* Adapt Familypedia's relationship index to the MIT-licensed Agentree engine. */
( function () {
	'use strict';
	// Return a translatable sentence key and its ordered substitution values.
	window.FamilypediaRelatedSummary = function ( model, first, second ) {
		var blood = model.blood( first, second );
		if ( ! blood ) { return null; }
		var key, names = [first.n, second.n];
		if ( blood.a === 0 || blood.b === 0 ) {
			var distance = Math.max( blood.a, blood.b );
			if ( ! distance ) { return null; }
			var ancestor = blood.a === 0;
			var sex = model.sexOf( first );
			var terms = distance === 1 ? ( ancestor ? { m: 'father', f: 'mother', u: 'parent' } : { m: 'son', f: 'daughter', u: 'child' } ) :
				( ancestor ? { m: 'grandfather', f: 'grandmother', u: 'grandparent' } : { m: 'grandson', f: 'granddaughter', u: 'grandchild' } );
			var prefix = distance <= 2 ? '' : distance === 3 ? 'great_' : distance === 4 ? 'great_great_' : 'numbered_great_';
			return { key: prefix + terms[sex] + '_sentence', values: names.concat( [distance - 2] ) };
		} else if ( blood.a === 1 && blood.b === 1 ) { key = 'sibling_sentence'; }
		else if ( ( blood.a === 1 && blood.b === 2 ) || ( blood.a === 2 && blood.b === 1 ) ) {
			var older = blood.a === 1 ? first : second;
			key = { m: 'uncle_sentence', f: 'aunt_sentence' }[model.sexOf( older )] || 'avuncular_sentence';
			if ( older === second ) { names.reverse(); }
		} else if ( blood.a > 1 && blood.b > 1 ) {
			var removed = Math.abs( blood.a - blood.b );
			key = removed === 0 ? 'cousin_sentence' : removed === 1 ? 'cousin_once_sentence' : removed === 2 ? 'cousin_twice_sentence' : 'cousin_removed_sentence';
		}
		return key ? { key: key, values: names.concat( [Math.min( blood.a, blood.b ) - 1, Math.abs( blood.a - blood.b )] ) } : null;
	};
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
