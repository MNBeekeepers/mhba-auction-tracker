/**
 * What more than one of the catalogue page's scripts shows the same way.
 * It loads before them and puts it on window.mhbaAuction.
 *
 * Plain JavaScript with no build step (see CODING_STANDARDS.md).
 */
( function ( wp ) {
	const { __ } = wp.i18n;

	const money = new Intl.NumberFormat( 'en-US', { style: 'currency', currency: 'USD' } );

	const STATUS_LABELS = {
		pledged: __( 'Pledged', 'mhba-auction-tracker' ),
		received: __( 'Received', 'mhba-auction-tracker' ),
	};

	window.mhbaAuction = Object.assign( window.mhbaAuction || {}, { money, STATUS_LABELS } );
} )( window.wp );
