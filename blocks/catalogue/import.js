/**
 * The import section of the catalogue page: choose a CSV, see what it would
 * add, then add those Items. view.js shows it (window.mhbaAuction.ItemImport).
 *
 * The server reads the file and judges every row (see
 * MHBA_Auction_REST_Item_Import_Controller). The rows it returns are sent
 * back to be added a few at a time, so no request runs long on a small
 * server and the screen can say how far it has got.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, useRef } = wp.element;
	const { __, _n, sprintf } = wp.i18n;

	const PREVIEW_ROUTE = '/mhba-auction/v1/item-import/preview';
	const CONFIRM_ROUTE = '/mhba-auction/v1/item-import/confirm';

	const money = new Intl.NumberFormat( 'en-US', { style: 'currency', currency: 'USD' } );

	const STATUS_LABELS = {
		pledged: __( 'Pledged', 'mhba-auction-tracker' ),
		received: __( 'Received', 'mhba-auction-tracker' ),
	};

	/**
	 * Row numbers as people write them: 3, 5–9, 12.
	 *
	 * @param {number[]} numbers In ascending order.
	 */
	function ranges( numbers ) {
		const runs = [];
		numbers.forEach( ( n ) => {
			const run = runs[ runs.length - 1 ];
			if ( run && run[ 1 ] === n - 1 ) {
				run[ 1 ] = n;
			} else {
				runs.push( [ n, n ] );
			}
		} );
		return runs.map( ( [ from, to ] ) => ( from === to ? String( from ) : from + '–' + to ) ).join( ', ' );
	}

	/**
	 * Whether a failed request certainly saved nothing: the server refused it
	 * (4xx) before starting. A lost connection or a server error may have
	 * come after some of the rows were saved.
	 *
	 * @param {Object} error What apiFetch rejected with.
	 */
	function wasRefused( error ) {
		const status = error && error.data && error.data.status;
		return status >= 400 && status < 500;
	}

	function messageOf( error ) {
		return ( error && error.message ) || __( 'Something went wrong. Please try again.', 'mhba-auction-tracker' );
	}

	/**
	 * What the file should look like, from the server's one list of columns,
	 * and what counts as a likely duplicate.
	 *
	 * @param {Object} props
	 * @param {Object} props.config See MHBA_Auction_Catalogue_Block::import_config().
	 */
	function Layout( { config } ) {
		return el(
			'details',
			{ className: 'mhba-auction-catalogue__import-layout' },
			el( 'summary', null, __( 'What the file should look like, and what counts as a duplicate', 'mhba-auction-tracker' ) ),
			el(
				'p',
				null,
				__( 'A spreadsheet saved as CSV, with these headings in the first row, in any order. Any other column is ignored. The import only adds Items; it never changes or deletes one.', 'mhba-auction-tracker' ),
				' ',
				config.limits
			),
			el(
				'dl',
				null,
				config.columns.map( ( { headings, hint } ) => [
					el( 'dt', { key: headings[ 0 ] }, headings.join( __( ' or ', 'mhba-auction-tracker' ) ) ),
					el( 'dd', { key: headings[ 0 ] + '-hint' }, hint ),
				] )
			),
			el( 'h3', null, __( 'Likely duplicates', 'mhba-auction-tracker' ) ),
			el( 'p', null, config.duplicates )
		);
	}

	/**
	 * What a likely duplicate matches, in words.
	 *
	 * @param {Object} match The row's duplicate_of: an Item's number or an earlier row's, and its description.
	 */
	function matchText( match ) {
		return match.row
			? sprintf(
				/* translators: 1: row number in the spreadsheet, 2: that row's description. */
				__( 'Looks like row %1$d of this file: %2$s', 'mhba-auction-tracker' ),
				match.row,
				match.description
			)
			: sprintf(
				/* translators: 1: Item number, 2: that Item's description. */
				__( 'Looks like Item #%1$d: %2$s', 'mhba-auction-tracker' ),
				match.number,
				match.description
			);
	}

	/**
	 * One row of the file: what will be added, or why it won't be.
	 *
	 * @param {Object}   props
	 * @param {Object}   props.row      A row of the preview.
	 * @param {Object}   [props.choice] For a likely duplicate that can still be chosen: { chosen, disabled, onChange }.
	 */
	function ImportRow( { row, choice } ) {
		const { item, problems } = row;
		const value = Number( item.estimated_value );
		const facts = [
			item.donor || __( 'Anonymous', 'mhba-auction-tracker' ),
			row.new_donor && el( 'span', { className: 'mhba-auction-catalogue__import-new' }, __( 'New Donor', 'mhba-auction-tracker' ) ),
			'1' !== item.quantity && '× ' + item.quantity,
			STATUS_LABELS[ item.status ] || item.status,
			item.location,
		].filter( Boolean );
		return el(
			'li',
			{ className: 'mhba-auction-catalogue__import-row' },
			el( 'span', { className: 'mhba-auction-catalogue__import-number' }, sprintf( /* translators: %d: row number in the spreadsheet. */ __( 'Row %d', 'mhba-auction-tracker' ), row.row ) ),
			el( 'span', { className: 'mhba-auction-catalogue__import-title' }, item.description || __( '(no description)', 'mhba-auction-tracker' ) ),
			el( 'span', { className: 'mhba-auction-catalogue__import-value' }, Number.isNaN( value ) ? item.estimated_value : money.format( value ) ),
			el(
				'span',
				{ className: 'mhba-auction-catalogue__import-facts' },
				facts.map( ( fact, i ) => el( 'span', { key: i }, fact ) )
			),
			problems.length > 0 &&
				el(
					'ul',
					{ className: 'mhba-auction-catalogue__import-problems' },
					problems.map( ( problem ) => el( 'li', { key: problem }, problem ) )
				),
			row.duplicate_of && el( 'span', { className: 'mhba-auction-catalogue__import-match' }, matchText( row.duplicate_of ) ),
			choice &&
				el(
					'label',
					{ className: 'mhba-auction-catalogue__import-anyway' },
					el( 'input', {
						type: 'checkbox',
						checked: choice.chosen,
						disabled: choice.disabled,
						onChange: choice.onChange,
						'aria-label': sprintf( /* translators: %d: row number in the spreadsheet. */ __( 'Import anyway: row %d', 'mhba-auction-tracker' ), row.row ),
					} ),
					__( 'Import anyway', 'mhba-auction-tracker' )
				)
		);
	}

	/**
	 * @param {Object}   props
	 * @param {string}   props.title
	 * @param {Object[]} props.rows
	 * @param {Function} [props.choiceFor] Gives a row its choice (see ImportRow).
	 */
	function RowList( { title, rows, choiceFor } ) {
		return (
			rows.length > 0 &&
			el(
				'div',
				{ className: 'mhba-auction-catalogue__import-list' },
				el( 'h3', null, title ),
				el(
					'ul',
					{ className: 'mhba-auction-catalogue__import-rows' },
					rows.map( ( row ) => el( ImportRow, { key: row.row, row, choice: choiceFor && choiceFor( row ) } ) )
				)
			)
		);
	}

	/**
	 * How the import ended: how many Items were added, and which rows weren't.
	 *
	 * @param {Object} props
	 * @param {Object} props.result Set by add() below.
	 */
	function Result( { result } ) {
		const { added, eventName, skipped, duplicates, failure, unsure, left } = result;
		return el(
			'div',
			{ className: 'mhba-auction-catalogue__import-result', role: failure ? 'alert' : 'status' },
			el(
				'p',
				{ className: 'mhba-auction-catalogue__' + ( failure ? 'import-count' : 'saved' ) },
				sprintf(
					/* translators: 1: number of Items, 2: the Event's name. */
					_n( '%1$d Item added to %2$s.', '%1$d Items added to %2$s.', added, 'mhba-auction-tracker' ),
					added,
					eventName
				)
			),
			failure && el( 'p', { className: 'mhba-auction-catalogue__error' }, __( 'The import stopped before the end:', 'mhba-auction-tracker' ), ' ', failure ),
			unsure.length > 0 &&
				el(
					'p',
					{ className: 'mhba-auction-catalogue__error' },
					sprintf(
						/* translators: %s: row numbers. */
						__( 'Rows that may or may not have been added: %s.', 'mhba-auction-tracker' ),
						ranges( unsure )
					)
				),
			left.length > 0 &&
				el(
					'p',
					{ className: 'mhba-auction-catalogue__error' },
					sprintf( /* translators: %s: row numbers. */ __( 'Rows not added: %s.', 'mhba-auction-tracker' ), ranges( left ) )
				),
			failure &&
				el( 'p', null, __( 'You can import the same file again. Rows that were added will be marked as likely duplicates and skipped.', 'mhba-auction-tracker' ) ),
			el( RowList, { title: __( 'Skipped, because of a problem', 'mhba-auction-tracker' ), rows: skipped } ),
			el( RowList, { title: __( 'Skipped, because they look like duplicates', 'mhba-auction-tracker' ), rows: duplicates } )
		);
	}

	/**
	 * The import section: a button that opens it, and its steps.
	 *
	 * @param {Object}   props
	 * @param {Object}   props.current     The Current Event, { id, name }.
	 * @param {Object}   props.config      The columns and limits, from the server.
	 * @param {Function} props.fetchEvents Gets every Event, as [ { id, name } ].
	 * @param {Function} props.onAdded     Called once Items have been added.
	 */
	function ItemImport( { current, config, fetchEvents, onAdded } ) {
		const [ open, setOpen ] = useState( false );
		const [ events, setEvents ] = useState( [ current ] );
		const [ eventId, setEventId ] = useState( current.id );
		const [ followed, setFollowed ] = useState( current.id ); // The last Current Event the choice was set to.
		const [ file, setFile ] = useState( null );
		const [ preview, setPreview ] = useState( null );
		const [ anyway, setAnyway ] = useState( [] ); // The row numbers of likely duplicates to import anyway.
		const [ error, setError ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ progress, setProgress ] = useState( null ); // { done, total } while adding.
		const [ result, setResult ] = useState( null );
		const input = useRef( null );
		const outcome = useRef( null );

		// The preview is of one file for one Event: changing either starts again.
		function startAgain() {
			setPreview( null );
			setAnyway( [] );
			setError( '' );
			setResult( null );
		}

		// The Events panel may have changed the Current Event, or added one.
		useEffect( () => {
			if ( ! open ) {
				return;
			}
			fetchEvents().then( setEvents, () => {} ); // Without the list, the Current Event is still there to choose.
		}, [ open, followed ] );
		// A new Current Event becomes the choice, once a check or an import under way
		// has ended. A preview is of the old Event, so the file has to be checked again.
		useEffect( () => {
			if ( busy || current.id === followed ) {
				return;
			}
			setFollowed( current.id );
			if ( current.id === eventId ) {
				return;
			}
			setEvents( ( list ) => ( list.some( ( event ) => event.id === current.id ) ? list : [ current, ...list ] ) );
			setEventId( current.id );
			if ( preview ) {
				startAgain();
				setError(
					sprintf(
						/* translators: %s: the Current Event's name. */
						__( 'The Current Event is now %s. Check the file again to add its Items there, or choose another Event.', 'mhba-auction-tracker' ),
						current.name
					)
				);
			}
		}, [ current.id, busy ] );

		// Leaving the page part-way would leave some rows not added.
		const adding = progress !== null;
		useEffect( () => {
			if ( ! adding ) {
				return;
			}
			const warn = ( e ) => e.preventDefault();
			window.addEventListener( 'beforeunload', warn );
			return () => window.removeEventListener( 'beforeunload', warn );
		}, [ adding ] );

		// Bring the preview or the result into view, for the eye and for a screen reader.
		useEffect( () => {
			if ( ( preview || result ) && outcome.current ) {
				outcome.current.focus( { preventScroll: true } );
				outcome.current.scrollIntoView( { block: 'nearest' } );
			}
		}, [ preview, result ] );

		function check( e ) {
			e.preventDefault();
			startAgain();
			if ( ! file ) {
				setError( __( 'Please choose a CSV file.', 'mhba-auction-tracker' ) );
				return;
			}
			if ( file.size > config.maxBytes ) {
				setError( config.tooLarge ); // The web server may refuse it before the plugin can say why.
				return;
			}
			const body = new FormData();
			body.append( 'file', file );
			body.append( 'event', eventId );
			setBusy( true );
			wp.apiFetch( { path: PREVIEW_ROUTE, method: 'POST', body } )
				.then( setPreview, ( err ) => setError( messageOf( err ) ) )
				.finally( () => setBusy( false ) );
		}

		async function add() {
			const rows = toAdd;
			const byNumber = new Map( rows.map( ( row ) => [ row.row, row ] ) );
			const skipped = [ ...bad ];
			const duplicates = flagged.filter( ( row ) => ! anyway.includes( row.row ) );
			let added = 0;
			let done = 0;
			let failure = '';
			let unsure = [];
			setBusy( true );
			setProgress( { done, total: rows.length } );
			while ( done < rows.length ) {
				const batch = rows.slice( done, done + config.batch );
				try {
					const answer = await wp.apiFetch( {
						path: CONFIRM_ROUTE,
						method: 'POST',
						data: { event: eventId, rows: batch.map( ( { row, item } ) => ( { row, item, import_anyway: anyway.includes( row ) } ) ) },
					} );
					added += answer.added.length;
					answer.skipped.forEach( ( { row, problems } ) => skipped.push( { ...byNumber.get( row ), problems } ) );
					// One the preview didn't flag: somebody added an Item like it since.
					answer.duplicates.forEach( ( { row, duplicate_of } ) => duplicates.push( { ...byNumber.get( row ), duplicate_of } ) );
				} catch ( err ) {
					failure = messageOf( err );
					if ( ! wasRefused( err ) ) {
						unsure = batch.map( ( { row } ) => row );
						done += batch.length;
					}
					break;
				}
				done += batch.length;
				setProgress( { done, total: rows.length } );
			}
			setResult( {
				added,
				eventName: ( events.find( ( event ) => event.id === eventId ) || current ).name,
				skipped: skipped.sort( ( a, b ) => a.row - b.row ),
				duplicates: duplicates.sort( ( a, b ) => a.row - b.row ),
				failure,
				unsure,
				left: rows.slice( done ).map( ( { row } ) => row ),
			} );
			setPreview( null );
			setProgress( null );
			setBusy( false );
			setFile( null );
			if ( input.current ) {
				input.current.value = '';
			}
			onAdded();
		}

		const previewed = preview ? preview.rows : [];
		const bad = previewed.filter( ( row ) => row.problems.length );
		const flagged = previewed.filter( ( row ) => row.duplicate_of );
		const good = previewed.filter( ( row ) => ! row.problems.length && ! row.duplicate_of );
		const toAdd = previewed.filter( ( row ) => ! row.problems.length && ( ! row.duplicate_of || anyway.includes( row.row ) ) );

		function choiceFor( { row } ) {
			const chosen = anyway.includes( row );
			return {
				chosen,
				disabled: busy,
				onChange: () => setAnyway( chosen ? anyway.filter( ( number ) => number !== row ) : [ ...anyway, row ] ),
			};
		}

		return el(
			'section',
			{ className: 'mhba-auction-catalogue__import', 'aria-label': __( 'Import Items', 'mhba-auction-tracker' ) },
			el(
				'button',
				{ type: 'button', className: 'mhba-auction-catalogue__import-toggle', 'aria-expanded': open, disabled: adding, onClick: () => setOpen( ! open ) },
				open ? __( 'Close import', 'mhba-auction-tracker' ) : __( 'Import from a spreadsheet', 'mhba-auction-tracker' )
			),
			open &&
				el(
					'div',
					{ className: 'mhba-auction-catalogue__import-panel' },
					el( Layout, { config } ),
					el(
						'form',
						{ className: 'mhba-auction-catalogue__import-form', onSubmit: check },
						el(
							'label',
							null,
							__( 'CSV file', 'mhba-auction-tracker' ),
							el( 'input', {
								ref: input,
								type: 'file',
								accept: '.csv,text/csv',
								disabled: busy,
								onChange: ( e ) => {
									setFile( e.target.files[ 0 ] || null );
									startAgain();
								},
							} )
						),
						el(
							'label',
							null,
							__( 'Add the Items to', 'mhba-auction-tracker' ),
							el(
								'select',
								{
									value: eventId,
									disabled: busy,
									onChange: ( e ) => {
										setEventId( Number( e.target.value ) );
										startAgain();
									},
								},
								events.map( ( event ) => el( 'option', { key: event.id, value: event.id }, event.name ) )
							)
						),
						el(
							'button',
							{ type: 'submit', className: 'mhba-auction-catalogue__import-check', disabled: busy },
							busy && ! adding ? __( 'Checking…', 'mhba-auction-tracker' ) : __( 'Check the file', 'mhba-auction-tracker' )
						),
						error && el( 'p', { className: 'mhba-auction-catalogue__error', role: 'alert' }, error )
					),
					preview &&
						el(
							'div',
							{ ref: outcome, tabIndex: -1, className: 'mhba-auction-catalogue__import-preview' },
							el(
								'p',
								{ role: 'status' },
								__( 'Nothing has been saved yet.', 'mhba-auction-tracker' ),
								' ',
								preview.ignored.length > 0 &&
									sprintf( /* translators: %s: column headings. */ __( 'Columns ignored: %s.', 'mhba-auction-tracker' ), preview.ignored.join( ', ' ) )
							),
							el( RowList, {
								title: sprintf(
									/* translators: %d: number of rows. */
									_n( '%d row has a problem and will be skipped', '%d rows have a problem and will be skipped', bad.length, 'mhba-auction-tracker' ),
									bad.length
								),
								rows: bad,
							} ),
							el( RowList, {
								title: sprintf(
									/* translators: %d: number of rows. */
									_n(
										'%d row looks like a duplicate and will be skipped, unless you choose to import it anyway',
										'%d rows look like duplicates and will be skipped, unless you choose to import them anyway',
										flagged.length,
										'mhba-auction-tracker'
									),
									flagged.length
								),
								rows: flagged,
								choiceFor,
							} ),
							el( RowList, {
								title: sprintf( /* translators: %d: number of Items. */ _n( '%d Item to add', '%d Items to add', good.length, 'mhba-auction-tracker' ), good.length ),
								rows: good,
							} ),
							good.length + flagged.length === 0 && el( 'p', null, __( 'No row can be added. Correct the file and check it again.', 'mhba-auction-tracker' ) ),
							flagged.length > 0 && toAdd.length === 0 && el( 'p', null, __( 'There’s nothing else in this file to add.', 'mhba-auction-tracker' ) ),
							el(
								'div',
								{ className: 'mhba-auction-catalogue__import-actions' },
								el( 'button', { type: 'button', disabled: busy, onClick: startAgain }, __( 'Cancel', 'mhba-auction-tracker' ) ),
								toAdd.length > 0 &&
									el(
										'button',
										{ type: 'button', className: 'mhba-auction-catalogue__import-add', disabled: busy, onClick: add },
										sprintf( /* translators: %d: number of Items. */ _n( 'Add %d Item', 'Add %d Items', toAdd.length, 'mhba-auction-tracker' ), toAdd.length )
									)
							),
							progress &&
								el(
									'p',
									{ role: 'status' },
									el( 'progress', { value: progress.done, max: progress.total, 'aria-hidden': true } ),
									' ',
									sprintf(
										/* translators: 1: rows done, 2: rows in all. */
										__( '%1$d of %2$d rows done. Keep this page open.', 'mhba-auction-tracker' ),
										progress.done,
										progress.total
									)
								)
						),
					result && el( 'div', { ref: outcome, tabIndex: -1 }, el( Result, { result } ) )
				)
		);
	}

	window.mhbaAuction = Object.assign( window.mhbaAuction || {}, { ItemImport } );
} )( window.wp );
