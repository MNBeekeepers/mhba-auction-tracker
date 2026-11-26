/**
 * The catalogue page, for Auction managers: which Event it's showing, the
 * Events panel (add one, choose the Current Event), and the Items list.
 *
 * Plain JavaScript with no build step (see CODING_STANDARDS.md): React comes
 * from the copy WordPress loads (wp.element), and every request goes through
 * wp.apiFetch, which adds the REST nonce. The server decides who gets this
 * script at all (MHBA_Auction_Catalogue_Block::render); the REST API checks
 * the capability again on every request.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, useMemo } = wp.element;
	const __ = wp.i18n.__;
	const sprintf = wp.i18n.sprintf;

	const ITEMS_ROUTE = '/wp/v2/mhba_auction_item';
	const EVENTS_ROUTE = '/wp/v2/mhba_auction_event';
	const CURRENT_EVENT_ROUTE = '/mhba-auction/v1/current-event';
	const FIELDS = [ 'id', 'title', 'meta', 'mhba_auction_donor_name', 'mhba_auction_package_label' ];
	const PER_PAGE = 100; // The most the REST API returns at once.
	// Every Item that isn't in the Trash: REST lists only published ones unless asked.
	const STATUSES = 'publish,draft,pending,private';

	const STATUS_LABELS = {
		pledged: __( 'Pledged', 'mhba-auction-tracker' ),
		received: __( 'Received', 'mhba-auction-tracker' ),
	};

	const money = new Intl.NumberFormat( 'en-US', { style: 'currency', currency: 'USD' } );

	/**
	 * Every Item in the Event, 100 per request.
	 *
	 * @param {number} eventId The Event's term ID.
	 * @return {Promise<Object[]>} The Items, by Item number.
	 */
	async function fetchItems( eventId ) {
		const items = [];
		let page = 1;
		let pages = 1;
		do {
			const response = await wp.apiFetch( {
				path: wp.url.addQueryArgs( ITEMS_ROUTE, {
					mhba_auction_event: eventId,
					context: 'edit',
					status: STATUSES,
					per_page: PER_PAGE,
					page,
					_fields: FIELDS.join( ',' ),
				} ),
				parse: false,
			} );
			pages = Number( response.headers.get( 'X-WP-TotalPages' ) ) || 1;
			items.push( ...( await response.json() ).map( toRow ) );
			page++;
		} while ( page <= pages );
		return items.sort( ( a, b ) => a.number - b.number );
	}

	/**
	 * One REST Item as the list shows it.
	 *
	 * @param {Object} item The Item as the REST API returns it.
	 */
	function toRow( item ) {
		const meta = item.meta || {};
		return {
			id: item.id,
			number: Number( meta.mhba_auction_item_number ) || 0,
			title: ( item.title && item.title.raw ) || '',
			donor: item.mhba_auction_donor_name || '',
			value: Number( meta.mhba_auction_estimated_value ) || 0,
			quantity: Number( meta.mhba_auction_quantity ) || 1,
			status: meta.mhba_auction_status || 'pledged',
			packageLabel: item.mhba_auction_package_label || '',
		};
	}

	/**
	 * Whether a row matches the search: its title, Donor, Item number
	 * (12 or #12) or Package number (P3).
	 *
	 * @param {Object} row   A row of the list.
	 * @param {string} query What was typed, lower case and trimmed.
	 */
	function matches( row, query ) {
		if ( ! query ) {
			return true;
		}
		const number = String( row.number );
		return (
			row.title.toLowerCase().includes( query ) ||
			row.donor.toLowerCase().includes( query ) ||
			query === number ||
			query === '#' + number ||
			( row.packageLabel !== '' && query === row.packageLabel.toLowerCase() )
		);
	}

	function Row( { row } ) {
		return el(
			'li',
			{ className: 'mhba-auction-catalogue__item' },
			el( 'span', { className: 'mhba-auction-catalogue__number' }, row.number ? '#' + row.number : '–' ),
			el( 'span', { className: 'mhba-auction-catalogue__title' }, row.title ),
			el( 'span', { className: 'mhba-auction-catalogue__value' }, money.format( row.value ) ),
			el(
				'span',
				{ className: 'mhba-auction-catalogue__sub' },
				el(
					'span',
					null,
					row.donor,
					row.quantity > 1 ? ' · ' + sprintf( /* translators: %d: how many. */ __( 'qty %d', 'mhba-auction-tracker' ), row.quantity ) : ''
				),
				el(
					'span',
					{ className: 'mhba-auction-catalogue__status is-' + row.status },
					STATUS_LABELS[ row.status ] || row.status
				),
				row.packageLabel && el( 'span', { className: 'mhba-auction-catalogue__package' }, row.packageLabel )
			)
		);
	}

	/**
	 * Every Event, newest first. One request: there is one Event a year.
	 *
	 * @return {Promise<Object[]>} The Events as { id, name }.
	 */
	async function fetchEvents() {
		const events = await wp.apiFetch( {
			path: wp.url.addQueryArgs( EVENTS_ROUTE, {
				per_page: PER_PAGE,
				// Names needn't start with the year, so newest-created comes first.
				orderby: 'id',
				order: 'desc',
				hide_empty: false,
				_fields: 'id,name',
			} ),
		} );
		// Core sends term names HTML-escaped ("&amp;"); React escapes them again.
		return events.map( ( e ) => ( { id: e.id, name: wp.htmlEntities.decodeEntities( e.name ) } ) );
	}

	/**
	 * The Events: which is current, a button to make another current, and a
	 * box to add one.
	 *
	 * @param {Object}   props
	 * @param {Object}   props.current  The Current Event, { id, name }; id 0 if none.
	 * @param {Function} props.onChange Called with the new Current Event.
	 */
	function EventsPanel( { current, onChange } ) {
		const [ events, setEvents ] = useState( null );
		const [ newName, setNewName ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( '' );

		useEffect( () => {
			fetchEvents().then( setEvents, showError );
		}, [] );

		function showError( e ) {
			setError( ( e && e.message ) || __( 'Something went wrong. Please try again.', 'mhba-auction-tracker' ) );
		}

		/**
		 * Runs a change, then reloads the Events and the Current Event.
		 *
		 * @param {Function} change Returns a promise.
		 */
		function reloadAfter( change ) {
			setBusy( true );
			setError( '' );
			return change()
				.then( () => Promise.all( [ fetchEvents(), wp.apiFetch( { path: CURRENT_EVENT_ROUTE } ) ] ) )
				.then( ( [ list, now ] ) => {
					setEvents( list );
					onChange( now );
				} )
				.catch( showError )
				.finally( () => setBusy( false ) );
		}

		function makeCurrent( id ) {
			reloadAfter( () => wp.apiFetch( { path: CURRENT_EVENT_ROUTE, method: 'POST', data: { id } } ) );
		}

		function addEvent( e ) {
			e.preventDefault();
			const name = newName.trim();
			if ( ! name ) {
				return;
			}
			reloadAfter( () => wp.apiFetch( { path: EVENTS_ROUTE, method: 'POST', data: { name } } ).then( () => setNewName( '' ) ) );
		}

		return el(
			'section',
			{ className: 'mhba-auction-catalogue__events', 'aria-label': __( 'Events', 'mhba-auction-tracker' ) },
			el( 'h2', { className: 'mhba-auction-catalogue__events-title' }, __( 'Events', 'mhba-auction-tracker' ) ),
			! events
				? el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'Loading the Events…', 'mhba-auction-tracker' ) )
				: el(
					'ul',
					{ className: 'mhba-auction-catalogue__event-list' },
					events.map( ( event ) =>
						el(
							'li',
							{ key: event.id, className: 'mhba-auction-catalogue__event-row' },
							el( 'span', { className: 'mhba-auction-catalogue__event-name' }, event.name ),
							event.id === current.id
								? el( 'span', { className: 'mhba-auction-catalogue__current' }, __( 'Current', 'mhba-auction-tracker' ) )
								: el(
									'button',
									{ type: 'button', disabled: busy, onClick: () => makeCurrent( event.id ) },
									__( 'Make current', 'mhba-auction-tracker' )
								)
						)
					)
				),
			// Just above the Add Event box, where the eye is after clicking; a
			// long list would push an error at the top of the panel out of view.
			error && el( 'p', { className: 'mhba-auction-catalogue__error', role: 'alert' }, error ),
			el(
				'form',
				{ className: 'mhba-auction-catalogue__add-event', onSubmit: addEvent },
				el( 'input', {
					type: 'text',
					value: newName,
					onChange: ( e ) => setNewName( e.target.value ),
					placeholder: __( 'New Event, e.g. 2028 Banquet', 'mhba-auction-tracker' ),
					'aria-label': __( 'New Event name', 'mhba-auction-tracker' ),
				} ),
				el( 'button', { type: 'submit', disabled: busy || ! newName.trim() }, __( 'Add Event', 'mhba-auction-tracker' ) )
			)
		);
	}

	/**
	 * The whole screen: which Event is showing, the Events panel, and that
	 * Event's Items.
	 *
	 * @param {Object} props
	 * @param {Object} props.initial The Current Event when the page loaded, { id, name }.
	 */
	function Screen( { initial } ) {
		const [ event, setEvent ] = useState( initial );
		// With no Current Event there is nothing else to do, so the panel starts open.
		const [ panelOpen, setPanelOpen ] = useState( ! initial.id );

		return el(
			'div',
			{ className: 'mhba-auction-catalogue__screen' },
			el(
				'div',
				{ className: 'mhba-auction-catalogue__bar' },
				el(
					'p',
					{ className: 'mhba-auction-catalogue__event' },
					event.id
						? sprintf( /* translators: %s: the Current Event's name. */ __( 'Showing: %s', 'mhba-auction-tracker' ), event.name )
						: __( 'There is no Current Event yet.', 'mhba-auction-tracker' )
				),
				el(
					'button',
					{ type: 'button', className: 'mhba-auction-catalogue__change', 'aria-expanded': panelOpen, onClick: () => setPanelOpen( ! panelOpen ) },
					panelOpen ? __( 'Close Events', 'mhba-auction-tracker' ) : __( 'Change Event', 'mhba-auction-tracker' )
				)
			),
			panelOpen && el( EventsPanel, { current: event, onChange: setEvent } ),
			event.id
				? el( Catalogue, { key: event.id, eventId: event.id } )
				: el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'Add an Event to start cataloguing.', 'mhba-auction-tracker' ) )
		);
	}

	function Catalogue( { eventId } ) {
		const [ rows, setRows ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ query, setQuery ] = useState( '' );
		const [ filter, setFilter ] = useState( 'all' );

		useEffect( () => {
			fetchItems( eventId ).then( setRows, ( e ) =>
				setError( ( e && e.message ) || __( 'The Items could not be loaded.', 'mhba-auction-tracker' ) )
			);
		}, [ eventId ] );

		const counts = useMemo( () => {
			const all = rows || [];
			const byStatus = { all: all.length };
			Object.keys( STATUS_LABELS ).forEach( ( status ) => {
				byStatus[ status ] = all.filter( ( r ) => r.status === status ).length;
			} );
			return byStatus;
		}, [ rows ] );

		if ( error ) {
			return el( 'p', { className: 'mhba-auction-catalogue__message', role: 'alert' }, error );
		}
		if ( ! rows ) {
			return el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'Loading the Items…', 'mhba-auction-tracker' ) );
		}

		const q = query.trim().toLowerCase();
		const shown = rows.filter( ( r ) => ( filter === 'all' || r.status === filter ) && matches( r, q ) );
		const chips = [ [ 'all', __( 'All', 'mhba-auction-tracker' ) ], ...Object.entries( STATUS_LABELS ) ];

		let empty = null;
		if ( ! rows.length ) {
			empty = __( 'No Items in this Event yet.', 'mhba-auction-tracker' );
		} else if ( ! shown.length ) {
			empty = __( 'No Items match.', 'mhba-auction-tracker' );
		}

		return el(
			'div',
			{ className: 'mhba-auction-catalogue__layout' },
			el(
				'div',
				{ className: 'mhba-auction-catalogue__list-side' },
				el( 'input', {
					className: 'mhba-auction-catalogue__search',
					type: 'search',
					value: query,
					onChange: ( e ) => setQuery( e.target.value ),
					placeholder: __( 'Search Items, Donors, #number or P-number', 'mhba-auction-tracker' ),
					'aria-label': __( 'Search Items', 'mhba-auction-tracker' ),
				} ),
				el(
					'div',
					{ className: 'mhba-auction-catalogue__chips', role: 'group', 'aria-label': __( 'Show', 'mhba-auction-tracker' ) },
					chips.map( ( [ key, label ] ) =>
						el(
							'button',
							{ key, type: 'button', 'aria-pressed': filter === key, onClick: () => setFilter( key ) },
							label,
							' ',
							el( 'span', { className: 'mhba-auction-catalogue__count' }, counts[ key ] )
						)
					)
				),
				empty
					? el( 'p', { className: 'mhba-auction-catalogue__message' }, empty )
					: el(
						'ul',
						{ className: 'mhba-auction-catalogue__items' },
						shown.map( ( row ) => el( Row, { key: row.id, row } ) )
					)
			),
			// The Item form goes here on a laptop (next ticket).
			el(
				'div',
				{ className: 'mhba-auction-catalogue__detail' },
				el( 'p', null, __( 'Item details will show here.', 'mhba-auction-tracker' ) )
			)
		);
	}

	document.querySelectorAll( '.wp-block-mhba-auction-tracker-catalogue[data-event-id]' ).forEach( ( root ) => {
		wp.element.createRoot( root ).render(
			el( Screen, { initial: { id: Number( root.dataset.eventId ), name: root.dataset.eventName || '' } } )
		);
	} );
} )( window.wp );
