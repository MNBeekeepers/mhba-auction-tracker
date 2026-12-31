/**
 * Packages on the catalogue page: the Packages view (each Package with its
 * Items and total value, and a box to rename it) and the Item form's Package
 * choice. view.js puts them on the page; the grouping rules are all on the
 * server (MHBA_Auction_Packages).
 *
 * Plain JavaScript with no build step (see CODING_STANDARDS.md). What view.js
 * uses is on window.mhbaAuction.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, useRef } = wp.element;
	const { __ } = wp.i18n;

	const PACKAGES_ROUTE = '/wp/v2/mhba_auction_package';
	const FIELDS = 'id,title,meta,mhba_auction_contents';

	// The choice of a Package of its own, as the REST API takes it.
	const ITS_OWN = 0;

	const money = new Intl.NumberFormat( 'en-US', { style: 'currency', currency: 'USD' } );

	/**
	 * One REST Package as the page shows it.
	 *
	 * @param {Object} record The Package as the REST API returns it.
	 */
	function toPackage( record ) {
		const number = Number( record.meta.mhba_auction_package_number ) || 0;
		const contents = record.mhba_auction_contents;
		return {
			id: record.id,
			number,
			label: number ? 'P' + number : '',
			title: record.title.raw,
			items: [ ...contents.items ].sort( ( a, b ) => a.number - b.number ),
			value: contents.total_estimated_value,
			sellsInParts: contents.sells_in_parts,
		};
	}

	/**
	 * A Package as it's offered and searched for: P3 · Extraction starter kit.
	 *
	 * @param {Object} pack The Package.
	 */
	function packageName( pack ) {
		return [ pack.label, pack.title ].filter( Boolean ).join( ' · ' );
	}

	/**
	 * The Event's Packages. They load when first wanted, then again whenever
	 * the Items change: a saved Item can fill, empty, rename or revalue one.
	 *
	 * @param {Object}        args
	 * @param {Function}      args.fetchAll Loads every record on a catalogue route.
	 * @param {number}        args.eventId  The Event's term ID.
	 * @param {boolean}       args.wanted   Whether the page is showing something that needs them.
	 * @param {Object[]|null} args.rows     The Items list's rows, null while they load.
	 * @return {{list: Object[]|null, error: string, reload: Function, replace: Function}} The Packages by number, null while they load.
	 */
	function usePackages( { fetchAll, eventId, wanted, rows } ) {
		const [ list, setList ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ asked, setAsked ] = useState( wanted );
		const latest = useRef( 0 ); // Only the latest request's answer counts.

		function reload() {
			const request = ++latest.current;
			fetchAll( PACKAGES_ROUTE, { mhba_auction_event: eventId, _fields: FIELDS } ).then(
				( records ) => {
					if ( request === latest.current ) {
						setList( records.map( toPackage ).sort( ( a, b ) => a.number - b.number ) );
						setError( '' );
					}
				},
				() => {
					if ( request === latest.current ) {
						setError( __( 'The Packages could not be loaded. Reload the page to try again.', 'mhba-auction-tracker' ) );
					}
				}
			);
		}

		useEffect( () => {
			if ( wanted ) {
				setAsked( true );
			}
		}, [ wanted ] );

		useEffect( () => {
			if ( asked && rows ) {
				reload();
			}
		}, [ eventId, asked, rows ] );

		// Shows a renamed Package at once; the reload drops any answer from before the rename.
		function replace( pack ) {
			setList( ( now ) => now.map( ( p ) => ( p.id === pack.id ? pack : p ) ) );
			reload();
		}

		return { list, error, reload, replace };
	}

	/**
	 * The choice an Item's current Package is: its own if it's the only Item there.
	 *
	 * @param {Object}        row  The Item's row.
	 * @param {Object[]|null} list The Event's Packages.
	 * @return {number} A Package's ID, or ITS_OWN.
	 */
	function currentChoice( row, list ) {
		const pack = ( list || [] ).find( ( p ) => p.id === row.packageId );
		return ! row.id || ( pack && pack.items.length === 1 ) ? ITS_OWN : row.packageId;
	}

	/**
	 * The Package to save with the Item, or null to leave it where it is.
	 *
	 * @param {Object}        row   The Item's row.
	 * @param {number|null}   value What was chosen, null if nothing was.
	 * @param {Object[]|null} list  The Event's Packages.
	 */
	function packageToSave( row, value, list ) {
		return value === currentChoice( row, list ) ? null : value;
	}

	/**
	 * The line under the Package choice, if there's something to say.
	 *
	 * @param {number|null} value    What was chosen, null if nothing was.
	 * @param {Object}      packages From usePackages().
	 */
	function packageHint( value, packages ) {
		const chosen = value && packages.list && packages.list.find( ( p ) => p.id === value );
		if ( chosen && chosen.sellsInParts ) {
			return __( 'This Package can be sold in parts now. With a second Item in it, it will sell whole.', 'mhba-auction-tracker' );
		}
		return packages.error;
	}

	/**
	 * The Item form's Package choice: its own, or another in the Event.
	 *
	 * @param {Object}      props
	 * @param {Object}      props.input    Props for the control from the form's field().
	 * @param {Object}      props.row      The Item's row.
	 * @param {number|null} props.value    What was chosen, null if nothing was.
	 * @param {Object}      props.packages From usePackages().
	 * @param {Function}    props.onChange Called with the Package's ID, or ITS_OWN.
	 */
	function PackageChoice( { input, row, value, packages, onChange } ) {
		const { list } = packages;
		const current = currentChoice( row, list );
		const shown = value === null ? current : value;
		const others = ( list || [] ).filter( ( p ) => p.id !== row.packageId || p.items.length > 1 );
		const missing = shown !== ITS_OWN && ! others.some( ( p ) => p.id === shown );
		return el(
			'select',
			{ ...input, value: String( shown ), disabled: ! list, onChange: ( e ) => onChange( Number( e.target.value ) ) },
			el( 'option', { value: String( ITS_OWN ) }, __( 'Its own Package', 'mhba-auction-tracker' ) ),
			// Not in the list: still loading, or gone since it was chosen.
			missing &&
				el(
					'option',
					{ value: String( shown ) },
					( shown === row.packageId && row.packageLabel ) || __( "A Package that isn't there any more", 'mhba-auction-tracker' )
				),
			others.map( ( p ) => el( 'option', { key: p.id, value: String( p.id ) }, packageName( p ) ) )
		);
	}

	/**
	 * A Package's title, with a button that turns it into a box to change it.
	 *
	 * @param {Object}   props
	 * @param {Object}   props.pack      The Package.
	 * @param {Function} props.onRenamed Called with the renamed Package.
	 */
	function Title( { pack, onRenamed } ) {
		const [ typed, setTyped ] = useState( null ); // null while it isn't being changed.
		const [ busy, setBusy ] = useState( false );
		const [ problem, setProblem ] = useState( '' );
		const box = useRef( null );
		const button = useRef( null );
		const editing = typed !== null;
		const wasEditing = useRef( false );
		const id = 'mhba-auction-package-' + pack.id;

		// The focus follows the control just used, which the box and the button swap for each other.
		useEffect( () => {
			if ( editing ) {
				box.current.select();
			} else if ( wasEditing.current ) {
				button.current.focus();
			}
			wasEditing.current = editing;
		}, [ editing ] );

		function stop() {
			setTyped( null );
			setProblem( '' );
		}

		function save( e ) {
			e.preventDefault();
			setBusy( true );
			setProblem( '' );
			wp.apiFetch( {
				path: wp.url.addQueryArgs( PACKAGES_ROUTE + '/' + pack.id, { context: 'edit', _fields: FIELDS } ),
				method: 'POST',
				data: { title: typed },
			} )
				.then(
					( record ) => {
						stop();
						onRenamed( toPackage( record ) );
					},
					( error ) => setProblem( ( error && error.message ) || __( 'The title could not be saved. Please try again.', 'mhba-auction-tracker' ) )
				)
				.finally( () => setBusy( false ) );
		}

		if ( ! editing ) {
			return el(
				wp.element.Fragment,
				null,
				el( 'h3', { id, className: 'mhba-auction-catalogue__packages-title' }, pack.title ),
				el(
					'button',
					{ ref: button, type: 'button', id: id + '-rename', className: 'mhba-auction-catalogue__packages-rename', 'aria-labelledby': id + '-rename ' + id, onClick: () => setTyped( pack.title ) },
					__( 'Rename', 'mhba-auction-tracker' )
				)
			);
		}
		return el(
			'form',
			{ className: 'mhba-auction-catalogue__packages-form', onSubmit: save },
			el( 'input', {
				ref: box,
				type: 'text',
				value: typed,
				onChange: ( e ) => setTyped( e.target.value ),
				'aria-label': __( 'Package title', 'mhba-auction-tracker' ),
				'aria-invalid': problem ? 'true' : undefined,
				'aria-describedby': problem ? id + '-problem' : undefined,
			} ),
			problem && el( 'p', { id: id + '-problem', className: 'mhba-auction-catalogue__error', role: 'alert' }, problem ),
			el(
				'div',
				{ className: 'mhba-auction-catalogue__actions' },
				el( 'button', { type: 'button', className: 'mhba-auction-catalogue__cancel', disabled: busy, onClick: stop }, __( 'Cancel', 'mhba-auction-tracker' ) ),
				el(
					'button',
					{ type: 'submit', className: 'mhba-auction-catalogue__save', disabled: busy },
					busy ? __( 'Saving…', 'mhba-auction-tracker' ) : __( 'Save title', 'mhba-auction-tracker' )
				)
			)
		);
	}

	/**
	 * The Packages view: every Package in the Event, with its Items.
	 *
	 * @param {Object}             props
	 * @param {Object}             props.packages From usePackages().
	 * @param {number|string|null} props.openItem The Item open in the form, if any.
	 * @param {Function}           props.onOpen   Called with the ID of an Item to open.
	 */
	function PackagesView( { packages, openItem, onOpen } ) {
		const { list, error, replace } = packages;
		const problem = error && el( 'p', { className: 'mhba-auction-catalogue__error', role: 'alert' }, error );
		if ( ! list ) {
			return problem || el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'Loading the Packages…', 'mhba-auction-tracker' ) );
		}
		if ( ! list.length ) {
			return problem || el( 'p', { className: 'mhba-auction-catalogue__message' }, __( 'No Packages in this Event yet. Every Item you add gets one.', 'mhba-auction-tracker' ) );
		}
		return el(
			wp.element.Fragment,
			null,
			problem,
			el(
				'ul',
				{ className: 'mhba-auction-catalogue__packages' },
				list.map( ( pack ) =>
					el(
						'li',
						{ key: pack.id, className: 'mhba-auction-catalogue__packages-package' },
						el(
							'div',
							{ className: 'mhba-auction-catalogue__packages-head' },
							el( 'span', { className: 'mhba-auction-catalogue__package' }, pack.label || '–' ),
							el( 'span', { className: 'mhba-auction-catalogue__value' }, money.format( pack.value ) ),
							el( Title, { pack, onRenamed: replace } )
						),
						el(
							'ul',
							{ className: 'mhba-auction-catalogue__packages-items' },
							pack.items.map( ( item ) =>
								el(
									'li',
									{ key: item.id },
									el(
										'button',
										{ type: 'button', 'aria-current': item.id === openItem ? 'true' : undefined, onClick: () => onOpen( item.id ) },
										el( 'span', { className: 'mhba-auction-catalogue__number' }, item.number ? '#' + item.number : '–' ),
										el( 'span', { className: 'mhba-auction-catalogue__packages-item-title' }, item.title ),
										el( 'span', { className: 'mhba-auction-catalogue__value' }, money.format( item.value ) )
									)
								)
							)
						)
					)
				)
			)
		);
	}

	window.mhbaAuction = Object.assign( window.mhbaAuction || {}, { usePackages, packageToSave, packageHint, PackageChoice, PackagesView } );
} )( window.wp );
