/**
 * Typography → Size reaching the text inside the pet blocks (#169).
 *
 * The blocks' font sizes are multiples of --petsync-base-size, which
 * tokens.css switches to the chosen size on a wrapper with the class
 * petsync-sized. On the page the server adds that class
 * (Petsync_Blocks::apply_size_support()). Here it goes on the block's editor
 * wrapper too, so the text inside Pet Details, whose inner blocks the editor
 * draws itself, follows the size while editing.
 *
 * Uses wp.element.createElement, no build step.
 * @param wp
 */

( function ( wp ) {
	const { createElement: el } = wp.element;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { hasBlockSupport } = wp.blocks;

	const SIZED_CLASS = 'petsync-sized';

	/**
	 * Whether the block has a Size chosen: a theme size or a custom one.
	 *
	 * @param {Object} attributes Block attributes.
	 * @return {boolean} True when a size is set.
	 */
	function hasChosenSize( attributes ) {
		const custom = attributes.style?.typography?.fontSize;
		return (
			!! attributes.fontSize || ( custom !== undefined && custom !== '' )
		);
	}

	addFilter(
		'editor.BlockListBlock',
		'petsync/size-class',
		createHigherOrderComponent( function ( BlockListBlock ) {
			return function ( props ) {
				if (
					! props.name ||
					! props.name.startsWith( 'petsync/' ) ||
					! hasBlockSupport( props.name, 'typography.fontSize' ) ||
					! hasChosenSize( props.attributes || {} )
				) {
					return el( BlockListBlock, props );
				}
				const className = [ props.className, SIZED_CLASS ]
					.filter( Boolean )
					.join( ' ' );
				return el(
					BlockListBlock,
					Object.assign( {}, props, { className } )
				);
			};
		}, 'withPetsyncSizeClass' )
	);
} )( window.wp );
