/**
 * The Auction home block in the block editor: a placeholder only. The links
 * are drawn on the live page by PHP, for the user's role.
 *
 * Plain JavaScript with no build step: it uses the copies of React and the
 * block API that WordPress already loads (see CODING_STANDARDS.md).
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'mhba-auction-tracker/home', {
		edit: function Edit() {
			return el(
				'div',
				wp.blockEditor.useBlockProps( { className: 'mhba-auction-home__placeholder' } ),
				el( 'strong', null, __( 'Auction home', 'mhba-auction-tracker' ) ),
				el(
					'p',
					null,
					__( 'Links to the Auction pages show here on the published page, for Auction managers and Auction volunteers.', 'mhba-auction-tracker' )
				)
			);
		},
		// Drawn on the server (MHBA_Auction_Home_Block::render), so nothing is saved.
		save: function () {
			return null;
		},
	} );
} )( window.wp );
