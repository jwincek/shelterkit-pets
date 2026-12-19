/**
 * Shelter Details in the block editor.
 *
 * SHARED FILE, like the PHP beside it. The source is
 * https://github.com/jwincek/shelterkit-profile: never edit a copy.
 *
 * WordPress tells the editor only the name and label of a bindings source
 * registered in PHP. Without this file, every block bound to Shelter Details
 * reads "Shelter Details" in the editor, and a bound link is dropped. This
 * adds the values, and the list of fields the block's Attributes panel
 * offers.
 *
 * ShelterKit_Profile::editor_data() supplies everything, strings included,
 * so nothing here is translated, and the values follow the same rules as the
 * page: a link only in a button or navigation link, text only in a text
 * attribute.
 *
 * @package ShelterKit
 * @since 1.5.0
 */
( function ( blocks, data ) {
	'use strict';

	if ( ! blocks || ! blocks.registerBlockBindingsSource || ! data ) {
		return;
	}

	var TEXT_ATTRIBUTES = [ 'content', 'text', 'alt', 'title', 'caption' ];

	// Rich text is HTML. Alt and title are attributes, which the editor
	// escapes itself.
	var RICH_TEXT_ATTRIBUTES = [ 'content', 'text', 'caption' ];

	function has( object, key ) {
		return Object.prototype.hasOwnProperty.call( object, key );
	}

	// Only the main location exists in this version. A binding to another
	// keeps its saved text, as it does on the page.
	function bindsMainLocation( bindingArgs ) {
		return ! has( bindingArgs, 'location' ) || 'main' === bindingArgs.location;
	}

	function escapeHtml( text ) {
		return String( text )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' );
	}

	blocks.registerBlockBindingsSource( {
		name: data.source,
		label: data.label,

		getValues: function ( args ) {
			var values = {};
			var blockName = args.select( 'core/block-editor' ).getBlockName( args.clientId );

			Object.keys( args.bindings ).forEach( function ( attribute ) {
				var bindingArgs = args.bindings[ attribute ].args || {};
				var key = bindingArgs.key;

				if ( ! bindsMainLocation( bindingArgs ) ) {
					return;
				} else if ( 'url' === attribute ) {
					if ( data.linkBlocks.indexOf( blockName ) !== -1 && has( data.links, key ) ) {
						values[ attribute ] = data.links[ key ];
					}
				} else if ( TEXT_ATTRIBUTES.indexOf( attribute ) !== -1 && has( data.text, key ) ) {
					values[ attribute ] = RICH_TEXT_ATTRIBUTES.indexOf( attribute ) !== -1
						? escapeHtml( data.text[ key ] )
						: data.text[ key ];
				}
			} );

			return values;
		},

		getFieldsList: function () {
			return data.fields.map( function ( field ) {
				return { label: field.label, type: 'string', args: { key: field.key } };
			} );
		},
	} );
}( window.wp && window.wp.blocks, window.shelterkitProfile ) );
