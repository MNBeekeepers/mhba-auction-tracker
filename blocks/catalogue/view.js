/**
 * The catalogue page, for Auction managers: which Event it's showing, the
 * Events panel (add one, choose the Current Event), and the Items list with
 * the form that edits one. On a phone the form replaces the list; from 800 px
 * they sit side by side. The open Item is in the URL (?item=ID), so the back
 * button closes the form and an Item can be linked to. The Packages view
 * (?view=packages, in packages.js) takes the list's place.
 *
 * Plain JavaScript with no build step (see CODING_STANDARDS.md): React comes
 * from the copy WordPress loads (wp.element), and every request goes through
 * wp.apiFetch, which adds the REST nonce. The server decides who gets this
 * script at all (MHBA_Auction_Catalogue_Block::render); the REST API checks
 * the capability again on every request.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, useLayoutEffect, useMemo, useRef } = wp.element;
	const { __, _n } = wp.i18n;
	const sprintf = wp.i18n.sprintf;
	const { usePackages, packageToSave, packageHint, PackageChoice, PackagesView } = window.mhbaAuction; // From packages.js.

	const ITEMS_ROUTE = '/wp/v2/mhba_auction_item';
	const DONORS_ROUTE = '/wp/v2/mhba_auction_donor';
	const MEDIA_ROUTE = '/wp/v2/media';
	const EVENTS_ROUTE = '/wp/v2/mhba_auction_event';
	const CURRENT_EVENT_ROUTE = '/mhba-auction/v1/current-event';
	const FIELDS = [ 'id', 'title', 'meta', 'featured_media', 'mhba_auction_donor_name', 'mhba_auction_package_label', 'mhba_auction_photo' ];
	const PER_PAGE = 100; // The most the REST API returns at once.
	// Every record that isn't in the Trash: REST lists only published ones unless asked.
	const STATUSES = 'publish,draft,pending,private';

	const STATUS_LABELS = {
		pledged: __( 'Pledged', 'mhba-auction-tracker' ),
		received: __( 'Received', 'mhba-auction-tracker' ),
	};

	// What Item intake calls each detail on the form: the keys its problems come back under.
	const TITLE = 'title';
	const DONOR = 'mhba_auction_donor';
	const QUANTITY = 'mhba_auction_quantity';
	const ESTIMATED_VALUE = 'mhba_auction_estimated_value';
	const STATUS = 'mhba_auction_status';
	const LOCATION = 'mhba_auction_location';
	const PHOTO = 'featured_media';
	const PACKAGE = 'mhba_auction_package';
	const EVENT = 'mhba_auction_event';
	const FORM_KEYS = [ TITLE, PHOTO, DONOR, QUANTITY, ESTIMATED_VALUE, STATUS, LOCATION, PACKAGE ];

	// Sent when what's typed isn't one of the Donors, so Item intake refuses it. The
	// text itself won't do: a typed number would be taken for a Donor's ID.
	const NOT_A_DONOR = -1;

	// Sent with no Donor ID when what's typed isn't an existing Donor: once the Item has
	// passed Item intake, MHBA_Auction_Items::link_typed_donor finds or makes the Donor by this name.
	const NEW_DONOR_NAME = 'mhba_auction_new_donor_name';

	// The most pixels a photo keeps on its long side, so a phone's photo uploads quickly.
	const PHOTO_SIZE = 2000;

	// The open "Item" while a new one is being added, in the URL as ?item=new.
	const NEW_ITEM = 'new';
	const BLANK_ROW = { id: 0, number: 0, title: '', donorId: 0, donor: '', value: 0, quantity: 1, status: 'pledged', location: '', packageId: 0, packageLabel: '', photoId: 0, photoThumbnail: '', photoUrl: '' };

	// What the list side shows, in the URL as ?view=packages; Items without it.
	const VIEWS = {
		items: __( 'Items', 'mhba-auction-tracker' ),
		packages: __( 'Packages', 'mhba-auction-tracker' ),
	};

	const NO_PROBLEMS = { fields: {}, form: '' };

	const money = new Intl.NumberFormat( 'en-US', { style: 'currency', currency: 'USD' } );

	/**
	 * Every record on a catalogue route, 100 per request.
	 *
	 * @param {string} route The REST route.
	 * @param {Object} args  Query args on top of the ones every list needs.
	 * @return {Promise<Object[]>} The records as the REST API returns them.
	 */
	async function fetchAll( route, args ) {
		const records = [];
		let page = 1;
		let pages = 1;
		do {
			const response = await wp.apiFetch( {
				path: wp.url.addQueryArgs( route, {
					context: 'edit',
					status: STATUSES,
					per_page: PER_PAGE,
					page,
					...args,
				} ),
				parse: false,
			} );
			pages = Number( response.headers.get( 'X-WP-TotalPages' ) ) || 1;
			records.push( ...( await response.json() ) );
			page++;
		} while ( page <= pages );
		return records;
	}

	/**
	 * Every Item in the Event.
	 *
	 * @param {number} eventId The Event's term ID.
	 * @return {Promise<Object[]>} The Items' rows, by Item number.
	 */
	async function fetchItems( eventId ) {
		const items = await fetchAll( ITEMS_ROUTE, { mhba_auction_event: eventId, _fields: FIELDS.join( ',' ) } );
		return items.map( toRow ).sort( ( a, b ) => a.number - b.number );
	}

	/**
	 * Every Donor, for the form's Donor box.
	 *
	 * @return {Promise<Object[]>} The Donors as { id, name, organisation }, by name.
	 */
	async function fetchDonors() {
		const donors = await fetchAll( DONORS_ROUTE, { _fields: 'id,title,meta' } );
		return donors
			.map( ( d ) => ( {
				id: d.id,
				name: ( d.title && d.title.raw ) || '',
				organisation: ( d.meta && d.meta.mhba_auction_organisation ) || '',
			} ) )
			.filter( ( d ) => d.name )
			.sort( ( a, b ) => a.name.localeCompare( b.name ) );
	}

	/**
	 * One REST Item as the list and the form show it.
	 *
	 * @param {Object} item The Item as the REST API returns it.
	 */
	function toRow( item ) {
		const meta = item.meta || {};
		const photo = item.mhba_auction_photo || {};
		return {
			id: item.id,
			number: Number( meta.mhba_auction_item_number ) || 0,
			title: ( item.title && item.title.raw ) || '',
			donorId: Number( meta[ DONOR ] ) || 0,
			donor: item.mhba_auction_donor_name || '',
			value: Number( meta[ ESTIMATED_VALUE ] ) || 0,
			quantity: Number( meta[ QUANTITY ] ) || 1,
			status: meta[ STATUS ] || 'pledged',
			location: meta[ LOCATION ] || '',
			packageId: Number( meta[ PACKAGE ] ) || 0,
			packageLabel: item.mhba_auction_package_label || '',
			photoId: item.featured_media || 0,
			photoThumbnail: photo.thumbnail || '',
			photoUrl: photo.medium || '',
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

	/**
	 * The open Item's ID from the URL, or null for none.
	 */
	function selectedFromUrl() {
		const param = new URLSearchParams( window.location.search ).get( 'item' );
		if ( param === NEW_ITEM ) {
			return NEW_ITEM;
		}
		const id = Number( param );
		return id > 0 ? id : null;
	}

	/**
	 * The view the URL asks for, a key of VIEWS.
	 */
	function viewFromUrl() {
		return new URLSearchParams( window.location.search ).get( 'view' ) === 'packages' ? 'packages' : 'items';
	}

	/**
	 * Whether this history entry's form was opened from the list, so closing
	 * it can step back rather than add an entry.
	 */
	function openedFromList() {
		return Boolean( window.history.state && window.history.state.fromList );
	}

	/**
	 * Puts the open Item in the URL, so the back button and bookmarks work.
	 *
	 * @param {number|string|null} selected An Item's ID, NEW_ITEM, or null.
	 * @param {boolean}     replace  Replace this history entry rather than add one.
	 * @param {boolean}     fromList The form was opened from the list (see openedFromList).
	 */
	function selectInUrl( selected, replace, fromList ) {
		const url = new URL( window.location.href );
		if ( selected === null ) {
			url.searchParams.delete( 'item' );
		} else {
			url.searchParams.set( 'item', String( selected ) );
		}
		window.history[ replace ? 'replaceState' : 'pushState' ]( { item: selected, fromList }, '', url );
	}

	function isPhone() {
		return window.matchMedia( '(max-width: 799px)' ).matches;
	}

	function isTouch() {
		return window.matchMedia( '(pointer: coarse)' ).matches;
	}

	/**
	 * A refused save as messages by field, plus one for the form as a whole,
	 * shown by Save. Item intake names every field with a problem in data.params.
	 *
	 * @param {Object} error The error wp.apiFetch rejected with.
	 * @return {{fields: Object, form: string}} Messages.
	 */
	function toProblems( error ) {
		const params = ( error && error.data && error.data.params ) || {};
		const fields = {};
		const others = [];
		Object.keys( params ).forEach( ( key ) => {
			if ( FORM_KEYS.includes( key ) ) {
				fields[ key ] = params[ key ];
			} else {
				others.push( params[ key ] );
			}
		} );
		const count = Object.keys( fields ).length;
		if ( count ) {
			others.unshift(
				sprintf(
					/* translators: %d: how many details of the Item have a problem. */
					_n( 'Not saved: %d detail above needs fixing.', 'Not saved: %d details above need fixing.', count, 'mhba-auction-tracker' ),
					count
				)
			);
		}
		return {
			fields,
			form: others.join( ' ' ) || ( error && error.message ) || __( 'The Item could not be saved. Please try again.', 'mhba-auction-tracker' ),
		};
	}

	/**
	 * The same for a photo that couldn't be saved after the Item's other details were.
	 *
	 * @param {Object} error The error wp.apiFetch rejected with.
	 * @return {{fields: Object, form: string}} Messages.
	 */
	function toPhotoProblems( error ) {
		return {
			fields: { [ PHOTO ]: ( error && error.message ) || __( 'The photo could not be saved.', 'mhba-auction-tracker' ) },
			form: __( 'The Item was saved, but its photo was not. Save again to retry the photo.', 'mhba-auction-tracker' ),
		};
	}

	/**
	 * Saves an Item's details.
	 *
	 * @param {number} id   The Item, 0 to add one.
	 * @param {Object} data The details to save, as the REST API takes them.
	 * @return {Promise<Object>} The saved Item's row.
	 */
	async function saveItem( id, data ) {
		return toRow(
			await wp.apiFetch( {
				path: wp.url.addQueryArgs( ITEMS_ROUTE + ( id ? '/' + id : '' ), { context: 'edit', _fields: FIELDS.join( ',' ) } ),
				method: 'POST',
				data,
			} )
		);
	}

	/**
	 * Adds a photo to the Media Library.
	 *
	 * @param {File} file The photo, from toUploadablePhoto().
	 * @return {Promise<number>} Its ID there.
	 */
	async function uploadPhoto( file ) {
		const body = new window.FormData();
		body.append( 'file', file );
		return ( await wp.apiFetch( { path: MEDIA_ROUTE, method: 'POST', body } ) ).id;
	}

	/**
	 * A picked photo as it's uploaded: a JPEG of at most PHOTO_SIZE on its
	 * long side, the right way up. Redrawing it also drops what the phone
	 * stored in the file, such as where it was taken.
	 *
	 * @param {File} file The file picked.
	 * @return {Promise<File>} The JPEG. Rejects if the browser can't read the file as an image.
	 */
	async function toUploadablePhoto( file ) {
		const url = URL.createObjectURL( file );
		try {
			const image = new window.Image();
			image.src = url;
			await image.decode();
			const { naturalWidth, naturalHeight } = image; // As shown, so already turned the right way up.
			const scale = Math.min( 1, PHOTO_SIZE / Math.max( naturalWidth, naturalHeight ) );
			const canvas = document.createElement( 'canvas' );
			canvas.width = Math.max( 1, Math.round( naturalWidth * scale ) );
			canvas.height = Math.max( 1, Math.round( naturalHeight * scale ) );
			const context = canvas.getContext( '2d' );
			context.fillStyle = '#fff'; // A JPEG has no transparency: without this it turns black.
			context.fillRect( 0, 0, canvas.width, canvas.height );
			context.drawImage( image, 0, 0, canvas.width, canvas.height );
			const jpeg = await new Promise( ( resolve ) => canvas.toBlob( resolve, 'image/jpeg', 0.85 ) );
			if ( ! jpeg ) {
				throw new Error( 'The browser could not make a JPEG.' );
			}
			return new window.File( [ jpeg ], ( file.name.replace( /\.[^.]*$/, '' ) || 'photo' ) + '.jpg', { type: 'image/jpeg' } );
		} finally {
			URL.revokeObjectURL( url );
		}
	}

	/**
	 * A row as the form's boxes hold it: text, as typed.
	 *
	 * @param {Object} row The Item's row.
	 */
	function toValues( row ) {
		return {
			[ TITLE ]: row.title,
			// The photo shown, plus the file to upload on Save if it was only just picked.
			[ PHOTO ]: { id: row.photoId, url: row.photoUrl, file: null },
			// The Donor box's text, and the Donor it stands for: 0 once the text is changed.
			[ DONOR ]: { id: row.donorId, text: row.donor },
			[ QUANTITY ]: String( row.quantity ),
			[ ESTIMATED_VALUE ]: Number.isInteger( row.value ) ? String( row.value ) : row.value.toFixed( 2 ),
			[ STATUS ]: row.status,
			[ LOCATION ]: row.location,
			// The Package chosen, null until one is: the Item stays where it is.
			[ PACKAGE ]: null,
		};
	}

	/**
	 * A typed name as Donors are matched: spaces trimmed and made one, case ignored.
	 *
	 * @param {string} text The Donor box's text.
	 */
	function normalised( text ) {
		return text.replace( /\s+/g, ' ' ).trim().toLowerCase();
	}

	/**
	 * Whether the Donor box stands for the Anonymous Donor: left empty, or
	 * "Anonymous" typed. The server has the same rule for typed names
	 * (MHBA_Auction_Donors::means_anonymous).
	 *
	 * @param {{id: number, text: string}} value The Donor box.
	 */
	function isAnonymous( value ) {
		const typed = normalised( value.text );
		return ! typed || ( ! value.id && typed === normalised( __( 'Anonymous', 'mhba-auction-tracker' ) ) );
	}

	/**
	 * The Donors whose name is what's typed in the Donor box, when none is picked.
	 *
	 * @param {{id: number, text: string}} value  The Donor box.
	 * @param {Object[]}                   donors Every Donor.
	 * @return {Object[]} The Donors with that name.
	 */
	function donorsNamed( value, donors ) {
		const typed = normalised( value.text );
		return typed && ! value.id ? donors.filter( ( d ) => normalised( d.name ) === typed ) : [];
	}

	/**
	 * The Donor details to save for what's in the Donor box: the Donor picked,
	 * the one Donor with the name typed, no Donor for the Anonymous Donor, or
	 * the typed name for the server to make a Donor from.
	 *
	 * @param {{id: number, text: string}} value      The Donor box.
	 * @param {Function}                   whenDonors Returns a promise of every Donor: Save can be tapped before they load.
	 * @return {Promise<Object>} The Donor's ID, plus the name to make one from if there's none.
	 */
	async function donorToSave( value, whenDonors ) {
		if ( isAnonymous( value ) ) {
			return { id: 0 };
		}
		if ( value.id ) {
			return { id: value.id };
		}
		const named = donorsNamed( value, await whenDonors() );
		if ( named.length === 1 ) {
			return { id: named[ 0 ].id };
		}
		// Several share the name: the box asks for one to be picked, and Item intake refuses until it is.
		return named.length ? { id: NOT_A_DONOR } : { id: 0, name: value.text };
	}

	/**
	 * The Donor box: type part of a name, then pick a Donor.
	 *
	 * @param {Object}                     props
	 * @param {Object}                     props.input    Props for the text box from the form's field().
	 * @param {{id: number, text: string}} props.value    The Donor picked and the text shown.
	 * @param {Object[]|null}              props.donors   Every Donor, null while they load.
	 * @param {boolean}                    props.disabled Whether the Item is being saved.
	 * @param {Function}                   props.onChange Called with the new value.
	 */
	function DonorBox( { input, value, donors, disabled, onChange } ) {
		const [ open, setOpen ] = useState( false );
		const [ active, setActive ] = useState( -1 );
		const listId = input.id + '-list';
		// With a Donor picked, offer them all: the box is being opened to change it.
		const typed = value.id ? '' : value.text.trim().toLowerCase();
		const offered = ( donors || [] ).filter( ( d ) => ( d.name + ' ' + d.organisation ).toLowerCase().includes( typed ) );
		const showing = open && offered.length > 0;

		// A disabled box gets no blur, which would otherwise close the list.
		useEffect( () => {
			if ( disabled ) {
				show( false );
			}
		}, [ disabled ] );

		function show( isOpen ) {
			setOpen( isOpen );
			setActive( -1 );
		}

		function pick( donor ) {
			onChange( { id: donor.id, text: donor.name } );
			show( false );
		}

		function onKeyDown( e ) {
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				if ( ! showing ) {
					show( true );
					return;
				}
				const next = active + ( e.key === 'ArrowDown' ? 1 : -1 );
				setActive( Math.max( 0, Math.min( offered.length - 1, next ) ) );
			} else if ( e.key === 'Enter' && showing && offered[ active ] ) {
				e.preventDefault(); // Pick the Donor rather than save the form.
				pick( offered[ active ] );
			} else if ( e.key === 'Escape' && showing ) {
				show( false );
			}
		}

		return el(
			'div',
			{ className: 'mhba-auction-catalogue__donor' },
			el( 'input', {
				...input,
				type: 'text',
				role: 'combobox',
				autoComplete: 'off',
				'aria-autocomplete': 'list',
				'aria-expanded': showing,
				'aria-controls': listId,
				'aria-activedescendant': showing && offered[ active ] ? listId + '-' + offered[ active ].id : undefined,
				value: value.text,
				onChange: ( e ) => {
					onChange( { id: 0, text: e.target.value } );
					show( true );
				},
				onClick: () => show( true ),
				onBlur: () => show( false ),
				onKeyDown,
			} ),
			showing &&
				el(
					'ul',
					{ id: listId, className: 'mhba-auction-catalogue__donor-list', role: 'listbox', 'aria-label': __( 'Donors', 'mhba-auction-tracker' ) },
					offered.map( ( donor, i ) =>
						el(
							'li',
							{
								key: donor.id,
								id: listId + '-' + donor.id,
								role: 'option',
								'aria-selected': i === active,
								ref: i === active ? ( node ) => node && node.scrollIntoView( { block: 'nearest' } ) : undefined,
								// Keeps the focus in the box, which would otherwise close the list before the click lands.
								onMouseDown: ( e ) => e.preventDefault(),
								onClick: () => pick( donor ),
							},
							donor.name,
							donor.organisation &&
								donor.organisation !== donor.name &&
								el( 'span', { className: 'mhba-auction-catalogue__hint' }, donor.organisation )
						)
					)
				)
		);
	}

	/**
	 * The form for one Item.
	 *
	 * @param {Object}        props
	 * @param {Object}        props.item        The Item's row.
	 * @param {number}        props.eventId     The Event the page is showing, which a new Item goes into.
	 * @param {Object[]|null} props.donors      Every Donor, null while they load.
	 * @param {string}        props.donorsError Why the Donors couldn't be loaded, if they couldn't.
	 * @param {Function}      props.whenDonors  Returns a promise of every Donor.
	 * @param {Object}        props.packages    The Event's Packages, from usePackages().
	 * @param {string}        props.backLabel   What closing the form goes back to.
	 * @param {Function}      props.onSaved     Called with the saved Item's row.
	 * @param {Function}      props.onClose     Called to go back to the list.
	 */
	function ItemForm( { item, eventId, donors, donorsError, whenDonors, packages, backLabel, onSaved, onClose } ) {
		const [ values, setValues ] = useState( () => toValues( item ) );
		const [ problems, setProblems ] = useState( NO_PROBLEMS );
		const [ busy, setBusy ] = useState( false );
		const [ saved, setSaved ] = useState( false );
		const [ readingPhoto, setReadingPhoto ] = useState( false );
		const form = useRef( null );
		const photoInput = useRef( null );
		const cameraInput = useRef( null );
		const focusBeforeSave = useRef( null );
		const photo = values[ PHOTO ];

		// Save is at the bottom: take the person to the first field to fix, which may be out of view.
		useEffect( () => {
			const first = form.current.querySelector( '.has-problem' );
			const control = first && first.querySelector( 'input, textarea, select, button' );
			if ( control ) {
				control.focus( { preventScroll: true } );
				first.scrollIntoView( { block: 'center' } );
			}
		}, [ problems ] );

		// Disabling what the person was using while the Item is saved drops the focus:
		// give it back, unless they've moved on or were taken to a field to fix.
		useEffect( () => {
			const before = focusBeforeSave.current;
			if ( ! busy && before ) {
				focusBeforeSave.current = null;
				if ( ! document.activeElement || document.activeElement === document.body ) {
					before.focus( { preventScroll: true } );
				}
			}
		}, [ busy ] );

		function changeField( key, value ) {
			setValues( ( now ) => ( { ...now, [ key ]: value } ) );
			setSaved( false );
		}

		// Frees the preview of a picked photo once it's no longer shown.
		useEffect(
			() => () => {
				if ( photo.url.startsWith( 'blob:' ) ) {
					URL.revokeObjectURL( photo.url );
				}
			},
			[ photo.url ]
		);

		function pickPhoto( e ) {
			const picked = e.target.files[ 0 ];
			e.target.value = ''; // So picking the same file again counts as a change.
			if ( ! picked ) {
				return;
			}
			setReadingPhoto( true );
			toUploadablePhoto( picked )
				.then(
					( file ) => {
						changeField( PHOTO, { id: 0, url: URL.createObjectURL( file ), file } );
						return undefined;
					},
					() => __( "That file couldn't be opened as a photo. Please choose a JPEG or PNG.", 'mhba-auction-tracker' )
				)
				.then( ( problem ) =>
					setProblems( ( now ) => ( problem || now.fields[ PHOTO ] ? { ...now, fields: { ...now.fields, [ PHOTO ]: problem } } : now ) )
				)
				.finally( () => setReadingPhoto( false ) );
		}

		async function saveDetails() {
			const donor = await donorToSave( values[ DONOR ], whenDonors );
			const packageId = packageToSave( item, values[ PACKAGE ], packages.list );
			return saveItem( item.id, {
				// The page's Event, which another manager may have stopped being the Current one.
				...( item.id ? {} : { status: 'publish', [ EVENT ]: [ eventId ] } ),
				...( donor.name ? { [ NEW_DONOR_NAME ]: donor.name } : {} ),
				// Only a change: removed, or uploaded by an earlier Save that couldn't attach it.
				...( ! photo.file && photo.id !== item.photoId ? { [ PHOTO ]: photo.id } : {} ),
				[ TITLE ]: values[ TITLE ],
				// As typed, so Item intake judges it and can say what's wrong.
				meta: {
					[ DONOR ]: donor.id,
					[ QUANTITY ]: values[ QUANTITY ].trim(),
					[ ESTIMATED_VALUE ]: values[ ESTIMATED_VALUE ].trim(),
					[ STATUS ]: values[ STATUS ],
					[ LOCATION ]: values[ LOCATION ],
					...( packageId === null ? {} : { [ PACKAGE ]: packageId } ),
				},
			} );
		}

		/**
		 * Uploads the picked photo and puts it on the Item. Once uploaded it's
		 * no longer a file to upload, so another Save only has to attach it.
		 *
		 * @param {number} itemId The Item, already saved.
		 * @return {Promise<Object>} The Item's row, with its photo.
		 */
		async function savePhoto( itemId ) {
			const id = await uploadPhoto( photo.file );
			setValues( ( now ) => ( { ...now, [ PHOTO ]: { id, url: photo.url, file: null } } ) );
			return saveItem( itemId, { [ PHOTO ]: id } );
		}

		// The details go first: an Item with a problem is refused before its photo is
		// uploaded, so no photo is left behind in the Media Library.
		async function save( e ) {
			e.preventDefault();
			focusBeforeSave.current = form.current.contains( document.activeElement ) ? document.activeElement : null;
			setBusy( true );
			setSaved( false );
			setProblems( NO_PROBLEMS );
			let detailsSaved = false;
			try {
				let row = await saveDetails();
				detailsSaved = true;
				setValues( { ...toValues( row ), ...( photo.file ? { [ PHOTO ]: photo } : {} ) } );
				onSaved( row );
				if ( photo.file ) {
					row = await savePhoto( row.id );
					setValues( ( now ) => ( { ...now, [ PHOTO ]: toValues( row )[ PHOTO ] } ) );
					onSaved( row );
				}
				setSaved( true );
			} catch ( error ) {
				const found = detailsSaved ? toPhotoProblems( error ) : toProblems( error );
				setProblems( found );
				if ( found.fields[ PACKAGE ] ) {
					packages.reload(); // The Packages offered are out of date.
				}
			} finally {
				setBusy( false );
			}
		}

		/**
		 * One labelled field, with its hint and its problem.
		 *
		 * @param {string}   key     The detail's key.
		 * @param {string}   label   Its label.
		 * @param {Function} control Makes the control from the props that tie it to the label, hint and problem.
		 * @param {string}   hint    A line of help under the control, if any.
		 */
		function field( key, label, control, hint ) {
			const id = 'mhba-auction-catalogue-' + key;
			const problem = problems.fields[ key ];
			const describedBy = [ hint && id + '-hint', problem && id + '-problem' ].filter( Boolean ).join( ' ' );
			return el(
				'div',
				{ className: 'mhba-auction-catalogue__field' + ( problem ? ' has-problem' : '' ) },
				el( 'label', { id: id + '-label', htmlFor: id }, label ),
				control( { id, 'aria-invalid': problem ? 'true' : undefined, 'aria-describedby': describedBy || undefined } ),
				problem && el( 'p', { id: id + '-problem', className: 'mhba-auction-catalogue__error', role: 'alert' }, problem ),
				hint && el( 'p', { id: id + '-hint', className: 'mhba-auction-catalogue__hint' }, hint )
			);
		}

		function box( key, tag, props ) {
			return ( tied ) => el( tag, { ...tied, ...props, value: values[ key ], onChange: ( e ) => changeField( key, e.target.value ) } );
		}

		function statusButtons( { id, ...tied } ) {
			return el(
				'div',
				{ ...tied, className: 'mhba-auction-catalogue__statuses', role: 'group', 'aria-labelledby': id + '-label' },
				Object.entries( STATUS_LABELS ).map( ( [ status, label ], i ) =>
					el(
						'button',
						{
							key: status,
							id: i === 0 ? id : undefined, // What the label points at.
							type: 'button',
							className: 'is-' + status,
							'aria-pressed': values[ STATUS ] === status,
							onClick: () => changeField( STATUS, status ),
						},
						label
					)
				)
			);
		}

		/**
		 * The photo and its buttons. A touch device gets a button for its camera
		 * (`capture`) and one for its photos, because some Android versions offer
		 * only the photos without `capture`. A laptop's one button opens a file picker.
		 */
		function photoControl( tied ) {
			const add = photo.url ? __( 'Replace photo', 'mhba-auction-tracker' ) : __( 'Add a photo', 'mhba-auction-tracker' );
			const ways = isTouch()
				? [
					[ cameraInput, __( 'Take a photo', 'mhba-auction-tracker' ) ],
					[ photoInput, __( 'Choose a photo', 'mhba-auction-tracker' ) ],
				]
				: [ [ photoInput, add ] ];
			const picker = { type: 'file', accept: 'image/*', hidden: true, onChange: pickPhoto };
			return el(
				'div',
				// A group, so each button is still announced by its own words.
				{ ...tied, className: 'mhba-auction-catalogue__photo', role: 'group', 'aria-labelledby': tied.id + '-label' },
				photo.url && el( 'img', { src: photo.url, alt: __( "The Item's photo", 'mhba-auction-tracker' ) } ),
				el(
					'div',
					{ className: 'mhba-auction-catalogue__photo-buttons' },
					ways.map( ( [ input, label ], i ) =>
						el(
							'button',
							{ key: label, type: 'button', disabled: busy || readingPhoto, onClick: () => input.current.click() },
							readingPhoto && i === 0 ? __( 'Opening the photo…', 'mhba-auction-tracker' ) : label
						)
					),
					photo.url &&
						el(
							'button',
							{ type: 'button', disabled: busy || readingPhoto, onClick: () => changeField( PHOTO, { id: 0, url: '', file: null } ) },
							__( 'Remove photo', 'mhba-auction-tracker' )
						)
				),
				el( 'input', { ref: photoInput, ...picker } ),
				el( 'input', { ref: cameraInput, ...picker, capture: 'environment' } )
			);
		}

		/**
		 * The line under the Donor box: what Save will do with what's typed.
		 */
		function donorHint() {
			if ( normalised( values[ DONOR ].text ) && ! values[ DONOR ].id && isAnonymous( values[ DONOR ] ) ) {
				return __( 'This is the Anonymous Donor.', 'mhba-auction-tracker' );
			}
			const named = donors ? donorsNamed( values[ DONOR ], donors ) : [];
			if ( donors && normalised( values[ DONOR ].text ) && ! values[ DONOR ].id && ! named.length ) {
				return sprintf( /* translators: %s: the name typed. */ __( 'New Donor ‘%s’ will be created when you save.', 'mhba-auction-tracker' ), values[ DONOR ].text.trim() );
			}
			if ( named.length > 1 ) {
				return __( 'More than one Donor has this name. Pick one from the list.', 'mhba-auction-tracker' );
			}
			return __( 'Type to find a Donor, or type a new name. Leave empty for the Anonymous Donor.', 'mhba-auction-tracker' );
		}

		return el(
			'form',
			// noValidate: Item intake checks every detail, and its messages show beside the fields.
			{ ref: form, className: 'mhba-auction-catalogue__form', onSubmit: save, noValidate: true },
			el(
				'div',
				{ className: 'mhba-auction-catalogue__form-head' },
				el( 'button', { type: 'button', className: 'mhba-auction-catalogue__back', onClick: onClose }, '← ' + backLabel ),
				el(
					'h2',
					{ className: 'mhba-auction-catalogue__form-title' },
					item.number
						? sprintf( /* translators: %d: the Item number. */ __( 'Item #%d', 'mhba-auction-tracker' ), item.number )
						: __( 'New Item', 'mhba-auction-tracker' )
				)
			),
			// Nothing can be changed while it's being saved: the answer would overwrite it, or "Saved." show over it.
			el(
				'fieldset',
				{ className: 'mhba-auction-catalogue__fields', disabled: busy },
				field( TITLE, __( 'Description', 'mhba-auction-tracker' ), box( TITLE, 'textarea', { rows: 2 } ) ),
				field( PHOTO, __( 'Photo', 'mhba-auction-tracker' ), photoControl ),
				field(
					DONOR,
					__( 'Donor', 'mhba-auction-tracker' ),
					( tied ) => el( DonorBox, { input: tied, value: values[ DONOR ], donors, disabled: busy, onChange: ( value ) => changeField( DONOR, value ) } ),
					donorsError || donorHint()
				),
				el(
					'div',
					{ className: 'mhba-auction-catalogue__pair' },
					// Text boxes, not number ones: those hand over nothing at all when what's typed isn't a number.
					field( QUANTITY, __( 'Quantity', 'mhba-auction-tracker' ), box( QUANTITY, 'input', { type: 'text', inputMode: 'numeric' } ) ),
					field(
						ESTIMATED_VALUE,
						__( 'Estimated value ($)', 'mhba-auction-tracker' ),
						box( ESTIMATED_VALUE, 'input', { type: 'text', inputMode: 'decimal' } ),
						__( 'For the whole quantity.', 'mhba-auction-tracker' )
					)
				),
				field( STATUS, __( 'Pledged or Received', 'mhba-auction-tracker' ), statusButtons ),
				field( LOCATION, __( 'Where the Item is now', 'mhba-auction-tracker' ), box( LOCATION, 'input', { type: 'text' } ) ),
				field(
					PACKAGE,
					__( 'Package', 'mhba-auction-tracker' ),
					( tied ) => el( PackageChoice, { input: tied, row: item, value: values[ PACKAGE ], packages, onChange: ( value ) => changeField( PACKAGE, value ) } ),
					packageHint( values[ PACKAGE ], packages )
				)
			),
			// Just above Save, where the eye is after tapping it.
			problems.form && el( 'p', { className: 'mhba-auction-catalogue__error', role: 'alert' }, problems.form ),
			saved && el( 'p', { className: 'mhba-auction-catalogue__saved', role: 'status' }, __( 'Saved.', 'mhba-auction-tracker' ) ),
			el(
				'div',
				{ className: 'mhba-auction-catalogue__actions' },
				el( 'button', { type: 'button', className: 'mhba-auction-catalogue__cancel', onClick: onClose }, saved ? __( 'Close', 'mhba-auction-tracker' ) : __( 'Cancel', 'mhba-auction-tracker' ) ),
				el(
					'button',
					{ type: 'submit', className: 'mhba-auction-catalogue__save', disabled: busy || readingPhoto },
					busy ? __( 'Saving…', 'mhba-auction-tracker' ) : __( 'Save Item', 'mhba-auction-tracker' )
				)
			)
		);
	}

	function Row( { row, open, onOpen } ) {
		return el(
			'li',
			null,
			el(
				'button',
				{ type: 'button', className: 'mhba-auction-catalogue__item' + ( row.photoThumbnail ? ' has-photo' : '' ), 'aria-current': open ? 'true' : undefined, onClick: onOpen },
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
				),
				row.photoThumbnail && el( 'img', { className: 'mhba-auction-catalogue__thumbnail', src: row.photoThumbnail, alt: '', width: 48, height: 48, loading: 'lazy' } )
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
	 * @param {Object} props.initial      The Current Event when the page loaded, { id, name }.
	 * @param {Object} props.importConfig The import's columns and limits (see import.js).
	 */
	function Screen( { initial, importConfig } ) {
		const [ event, setEvent ] = useState( initial );
		const [ imports, setImports ] = useState( 0 ); // How many imports have finished: each one reloads the list.
		// With no Current Event there is nothing else to do, so the panel starts
		// open; so does the Events link on /auction/, which ends in #events.
		const [ panelOpen, setPanelOpen ] = useState( ! initial.id || window.location.hash === '#events' );

		function changeEvent( next ) {
			if ( next.id !== event.id ) {
				selectInUrl( null, true, false ); // The open Item is in the Event being left.
			}
			setEvent( next );
		}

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
			panelOpen && el( EventsPanel, { current: event, onChange: changeEvent } ),
			event.id > 0 &&
				el( window.mhbaAuction.ItemImport, { current: event, config: importConfig, fetchEvents, onAdded: () => setImports( ( n ) => n + 1 ) } ),
			event.id
				? el( Catalogue, { key: event.id, eventId: event.id, imports } )
				: el( 'p', { className: 'mhba-auction-catalogue__message' }, __( "Items can't be added until there is a Current Event. Add an Event to start cataloguing.", 'mhba-auction-tracker' ) )
		);
	}

	/**
	 * One Event's Items: search, the list or the Packages view, and the open
	 * Item's form.
	 *
	 * @param {Object} props
	 * @param {number} props.eventId The Event's term ID.
	 * @param {number} props.imports Changes when an import has finished, to load its Items.
	 */
	function Catalogue( { eventId, imports } ) {
		const [ rows, setRows ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ query, setQuery ] = useState( '' );
		const [ filter, setFilter ] = useState( 'all' );
		const [ selected, setSelected ] = useState( selectedFromUrl );
		const [ view, setView ] = useState( viewFromUrl );
		// A fresh form each time one is opened, even for the same Item.
		const [ formKey, setFormKey ] = useState( 0 );
		// Set when ?item= named an Item that isn't in the list (deleted, in another Event, or a bad link).
		const [ notFound, setNotFound ] = useState( false );
		const [ donors, setDonors ] = useState( null );
		const [ donorsError, setDonorsError ] = useState( '' );
		const donorsLoading = useRef( null ); // The promise of the Donors, once asked for.
		const detail = useRef( null );
		const listScroll = useRef( null );
		const openNewForm = useRef( null ); // The formKey of the new-Item form while it's the open one.

		useEffect( () => {
			fetchItems( eventId ).then( setRows, ( e ) =>
				setError( ( e && e.message ) || __( 'The Items could not be loaded.', 'mhba-auction-tracker' ) )
			);
		}, [ eventId, imports ] );

		useEffect( () => {
			const onPop = () => {
				setSelected( selectedFromUrl() );
				setView( viewFromUrl() );
				setNotFound( false );
				setFormKey( ( k ) => k + 1 );
			};
			window.addEventListener( 'popstate', onPop );
			return () => window.removeEventListener( 'popstate', onPop );
		}, [] );

		useEffect( () => {
			if ( rows && selected !== null && selected !== NEW_ITEM && ! rows.some( ( r ) => r.id === selected ) ) {
				setSelected( null );
				selectInUrl( null, true, false );
				setNotFound( true );
			}
		}, [ rows, selected ] );

		useLayoutEffect( () => {
			openNewForm.current = selected === NEW_ITEM ? formKey : null;
			return () => {
				openNewForm.current = null;
			};
		}, [ selected, formKey ] );

		// The Donors are only for the form, so they load when the first one opens.
		const formOpened = selected !== null;
		const packages = usePackages( { fetchAll, eventId, wanted: formOpened || view === 'packages', rows } );
		useEffect( () => {
			if ( formOpened && ! donorsLoading.current ) {
				donorsLoading.current = fetchDonors().catch( () => {
					setDonorsError( __( "The Donors could not be loaded, so you can't choose another one. Reload the page to try again.", 'mhba-auction-tracker' ) );
					return [];
				} );
				donorsLoading.current.then( setDonors );
			}
		}, [ formOpened ] );

		// Gets the Donors again; if that fails, the form keeps the ones it has.
		function reloadDonors() {
			const before = donorsLoading.current;
			donorsLoading.current = fetchDonors().catch( () => before );
			donorsLoading.current.then( setDonors );
		}

		// An import may have made Donors. If no form has been opened yet, the first one loads them.
		useEffect( () => {
			if ( imports && donorsLoading.current ) {
				reloadDonors();
			}
		}, [ imports ] );

		// On a phone the form replaces the list: start it at its top, and come back to the same place in the list.
		useLayoutEffect( () => {
			if ( ! isPhone() ) {
				return;
			}
			if ( selected !== null && detail.current ) {
				detail.current.scrollIntoView();
			} else if ( selected === null && listScroll.current !== null ) {
				window.scrollTo( 0, listScroll.current );
			}
		}, [ selected ] );

		function openItem( id ) {
			if ( selected === null ) {
				listScroll.current = window.scrollY;
			}
			setSelected( id );
			setFormKey( formKey + 1 );
			setNotFound( false );
			selectInUrl( id, false, selected === null );
		}

		function showView( next ) {
			if ( next === view ) {
				return;
			}
			setView( next );
			setNotFound( false );
			const url = new URL( window.location.href );
			if ( next === 'items' ) {
				url.searchParams.delete( 'view' );
			} else {
				url.searchParams.set( 'view', next );
			}
			window.history.pushState( { item: selected, fromList: false }, '', url );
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

		// May land after another Item was opened or the form closed: then it only changes the list.
		// If the new-Item form that made this Item is still open, the Item is now the open one, so
		// the next Save changes it.
		function saved( row ) {
			setRows( ( current ) => ( current.some( ( r ) => r.id === row.id ) ? current : [ ...current, row ].sort( ( a, b ) => a.number - b.number ) ).map( ( r ) => ( r.id === row.id ? row : r ) ) );
			if ( openNewForm.current === formKey ) {
				setSelected( row.id );
				selectInUrl( row.id, true, openedFromList() );
			}
			// A Donor made by this save should be in the Donor box from now on.
			if ( row.donorId && donors && ! donors.some( ( d ) => d.id === row.donorId ) ) {
				reloadDonors();
			}
		}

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

		const item = selected === NEW_ITEM ? BLANK_ROW : rows.find( ( r ) => r.id === selected );

		let empty = null;
		if ( ! rows.length ) {
			empty = __( 'No Items in this Event yet.', 'mhba-auction-tracker' );
		} else if ( ! shown.length ) {
			empty = __( 'No Items match.', 'mhba-auction-tracker' );
		}

		const itemsList = el(
			wp.element.Fragment,
			null,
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
					shown.map( ( row ) => el( Row, { key: row.id, row, open: row.id === selected, onOpen: () => openItem( row.id ) } ) )
				)
		);

		return el(
			'div',
			{ className: 'mhba-auction-catalogue__layout' + ( item ? ' is-form-open' : '' ) },
			el(
				'div',
				{ className: 'mhba-auction-catalogue__list-side' },
				el( 'button', { type: 'button', className: 'mhba-auction-catalogue__add', onClick: () => openItem( NEW_ITEM ) }, __( '+ Add Item', 'mhba-auction-tracker' ) ),
				el(
					'div',
					{ className: 'mhba-auction-catalogue__chips', role: 'group', 'aria-label': __( 'View', 'mhba-auction-tracker' ) },
					Object.entries( VIEWS ).map( ( [ key, label ] ) =>
						el( 'button', { key, type: 'button', 'aria-pressed': view === key, onClick: () => showView( key ) }, label )
					)
				),
				notFound &&
					el(
						'p',
						{ className: 'mhba-auction-catalogue__error', role: 'alert' },
						__( "That Item isn't in this Event. It may have been deleted.", 'mhba-auction-tracker' )
					),
				view === 'packages'
					? el( PackagesView, { packages, openItem: selected, onOpen: openItem } )
					: itemsList
			),
			el(
				'div',
				{ ref: detail, className: 'mhba-auction-catalogue__detail' },
				item
					? el( ItemForm, { key: formKey, item, eventId, donors, donorsError, whenDonors: () => donorsLoading.current, packages, backLabel: VIEWS[ view ], onSaved: saved, onClose: close } )
					: el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'Choose an Item to edit.', 'mhba-auction-tracker' ) )
			)
		);
	}

	document.querySelectorAll( '.wp-block-mhba-auction-tracker-catalogue[data-event-id]' ).forEach( ( root ) => {
		wp.element.createRoot( root ).render(
			el( Screen, {
				initial: { id: Number( root.dataset.eventId ), name: root.dataset.eventName || '' },
				importConfig: JSON.parse( root.dataset.import ),
			} )
		);
	} );
} )( window.wp );
