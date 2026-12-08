/**
 * Quick Edit's single-choice dropdowns on the Pets list (Petsync_Pet_List).
 *
 * WordPress fills its own Quick Edit fields from the hidden data each row
 * carries, and knows nothing of these. This fills them from the same place,
 * and disables them for a pet a shelter platform manages: the next sync would
 * put back whatever was chosen, and the server refuses it anyway.
 *
 * @param $
 * @package
 * @since 3.1.0
 */

( function ( $ ) {
	const inlineEdit = window.inlineEditPost;

	if ( ! $ || ! inlineEdit ) {
		return;
	}

	// WordPress prints a plugin's boxes after all of its own, which put the
	// status below every free-text box. Move them to the top of the column
	// that holds the other pet categories, once, in the templates Quick Edit
	// and Bulk Edit are copied from. If the markup is not as expected they
	// stay where WordPress put them.
	$( function () {
		$( '#inline-edit, #bulk-edit' ).each( function () {
			const $template = $( this );
			const $fields = $template.find( 'fieldset.petsync-choice-field' );
			const $column = $template
				.find( 'fieldset.inline-edit-col-right' )
				.not( '.petsync-choice-field' )
				.first()
				.find( '.inline-edit-col' )
				.first();

			if ( ! $fields.length || ! $column.length ) {
				return;
			}

			$column.prepend( $fields.find( '.inline-edit-col' ).children() );
			$fields.remove();
		} );
	} );

	const openQuickEdit = inlineEdit.edit;

	inlineEdit.edit = function ( id ) {
		const result = openQuickEdit.apply( this, arguments );
		const postId = parseInt(
			typeof id === 'object' ? this.getId( id ) : id,
			10
		);

		if ( ! postId ) {
			return result;
		}

		const $data = $( '#inline_' + postId );
		const $row = $( '#edit-' + postId );
		const locked = $data.find( '.petsync-locked' ).length > 0;

		$row.find( 'select[data-petsync-choice]' ).each( function () {
			const $select = $( this );
			const taxonomy = $select.attr( 'data-petsync-choice' );
			const current = $data
				.find( '.petsync-choice' )
				.filter( function () {
					return $( this ).attr( 'data-taxonomy' ) === taxonomy;
				} )
				.text();

			$select.val( current ).prop( 'disabled', locked );
			$select
				.closest( '.inline-edit-col' )
				.find( '.petsync-choice-locked' )
				.prop( 'hidden', ! locked );
		} );

		return result;
	};
} )( window.jQuery );
