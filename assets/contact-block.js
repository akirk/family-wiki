( function ( blocks, element, editor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'family-wiki/contact', {
		title: __( 'Contact', 'family-wiki' ),
		description: __( 'Addresses, phone numbers, links and notes, written freely.', 'family-wiki' ),
		icon: 'id-alt',
		category: 'widgets',
		transforms: {
			from: [ 'core/paragraph', 'core/heading', 'core/list' ].map( function ( name ) {
				return {
					type: 'block',
					blocks: [ name ],
					isMultiBlock: true,
					transform: function ( attributes, innerBlocks ) {
						return blocks.createBlock( 'family-wiki/contact', {}, attributes.map( function ( attrs, index ) {
							return blocks.createBlock( name, attrs, innerBlocks[index] );
						} ) );
					}
				};
			} )
		},
		edit: function () {
			var blockProps = editor.useBlockProps( {
				style: { border: '1px dashed #949494', padding: '16px' }
			} );
			return el( 'div', blockProps,
				el( 'div', { style: { fontSize: '12px', marginBottom: '12px' } }, __( 'Contact · Included in the contact directory', 'family-wiki' ) ),
				el( editor.InnerBlocks, {
					allowedBlocks: [ 'core/paragraph', 'core/heading', 'core/list' ],
					template: [
						[ 'core/heading', { level: 4, content: __( 'Contact details', 'family-wiki' ) } ],
						[ 'core/paragraph', { placeholder: __( 'Address, phone, email, links or notes…', 'family-wiki' ) } ]
					]
				} )
			);
		},
		save: function () {
			return el( 'div', editor.useBlockProps.save(), el( editor.InnerBlocks.Content ) );
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n ) );
