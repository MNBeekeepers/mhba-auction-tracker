/**
 * The Donors page, for Auction managers: a searchable list of Donors, each
 * with its Item count in the Current Event, and a form to edit one or add a
 * new one. On a phone the form replaces the list; from 800 px they sit side
 * by side. The open Donor is in the URL (?donor=12, ?donor=new), so the back
 * button closes the form.
 *
 * Plain JavaScript with no build step (see CODING_STANDARDS.md): React comes
 * from the copy WordPress loads (wp.element), and every request goes through
 * wp.apiFetch, which adds the REST nonce. The server decides who gets this
 * script at all (MHBA_Auction_Donors_Block::render); the REST API checks the
 * capability and the Donor rules again on every request.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, useRef } = wp.element;
	const __ = wp.i18n.__;
	const _n = wp.i18n._n;
	const sprintf = wp.i18n.sprintf;

	const DONORS_ROUTE = '/wp/v2/mhba_auction_donor';
	const COUNT_FIELD = 'mhba_auction_current_event_items';
	const PER_PAGE = 100; // The most the REST API returns at once.
	// Every Donor that isn't in the Trash: REST lists only published ones unless asked.
	const STATUSES = 'publish,draft,pending,private';
	const NEW = 'new';

	// The form's fields: the name (the post title), then the contact details
	// (post meta, keyed as MHBA_Auction_Donors::fields() keys them).
	const FIELDS = [
		{ key: 'title', label: __( 'Name', 'mhba-auction-tracker' ), type: 'text' },
		{ key: 'mhba_auction_organisation', label: __( 'Organisation', 'mhba-auction-tracker' ), type: 'text' },
		{ key: 'mhba_auction_contact_person', label: __( 'Contact person', 'mhba-auction-tracker' ), type: 'text' },
		{ key: 'mhba_auction_email', label: __( 'Email', 'mhba-auction-tracker' ), type: 'email' },
		{ key: 'mhba_auction_phone', label: __( 'Phone', 'mhba-auction-tracker' ), type: 'tel' },
		{ key: 'mhba_auction_address', label: __( 'Address', 'mhba-auction-tracker' ), type: 'textarea' },
		{ key: 'mhba_auction_notes', label: __( 'Notes', 'mhba-auction-tracker' ), type: 'textarea' },
	];
	const META_KEYS = FIELDS.filter( ( f ) => f.key !== 'title' ).map( ( f ) => f.key );

	const NO_PROBLEMS = { fields: {}, form: '' };

	const EMPTY = FIELDS.reduce( ( values, f ) => ( { ...values, [ f.key ]: '' } ), {} );

	/**
	 * One REST Donor as the screen holds it: the form's values plus its ID and
	 * Item count.
	 *
	 * @param {Object} donor The Donor as the REST API returns it (context edit).
	 */
	function toRow( donor ) {
		const meta = donor.meta || {};
		const row = { id: donor.id, items: Number( donor[ COUNT_FIELD ] ) || 0, title: ( donor.title && donor.title.raw ) || '' };
		META_KEYS.forEach( ( key ) => {
			row[ key ] = meta[ key ] || '';
		} );
		return row;
	}

	/**
	 * Every Donor, 100 per request, by name.
	 *
	 * @return {Promise<Object[]>} The Donors as rows.
	 */
	async function fetchDonors() {
		const donors = [];
		let page = 1;
		let pages = 1;
		do {
			const response = await wp.apiFetch( {
				path: wp.url.addQueryArgs( DONORS_ROUTE, {
					context: 'edit',
					status: STATUSES,
					orderby: 'title',
					order: 'asc',
					per_page: PER_PAGE,
					page,
					_fields: [ 'id', 'title', 'meta', COUNT_FIELD ].join( ',' ),
				} ),
				parse: false,
			} );
			pages = Number( response.headers.get( 'X-WP-TotalPages' ) ) || 1;
			donors.push( ...( await response.json() ).map( toRow ) );
			page++;
		} while ( page <= pages );
		return donors;
	}

	/**
	 * Whether a Donor matches the search: every word typed is in its name,
	 * organisation, Contact person or email (as the REST search matches).
	 *
	 * @param {Object} row   A Donor.
	 * @param {string} query What was typed, lower case and trimmed.
	 */
	function matches( row, query ) {
		const haystack = [ row.title, row.mhba_auction_organisation, row.mhba_auction_contact_person, row.mhba_auction_email ]
			.join( ' ' )
			.toLowerCase();
		return query.split( /\s+/ ).every( ( word ) => haystack.includes( word ) );
	}

	/**
	 * The open Donor from the URL: an ID, 'new', or null for none.
	 */
	function selectedFromUrl() {
		const value = new URLSearchParams( window.location.search ).get( 'donor' );
		if ( value === NEW ) {
			return NEW;
		}
		return Number( value ) > 0 ? Number( value ) : null;
	}

	/**
	 * Whether this history entry's form was opened from the list, so closing
	 * it can step back rather than add an entry.
	 */
	function openedFromList() {
		return Boolean( window.history.state && window.history.state.fromList );
	}

	/**
	 * Puts the open Donor in the URL, so the back button and bookmarks work.
	 *
	 * @param {number|string|null} selected An ID, 'new', or null.
	 * @param {boolean}            replace  Replace this history entry rather than add one.
	 * @param {boolean}            fromList The form was opened from the list (see openedFromList).
	 */
	function selectInUrl( selected, replace, fromList ) {
		const url = new URL( window.location.href );
		if ( selected === null ) {
			url.searchParams.delete( 'donor' );
		} else {
			url.searchParams.set( 'donor', String( selected ) );
		}
		window.history[ replace ? 'replaceState' : 'pushState' ]( { donor: selected, fromList }, '', url );
	}

	/**
	 * A REST error as messages by field, plus one for the form as a whole.
	 * Field rules name their field in data.params (e.g. the Donor email rule).
	 *
	 * @param {Object} error The error wp.apiFetch rejected with.
	 * @return {{fields: Object, form: string}} Messages.
	 */
	function toProblems( error ) {
		const params = ( error && error.data && error.data.params ) || {};
		const fields = {};
		Object.keys( params ).forEach( ( key ) => {
			if ( FIELDS.some( ( f ) => f.key === key ) ) {
				fields[ key ] = params[ key ];
			}
		} );
		const form = Object.keys( fields ).length
			? ''
			: ( error && error.message ) || __( 'The Donor could not be saved. Please try again.', 'mhba-auction-tracker' );
		return { fields, form };
	}

	function Row( { row, open, onOpen } ) {
		const details = [ row.mhba_auction_organisation, row.mhba_auction_contact_person, row.mhba_auction_email ].filter( Boolean ).join( ' · ' );
		return el(
			'li',
			null,
			el(
				'button',
				{ type: 'button', className: 'mhba-auction-donors__donor', 'aria-current': open ? 'true' : undefined, onClick: onOpen },
				el( 'span', { className: 'mhba-auction-donors__name' }, row.title || __( '(no name)', 'mhba-auction-tracker' ) ),
				el(
					'span',
					{ className: 'mhba-auction-donors__items' + ( row.items ? ' has-items' : '' ) },
					sprintf( /* translators: %d: how many Items. */ _n( '%d Item', '%d Items', row.items, 'mhba-auction-tracker' ), row.items )
				),
				details && el( 'span', { className: 'mhba-auction-donors__details' }, details )
			)
		);
	}

	/**
	 * The form for one Donor, or for a new one.
	 *
	 * @param {Object}   props
	 * @param {Object}   props.donor   The Donor's row, or null for a new Donor.
	 * @param {Function} props.onSaved Called with the saved Donor's row.
	 * @param {Function} props.onClose Called to go back to the list.
	 */
	function DonorForm( { donor, onSaved, onClose } ) {
		const [ values, setValues ] = useState( donor || EMPTY );
		const [ problems, setProblems ] = useState( NO_PROBLEMS );
		const [ busy, setBusy ] = useState( false );
		const [ saved, setSaved ] = useState( false );

		function changeField( key, value ) {
			setValues( { ...values, [ key ]: value } );
			setSaved( false );
		}

		function save( e ) {
			e.preventDefault();
			if ( ! values.title.trim() ) {
				setProblems( { fields: { title: __( 'Please give the Donor a name.', 'mhba-auction-tracker' ) }, form: '' } );
				return;
			}
			setBusy( true );
			setProblems( NO_PROBLEMS );
			const data = { title: values.title, meta: {} };
			META_KEYS.forEach( ( key ) => {
				data.meta[ key ] = values[ key ];
			} );
			if ( ! donor ) {
				data.status = 'publish';
			}
			wp.apiFetch( {
				path: wp.url.addQueryArgs( donor ? DONORS_ROUTE + '/' + donor.id : DONORS_ROUTE, { context: 'edit' } ),
				method: 'POST',
				data,
			} )
				.then( ( response ) => {
					const row = toRow( response );
					setValues( row );
					setSaved( true );
					onSaved( row );
				} )
				.catch( ( error ) => setProblems( toProblems( error ) ) )
				.finally( () => setBusy( false ) );
		}

		function field( f ) {
			const id = 'mhba-auction-donors-' + f.key;
			const problem = problems.fields[ f.key ];
			const props = {
				id,
				value: values[ f.key ],
				onChange: ( e ) => changeField( f.key, e.target.value ),
				'aria-invalid': problem ? 'true' : undefined,
				'aria-describedby': problem ? id + '-problem' : undefined,
			};
			return el(
				'div',
				{ key: f.key, className: 'mhba-auction-donors__field' + ( problem ? ' has-problem' : '' ) },
				el( 'label', { htmlFor: id }, f.label ),
				f.type === 'textarea' ? el( 'textarea', { ...props, rows: 3 } ) : el( 'input', { ...props, type: f.type } ),
				problem && el( 'p', { id: id + '-problem', className: 'mhba-auction-donors__problem', role: 'alert' }, problem )
			);
		}

		return el(
			'form',
			// noValidate: the Donor rules (e.g. email format) are checked by the REST API, and
			// their messages show beside the field.
			{ className: 'mhba-auction-donors__form', onSubmit: save, noValidate: true },
			el(
				'div',
				{ className: 'mhba-auction-donors__form-head' },
				el( 'button', { type: 'button', className: 'mhba-auction-donors__back', onClick: onClose }, __( '← Donors', 'mhba-auction-tracker' ) ),
				el(
					'h2',
					{ className: 'mhba-auction-donors__form-title' },
					donor ? __( 'Edit Donor', 'mhba-auction-tracker' ) : __( 'New Donor', 'mhba-auction-tracker' )
				)
			),
			donor &&
				el(
					'p',
					{ className: 'mhba-auction-donors__form-items' },
					sprintf(
						/* translators: %d: how many Items. */
						_n( '%d Item in the Current Event', '%d Items in the Current Event', donor.items, 'mhba-auction-tracker' ),
						donor.items
					)
				),
			FIELDS.map( field ),
			// Just above Save, where the eye is after tapping it.
			problems.form && el( 'p', { className: 'mhba-auction-donors__problem', role: 'alert' }, problems.form ),
			saved && el( 'p', { className: 'mhba-auction-donors__saved', role: 'status' }, __( 'Saved.', 'mhba-auction-tracker' ) ),
			el(
				'button',
				{ type: 'submit', className: 'mhba-auction-donors__save', disabled: busy },
				busy ? __( 'Saving…', 'mhba-auction-tracker' ) : __( 'Save Donor', 'mhba-auction-tracker' )
			)
		);
	}

	/**
	 * The whole screen: search, the list, "+ Add Donor", and the open form.
	 *
	 * @param {Object} props
	 * @param {string} props.showing Which Event the Item counts are for.
	 */
	function Screen( { showing } ) {
		const [ rows, setRows ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ query, setQuery ] = useState( '' );
		const [ selected, setSelected ] = useState( selectedFromUrl );
		// A fresh form each time one is opened, but not when a new Donor gets its ID.
		const [ formKey, setFormKey ] = useState( 0 );
		// Set when ?donor= named a Donor that isn't in the list (deleted, or a bad link).
		const [ notFound, setNotFound ] = useState( false );
		// The form on screen now, so a save that lands late can tell whether its form is still open.
		const formOnScreen = useRef( formKey );
		formOnScreen.current = formKey;

		useEffect( () => {
			fetchDonors().then( setRows, ( e ) =>
				setError( ( e && e.message ) || __( 'The Donors could not be loaded.', 'mhba-auction-tracker' ) )
			);
			const onPop = () => {
				setSelected( selectedFromUrl() );
				setNotFound( false );
				setFormKey( ( k ) => k + 1 );
			};
			window.addEventListener( 'popstate', onPop );
			return () => window.removeEventListener( 'popstate', onPop );
		}, [] );

		useEffect( () => {
			if ( rows && typeof selected === 'number' && ! rows.some( ( r ) => r.id === selected ) ) {
				setSelected( null );
				selectInUrl( null, true, false );
				setNotFound( true );
			}
		}, [ rows, selected ] );

		function openDonor( next ) {
			setSelected( next );
			setFormKey( formKey + 1 );
			setNotFound( false );
			selectInUrl( next, false, selected === null );
			// On a phone the form replaces the list, so start it at the top.
			if ( next !== null && window.matchMedia( '(max-width: 799px)' ).matches ) {
				window.scrollTo( 0, 0 );
			}
		}

		/**
		 * Back to the list. Opened from the list, that's one step back in the
		 * history, so the browser's back button doesn't reopen the form;
		 * opened from a link, the list replaces the form's history entry.
		 */
		function close() {
			if ( openedFromList() ) {
				window.history.back(); // popstate sets the selection.
				return;
			}
			setSelected( null );
			setNotFound( false );
			selectInUrl( null, true, false );
		}

		/**
		 * A save came back. It may land after the user has moved on (Back,
		 * another Donor, or another "+ Add Donor" form), so only if the form
		 * that saved is still the one on screen, and still a new Donor, does it
		 * become an edit of the saved Donor.
		 *
		 * @param {Object} row      The saved Donor.
		 * @param {number} fromForm The formKey of the form that saved it.
		 */
		function saved( row, fromForm ) {
			setRows( ( current ) =>
				[ ...current.filter( ( r ) => r.id !== row.id ), row ].sort( ( a, b ) => a.title.localeCompare( b.title ) )
			);
			if ( fromForm === formOnScreen.current && selectedFromUrl() === NEW ) {
				// Now an existing Donor: further saves edit it rather than add another.
				setSelected( row.id );
				selectInUrl( row.id, true, openedFromList() );
			}
		}

		if ( error ) {
			return el( 'p', { className: 'mhba-auction-donors__message', role: 'alert' }, error );
		}
		if ( ! rows ) {
			return el( 'p', { className: 'mhba-auction-donors__message' }, __( 'Loading the Donors…', 'mhba-auction-tracker' ) );
		}

		const typed = query.trim().toLowerCase();
		const matching = typed ? rows.filter( ( r ) => matches( r, typed ) ) : rows;
		const donor = selected === NEW ? null : rows.find( ( r ) => r.id === selected );
		const formOpen = selected === NEW || Boolean( donor );

		let empty = null;
		if ( ! rows.length ) {
			empty = __( 'No Donors yet. Add the first one.', 'mhba-auction-tracker' );
		} else if ( ! matching.length ) {
			empty = __( 'No Donors match.', 'mhba-auction-tracker' );
		}

		return el(
			'div',
			{ className: 'mhba-auction-donors__screen' + ( formOpen ? ' is-form-open' : '' ) },
			el(
				'div',
				{ className: 'mhba-auction-donors__list-side' },
				el( 'p', { className: 'mhba-auction-donors__event' }, showing ),
				el(
					'div',
					{ className: 'mhba-auction-donors__bar' },
					el( 'input', {
						className: 'mhba-auction-donors__search',
						type: 'search',
						value: query,
						onChange: ( e ) => setQuery( e.target.value ),
						placeholder: __( 'Search Donors', 'mhba-auction-tracker' ),
						'aria-label': __( 'Search Donors by name, organisation, Contact person or email', 'mhba-auction-tracker' ),
					} ),
					el( 'button', { type: 'button', className: 'mhba-auction-donors__add', onClick: () => openDonor( NEW ) }, __( '+ Add Donor', 'mhba-auction-tracker' ) )
				),
				notFound &&
					el(
						'p',
						{ className: 'mhba-auction-donors__problem', role: 'alert' },
						__( "That Donor wasn't found. It may have been deleted.", 'mhba-auction-tracker' )
					),
				empty
					? el( 'p', { className: 'mhba-auction-donors__message' }, empty )
					: el(
						'ul',
						{ className: 'mhba-auction-donors__list' },
						matching.map( ( row ) => el( Row, { key: row.id, row, open: row.id === selected, onOpen: () => openDonor( row.id ) } ) )
					)
			),
			el(
				'div',
				{ className: 'mhba-auction-donors__detail' },
				formOpen
					? el( DonorForm, { key: formKey, donor, onSaved: ( row ) => saved( row, formKey ), onClose: close } )
					: el( 'p', { className: 'mhba-auction-donors__hint' }, __( 'Choose a Donor to edit, or add one.', 'mhba-auction-tracker' ) )
			)
		);
	}

	document.querySelectorAll( '.wp-block-mhba-auction-tracker-donors' ).forEach( ( root ) => {
		const showing = root.querySelector( '.mhba-auction-donors__event' );
		if ( ! showing ) {
			return; // A notice for someone who isn't an Auction manager: nothing to run.
		}
		wp.element.createRoot( root ).render( el( Screen, { showing: showing.textContent } ) );
	} );
} )( window.wp );
