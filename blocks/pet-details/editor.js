/**
 * Pet Details Block Editor
 *
 * Provides InnerBlocks editing with a default template of bound pet blocks.
 * Users can customize the layout while blocks stay bound to pet data.
 *
 * Since 3.0.0: showGallery/showActions attributes removed — InnerBlocks
 * composition controls which sections appear. Breadcrumb added to templates.
 *
 * @package
 * @since 1.0.0
 */

( function () {
	'use strict';

	const { InnerBlocks, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	const { __ } = wp.i18n;
	const el = wp.element.createElement;

	/**
	 * The blocks a new Pet Details starts with, the same arrangement as
	 * templates/single-vcps_pet.php.
	 */
	const TEMPLATE = [
		// Breadcrumb
		[
			'core/group',
			{
				metadata: { name: 'Breadcrumb' },
				className: 'pet-details__breadcrumb',
				layout: { type: 'flex', flexWrap: 'nowrap' },
			},
			[
				[
					'core/paragraph',
					{
						className: 'pet-details__back-link',
						content:
							'<a href="#pet-archive">← ' +
							__( 'Back to All Pets', 'shelterkit-pets' ) +
							'</a>',
					},
				],
			],
		],

		// Two-column layout
		[
			'core/columns',
			{ className: 'pet-details__columns' },
			[
				// Left column — Gallery + Actions
				[
					'core/column',
					{ width: '50%', className: 'pet-details__gallery-col' },
					[
						[ 'petsync/pet-gallery', {} ],
						[ 'petsync/pet-actions', {} ],
					],
				],

				// Right column — Info
				[
					'core/column',
					{ width: '50%', className: 'pet-details__info-col' },
					[
						// Header
						[
							'core/group',
							{
								metadata: { name: 'Pet Header' },
								className: 'pet-details__header',
								layout: {
									type: 'flex',
									flexWrap: 'wrap',
									justifyContent: 'space-between',
									verticalAlignment: 'center',
								},
							},
							[
								[
									'core/heading',
									{
										level: 1,
										className: 'pet-details__name',
										metadata: {
											bindings: {
												content: {
													source: 'petsync/pet-data',
													args: { key: 'name' },
												},
											},
										},
									},
								],
								[
									'core/paragraph',
									{
										className: 'pet-details__status',
										metadata: {
											bindings: {
												content: {
													source: 'petsync/pet-data',
													args: { key: 'status' },
												},
											},
										},
									},
								],
							],
						],

						// Tagline
						[
							'core/paragraph',
							{
								className: 'pet-details__tagline',
								metadata: {
									bindings: {
										content: {
											source: 'petsync/pet-data',
											args: { key: 'tagline' },
										},
									},
								},
							},
						],

						// About section
						[
							'core/group',
							{
								metadata: { name: 'About Section' },
								className:
									'pet-details__section pet-details__about',
							},
							[
								[
									'core/heading',
									{
										level: 2,
										content: __(
											'About',
											'shelterkit-pets'
										),
									},
								],
								[ 'petsync/pet-attributes', {} ],
							],
						],

						// Compatibility section
						[
							'core/group',
							{
								metadata: { name: 'Compatibility Section' },
								className:
									'pet-details__section pet-details__compat',
							},
							[
								[
									'core/heading',
									{
										level: 2,
										content: __(
											'Good With',
											'shelterkit-pets'
										),
									},
								],
								[ 'petsync/pet-compatibility', {} ],
							],
						],

						// Health section
						[
							'core/group',
							{
								metadata: { name: 'Health Section' },
								className:
									'pet-details__section pet-details__health-section',
							},
							[
								[
									'core/heading',
									{
										level: 2,
										content: __(
											'Health',
											'shelterkit-pets'
										),
									},
								],
								[ 'petsync/pet-health', {} ],
							],
						],
					],
				],
			],
		],

		// Story section
		[
			'core/group',
			{
				metadata: { name: 'Story Section' },
				className: 'pet-details__section pet-details__story',
			},
			[
				[
					'core/heading',
					{
						level: 2,
						metadata: {
							bindings: {
								content: {
									source: 'petsync/pet-data',
									args: { key: 'story_title' },
								},
							},
						},
					},
				],
				[
					'core/paragraph',
					{
						className: 'pet-details__description',
						metadata: {
							bindings: {
								content: {
									source: 'petsync/pet-data',
									args: { key: 'description' },
								},
							},
						},
					},
				],
			],
		],

		// Adoption CTA
		[ 'petsync/pet-adoption-cta', {} ],
	];

	/*
	 * Registered here rather than in assets/js/blocks-editor.js, whose copy was
	 * replaced through a blocks.registerBlockType filter and never ran. Every
	 * other setting, allowedBlocks included, comes from block.json (#167).
	 *
	 * Pet Details has no settings of its own. Its Layout Style (Sidebar or
	 * Stacked) chose a starting template, but WordPress applies a template only
	 * while the block is empty, and the block fills the moment it is inserted,
	 * so Stacked never took effect. It also used the attribute name `layout`,
	 * which WordPress's layout support writes (#174).
	 */
	wp.blocks.registerBlockType( 'petsync/pet-details', {
		edit() {
			// The inner blocks are the article's own children, as render.php
			// prints them, so the block's layout and spacing styles reach them.
			const innerBlocksProps = useInnerBlocksProps(
				useBlockProps( { className: 'pet-details' } ),
				{ template: TEMPLATE, templateLock: false }
			);

			return el( 'article', innerBlocksProps );
		},

		// The inner blocks only; render.php wraps them in the <article> with
		// its interactivity attributes.
		save: () => el( InnerBlocks.Content ),
	} );
} )();
