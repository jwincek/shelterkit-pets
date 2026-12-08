/**
 * Single-choice taxonomies in the block editor (Petsync\Core\Term_Choice).
 *
 * The editor's own panel for a non-hierarchical taxonomy is a free-text token
 * field, where a typo becomes a new term and a pet can collect several. For a
 * pet's status or species that is never wanted, so these get a dropdown of the
 * terms that exist instead. Where the config allows it, someone who may create
 * terms also gets a deliberate Add new.
 *
 * Uses wp.* globals instead of imports, so there is no build step.
 *
 * @param wp
 * @package
 * @since 3.1.0
 */

( function ( wp ) {
	const config = window.shelterPetsTermChoice;

	if ( ! config || ! config.taxonomies ) {
		return;
	}

	const { addFilter } = wp.hooks;
	const { createElement: el, useState } = wp.element;
	const { SelectControl, TextControl, Button, Flex, FlexItem, Notice } =
		wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { __, sprintf } = wp.i18n;
	const { decodeEntities } = wp.htmlEntities;

	const TERM_QUERY = {
		per_page: -1,
		orderby: 'name',
		order: 'asc',
		_fields: 'id,name',
		context: 'view',
	};

	/**
	 * A dropdown of a taxonomy's terms, in place of the editor's token field.
	 *
	 * @param {Object} props      Props from the editor's taxonomy panel.
	 * @param {string} props.slug Taxonomy slug.
	 * @return {Object|null} Element.
	 */
	function TermChoice( { slug } ) {
		const choice = config.taxonomies[ slug ];
		const [ adding, setAdding ] = useState( false );
		const [ name, setName ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const [ created, setCreated ] = useState( [] );

		const { taxonomy, terms, value, canAssign, canCreate } = useSelect(
			( select ) => {
				const tax = select( 'core' ).getTaxonomy( slug );
				const post = select( 'core/editor' ).getCurrentPost();
				const links = ( post && post._links ) || {};

				return {
					taxonomy: tax,
					terms: select( 'core' ).getEntityRecords(
						'taxonomy',
						slug,
						TERM_QUERY
					),
					value: tax
						? select( 'core/editor' ).getEditedPostAttribute(
								tax.rest_base
						  ) || []
						: [],
					canAssign: !! (
						tax && links[ 'wp:action-assign-' + tax.rest_base ]
					),
					canCreate: !! (
						tax && links[ 'wp:action-create-' + tax.rest_base ]
					),
				};
			},
			[ slug ]
		);

		const { editPost } = useDispatch( 'core/editor' );
		const { saveEntityRecord } = useDispatch( 'core' );

		// The editor's own selector shows nothing to someone who may not
		// assign terms; neither does this.
		if ( ! taxonomy || ! canAssign ) {
			return null;
		}

		// A term added here may not be in the fetched list yet.
		const all = ( terms || [] ).concat(
			created.filter(
				( term ) => ! ( terms || [] ).some( ( t ) => t.id === term.id )
			)
		);

		const choose = ( id ) =>
			editPost( { [ taxonomy.rest_base ]: id ? [ id ] : [] } );

		const options = [];
		if ( ! value.length ) {
			options.push( {
				value: '',
				label:
					choice.required && choice.defaultName
						? sprintf(
								/* translators: %s: the term a pet gets when none is chosen, e.g. Available. */
								__( '%s (default)', 'shelterkit-pets' ),
								decodeEntities( choice.defaultName )
						  )
						: __( '— None —', 'shelterkit-pets' ),
			} );
		} else if ( ! choice.required ) {
			options.push( {
				value: '',
				label: __( '— None —', 'shelterkit-pets' ),
			} );
		}
		all.forEach( ( term ) =>
			options.push( {
				value: String( term.id ),
				label: decodeEntities( term.name ),
			} )
		);

		const add = () => {
			const wanted = name.trim();
			if ( ! wanted ) {
				return;
			}

			// An existing term by another capitalisation is the same term.
			const existing = all.find(
				( term ) =>
					decodeEntities( term.name ).toLowerCase() ===
					wanted.toLowerCase()
			);
			if ( existing ) {
				choose( existing.id );
				setAdding( false );
				setName( '' );
				return;
			}

			setError( '' );
			saveEntityRecord(
				'taxonomy',
				slug,
				{ name: wanted },
				{ throwOnError: true }
			)
				.then( ( term ) => {
					setCreated( created.concat( [ term ] ) );
					choose( term.id );
					setAdding( false );
					setName( '' );
				} )
				.catch( ( e ) =>
					setError(
						( e && e.message ) ||
							__(
								'The term could not be added.',
								'shelterkit-pets'
							)
					)
				);
		};

		const children = [
			el( SelectControl, {
				key: 'select',
				label: decodeEntities( taxonomy.labels.singular_name ),
				hideLabelFromVision: true,
				value: value.length ? String( value[ 0 ] ) : '',
				options,
				disabled: config.locked || terms === null,
				help: config.locked
					? __(
							'Set by the shelter platform this pet was imported from.',
							'shelterkit-pets'
					  )
					: undefined,
				onChange: ( next ) => choose( parseInt( next, 10 ) || 0 ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
		];

		if ( choice.addNew && canCreate && ! config.locked ) {
			if ( ! adding ) {
				children.push(
					el(
						Button,
						{
							key: 'open',
							variant: 'link',
							onClick: () => setAdding( true ),
						},
						decodeEntities( taxonomy.labels.add_new_item )
					)
				);
			} else {
				children.push(
					el( TextControl, {
						key: 'name',
						label: decodeEntities( taxonomy.labels.new_item_name ),
						value: name,
						onChange: setName,
						onKeyDown: ( event ) => {
							if ( 'Enter' === event.key ) {
								event.preventDefault();
								add();
							}
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el(
						Flex,
						{ key: 'buttons', justify: 'flex-start' },
						el(
							FlexItem,
							null,
							el(
								Button,
								{ variant: 'secondary', onClick: add },
								__( 'Add', 'shelterkit-pets' )
							)
						),
						el(
							FlexItem,
							null,
							el(
								Button,
								{
									variant: 'tertiary',
									onClick: () => {
										setAdding( false );
										setName( '' );
										setError( '' );
									},
								},
								__( 'Cancel', 'shelterkit-pets' )
							)
						)
					)
				);
			}
		}

		if ( error ) {
			children.push(
				el(
					Notice,
					{ key: 'error', status: 'error', isDismissible: false },
					error
				)
			);
		}

		return el(
			'div',
			{ className: 'shelterkit-pets-term-choice' },
			children
		);
	}

	addFilter(
		'editor.PostTaxonomyType',
		'shelterkit-pets/term-choice',
		( OriginalComponent ) => ( props ) =>
			config.taxonomies[ props.slug ]
				? el( TermChoice, props )
				: el( OriginalComponent, props )
	);
} )( window.wp );
