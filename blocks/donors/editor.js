/**
 * The Donors block in the block editor: a placeholder only. The screen itself
 * is drawn on the live page by view.js, for Auction managers.
 *
 * Plain JavaScript with no build step: it uses the copies of React and the
 * block API that WordPress already loads (see CODING_STANDARDS.md).
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'mhba-auction-tracker/donors', {
		edit: function Edit() {
			return el(
				'div',
				wp.blockEditor.useBlockProps( { className: 'mhba-auction-donors__placeholder' } ),
				el( 'strong', null, __( 'Auction Donors', 'mhba-auction-tracker' ) ),
				el(
					'p',
					null,
					__( 'The Donors list and form show here on the published page, for Auction managers.', 'mhba-auction-tracker' )
				)
			);
		},
		// Drawn on the server (MHBA_Auction_Donors_Block::render), so nothing is saved.
		save: function () {
			return null;
		},
	} );
} )( window.wp );
