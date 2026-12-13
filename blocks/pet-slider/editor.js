/**
 * Pet Slider Block - Editor Controls
 * 
 * Adds inspector controls for customizing slider appearance.
 * Uses vanilla JS with wp.element.createElement (no JSX/build required).
 */

( function( wp ) {
	const { createElement: el, Fragment, useEffect, useRef } = wp.element;
	const { __ } = wp.i18n;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls } = wp.blockEditor;
	const { 
		PanelBody, 
		SelectControl,
		FontSizePicker,
		ToggleControl,
		TextControl,
	} = wp.components;
	const { useSelect } = wp.data;

	/**
	 * Add inspector controls to the block editor.
	 */
	const withInspectorControls = createHigherOrderComponent( function( BlockEdit ) {
		return function( props ) {
			if ( props.name !== 'petsync/pet-slider' ) {
				return el( BlockEdit, props );
			}

			const { attributes, setAttributes, clientId } = props;
			const {
				nameFontSize = '',
				nameFontFamily = '',
				metaFontSize = '',
				metaFontFamily = '',
				similarPetsMode = false,
				filterAnimal = '',
				filterAge = '',
			} = attributes;

			// Track style element ref for cleanup.
			const styleRef = useRef( null );

			// Get theme font sizes and families.
			const editorSettings = useSelect( function( select ) {
				const settings = select( 'core/block-editor' ).getSettings();
				return {
					fontSizes: settings.fontSizes || [],
					fontFamilies: settings.__experimentalFontFamilies?.theme || 
						settings.fontFamilies || 
						[],
				};
			}, [] );

			const fontFamilyOptions = [
				{ label: __( 'Default', 'shelterkit-pets' ), value: '' }
			].concat(
				editorSettings.fontFamilies.map( function( font ) {
					return {
						label: font.name,
						value: font.fontFamily || font.slug,
					};
				} )
			);

			// Inject scoped styles into the editor iframe.
			useEffect( function() {
				const styleId = 'pet-slider-editor-styles-' + clientId;
				
				// Try to find the editor iframe.
				const iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
				const targetDoc = iframe ? iframe.contentDocument : document;
				
				let styleEl = targetDoc.getElementById( styleId );
				
				if ( ! styleEl ) {
					styleEl = targetDoc.createElement( 'style' );
					styleEl.id = styleId;
					targetDoc.head.appendChild( styleEl );
				}
				
				styleRef.current = styleEl;

				// Build scoped CSS targeting this specific block in the editor, so
				// a font change shows at once rather than when the server preview
				// next refreshes. The card gap and corners need none of this: the
				// preview reads them from the standard settings (#171).
				const selector = '[data-block="' + clientId + '"] .pet-slider';
				let css = '';
				
				if ( nameFontSize ) {
					css += selector + ' .pet-slider__name { font-size: ' + nameFontSize + ' !important; }';
				}
				if ( nameFontFamily ) {
					css += selector + ' .pet-slider__name { font-family: ' + nameFontFamily + ' !important; }';
				}
				if ( metaFontSize ) {
					css += selector + ' .pet-slider__meta { font-size: ' + metaFontSize + ' !important; }';
				}
				if ( metaFontFamily ) {
					css += selector + ' .pet-slider__meta { font-family: ' + metaFontFamily + ' !important; }';
				}

				styleEl.textContent = css;

				// Cleanup on unmount.
				return function() {
					if ( styleRef.current && styleRef.current.parentNode ) {
						styleRef.current.parentNode.removeChild( styleRef.current );
					}
				};
			}, [ clientId, nameFontSize, nameFontFamily, metaFontSize, metaFontFamily ] );

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				el(
					InspectorControls,
					null,
					// Similar Pets Panel (show first when on single pet template)
					el(
						PanelBody,
						{
							title: __( 'Similar Pets', 'shelterkit-pets' ),
							initialOpen: similarPetsMode,
						},
						el( ToggleControl, {
							label: __( 'Similar Pets Mode', 'shelterkit-pets' ),
							help: similarPetsMode 
								? __( 'Shows pets filtered by current pet\'s type and age. Adapts to card layout for 1-3 results.', 'shelterkit-pets' )
								: __( 'Enable to filter by current pet\'s animal type and age group.', 'shelterkit-pets' ),
							checked: similarPetsMode,
							onChange: function( value ) {
								setAttributes( { similarPetsMode: value } );
							},
						} ),
						similarPetsMode && el(
							Fragment,
							null,
							el( 'p', {
								className: 'components-base-control__help',
								style: { marginTop: '8px', marginBottom: '16px', fontStyle: 'italic' }
							}, __( 'Leave fields empty to auto-detect from current pet. Override by entering a specific value.', 'shelterkit-pets' ) ),
							el( TextControl, {
								label: __( 'Filter by Animal Type (slug)', 'shelterkit-pets' ),
								help: __( 'e.g., "dog", "cat" - leave empty to use current pet\'s type', 'shelterkit-pets' ),
								value: filterAnimal,
								onChange: function( value ) {
									setAttributes( { filterAnimal: value } );
								},
							} ),
							el( TextControl, {
								label: __( 'Filter by Age Group (slug)', 'shelterkit-pets' ),
								help: __( 'e.g., "puppy", "adult", "senior" - leave empty to use current pet\'s age', 'shelterkit-pets' ),
								value: filterAge,
								onChange: function( value ) {
									setAttributes( { filterAge: value } );
								},
							} )
						)
					),
					// Typography Panel
					el(
						PanelBody,
						{
							title: __( 'Typography', 'shelterkit-pets' ),
							initialOpen: false,
						},
						// Pet Name Typography
						el( 'p', { 
							className: 'components-base-control__label',
							style: { marginBottom: '8px', fontWeight: '500' }
						}, __( 'Pet Name', 'shelterkit-pets' ) ),
						el( FontSizePicker, {
							fontSizes: editorSettings.fontSizes,
							value: nameFontSize,
							onChange: function( value ) {
								setAttributes( { nameFontSize: value } );
							},
							fallbackFontSize: 18,
							withReset: true,
						} ),
						fontFamilyOptions.length > 1 && el( SelectControl, {
							label: __( 'Pet Name Font', 'shelterkit-pets' ),
							value: nameFontFamily,
							options: fontFamilyOptions,
							onChange: function( value ) {
								setAttributes( { nameFontFamily: value } );
							},
						} ),
						// Pet Meta Typography
						el( 'div', { style: { marginTop: '24px' } },
							el( 'p', { 
								className: 'components-base-control__label',
								style: { marginBottom: '8px', fontWeight: '500' }
							}, __( 'Pet Meta (breed, age, etc.)', 'shelterkit-pets' ) ),
							el( FontSizePicker, {
								fontSizes: editorSettings.fontSizes,
								value: metaFontSize,
								onChange: function( value ) {
									setAttributes( { metaFontSize: value } );
								},
								fallbackFontSize: 14,
								withReset: true,
							} ),
							fontFamilyOptions.length > 1 && el( SelectControl, {
								label: __( 'Pet Meta Font', 'shelterkit-pets' ),
								value: metaFontFamily,
								options: fontFamilyOptions,
								onChange: function( value ) {
									setAttributes( { metaFontFamily: value } );
								},
							} )
						)
					)
				)
			);
		};
	}, 'withInspectorControls' );

	addFilter(
		'editor.BlockEdit',
		'petsync/pet-slider/inspector-controls',
		withInspectorControls
	);

	/**
	 * A slider saved before 3.3.0 stores its card gap and corner radius as
	 * cardGap and cardBorderRadius, in pixels. Those are no longer block
	 * attributes, so the editor would drop them and the next save would lose
	 * them. Move each into the standard setting that replaced it (#171) as
	 * the block is read, so the controls show the slider's real values.
	 * Reading a block this way does not mark the post as changed; the front
	 * end honours the old values until it is saved (render.php).
	 *
	 * @param {Object} attributes Attributes as parsed for the current block type.
	 * @param {Object} blockType  Block type being parsed.
	 * @param {string} innerHTML  Saved markup.
	 * @param {Object} saved      Attributes from the block comment, as stored.
	 * @return {Object} Attributes.
	 */
	function adoptLegacyCardStyling( attributes, blockType, innerHTML, saved ) {
		if ( ! blockType || 'petsync/pet-slider' !== blockType.name || ! saved ) {
			return attributes;
		}

		// A number or numeric string, read with absint() as the slider
		// always read them (render.php still does, for unsaved sliders).
		const px = function( value ) {
			const numeric = 'number' === typeof value ||
				( 'string' === typeof value && '' !== value.trim() );
			const number = numeric ? Number( value ) : NaN;
			return Number.isFinite( number )
				? Math.abs( Math.trunc( number ) ) + 'px'
				: null;
		};
		const gap = px( saved.cardGap );
		const radius = px( saved.cardBorderRadius );

		if ( null === gap && null === radius ) {
			return attributes;
		}

		const style = Object.assign( {}, attributes.style );

		if ( null !== gap && undefined === ( style.spacing || {} ).blockGap ) {
			style.spacing = Object.assign( {}, style.spacing, { blockGap: gap } );
		}
		if ( null !== radius && undefined === ( style.border || {} ).radius ) {
			style.border = Object.assign( {}, style.border, { radius: radius } );
		}

		return Object.assign( {}, attributes, { style: style } );
	}

	addFilter(
		'blocks.getBlockAttributes',
		'petsync/pet-slider/legacy-card-styling',
		adoptLegacyCardStyling
	);

} )( window.wp );