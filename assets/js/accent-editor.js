/**
 * The Accent setting of the pet blocks (#168).
 *
 * Every pet block whose block.json declares accentColor gets an Accent panel
 * under Styles. withColors() stores a palette color as its slug
 * (accentColor), so the block follows the theme when the palette changes,
 * and any other color as customAccentColor.
 *
 * On the page, the server writes the choice on the block's wrapper as
 * --petsync-accent (Petsync_Blocks::apply_accent_support()). Here it goes on
 * the block's editor wrapper too, so blocks nested inside it, such as Pet
 * Details' gallery and buttons, show it while editing.
 *
 * Buttons and badges print white text on the accent, so the panel checks
 * the accent against white.
 *
 * Uses wp.element.createElement, no build step.
 * @param wp
 */

( function ( wp ) {
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const {
		InspectorControls,
		PanelColorSettings,
		ContrastChecker,
		withColors,
	} = wp.blockEditor;
	const { getBlockType } = wp.blocks;

	const HEX = /^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i;
	const SLUG = /^[a-z0-9-]+$/;

	/**
	 * Whether a block has the setting: one of the plugin's, declaring it.
	 *
	 * @param {string} name Block name.
	 * @return {boolean} Whether it does.
	 */
	function hasAccent( name ) {
		if ( ! name || name.indexOf( 'petsync/' ) !== 0 ) {
			return false;
		}
		const type = getBlockType( name );
		return !! ( type && type.attributes && type.attributes.accentColor );
	}

	/**
	 * The chosen accent as a CSS value, as the server writes it, or ''.
	 *
	 * @param {Object} attributes Block attributes.
	 * @return {string} A CSS color, or ''.
	 */
	function accentValue( attributes ) {
		const slug =
			typeof attributes.accentColor === 'string'
				? attributes.accentColor
						.replace( /([a-z])([A-Z])/g, '$1-$2' )
						.replace( /([a-zA-Z])([0-9])/g, '$1-$2' )
						.toLowerCase()
				: '';
		if ( slug && SLUG.test( slug ) ) {
			return 'var(--wp--preset--color--' + slug + ')';
		}
		const custom = attributes.customAccentColor;
		return typeof custom === 'string' && HEX.test( custom ) ? custom : '';
	}

	const AccentPanel = withColors( { accentColor: 'color' } )(
		function ( props ) {
			const accent = props.accentColor && props.accentColor.color;

			return el(
				InspectorControls,
				{ group: 'styles' },
				el(
					PanelColorSettings,
					{
						title: __( 'Accent', 'shelterkit-pets' ),
						colorSettings: [
							{
								value: accent,
								onChange: props.setAccentColor,
								label: __( 'Accent', 'shelterkit-pets' ),
							},
						],
					},
					el(
						'p',
						{ className: 'components-base-control__help' },
						__(
							'Buttons, links, selected filters and highlights. With none chosen, the block uses the Brand color from Shelter Details, or else the theme’s.',
							'shelterkit-pets'
						)
					),
					accent
						? el( ContrastChecker, {
								backgroundColor: accent,
								textColor: '#ffffff',
						  } )
						: null
				)
			);
		}
	);

	addFilter(
		'editor.BlockEdit',
		'petsync/accent',
		createHigherOrderComponent( function ( BlockEdit ) {
			return function ( props ) {
				if ( ! props.isSelected || ! hasAccent( props.name ) ) {
					return el( BlockEdit, props );
				}
				return el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el( AccentPanel, props )
				);
			};
		}, 'withPetsyncAccent' )
	);

	addFilter(
		'editor.BlockListBlock',
		'petsync/accent-style',
		createHigherOrderComponent( function ( BlockListBlock ) {
			return function ( props ) {
				const color = hasAccent( props.name )
					? accentValue( props.attributes || {} )
					: '';
				if ( ! color ) {
					return el( BlockListBlock, props );
				}
				const wrapperProps = Object.assign( {}, props.wrapperProps );
				wrapperProps.style = Object.assign( {}, wrapperProps.style, {
					'--petsync-accent': color,
				} );
				return el(
					BlockListBlock,
					Object.assign( {}, props, { wrapperProps } )
				);
			};
		}, 'withPetsyncAccentStyle' )
	);
} )( window.wp );
