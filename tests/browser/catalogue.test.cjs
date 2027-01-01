/**
 * The catalogue page's main flows, clicked through as an Auction manager
 * (npm run test:browser). They cover what the scripts in blocks/catalogue/ do
 * by themselves: what they send, and what they show while they wait. The rules
 * live in PHP and are tested there.
 *
 * Each test makes its own Event, so none depends on another or on the seed's
 * Items. All data is fake.
 */
const { test, before, after } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { openSite } = require( '../../bin/local-browser.cjs' );

const PHONE = 360;
const LAPTOP = 1280;
const ITEMS = '/wp/v2/mhba_auction_item';
const EVENTS = '/wp/v2/mhba_auction_event';
const CURRENT_EVENT = '/mhba-auction/v1/current-event';
const run = Date.now();

let site;
before( async () => {
	site = await openSite( { user: 'demo-manager', environment: 'tests' } );
} );
after( () => site?.close() );

/**
 * A REST request, made as the page's own user. The page isn't told, so it
 * also stands for another manager working at the same time.
 */
function rest( page, route, data ) {
	return page.evaluate( ( request ) => window.wp.apiFetch( request ), { path: route, data, method: data ? 'POST' : 'GET' } );
}

async function addEvent( page, name ) {
	return ( await rest( page, EVENTS, { name: `${ name } ${ run }` } ) ).id;
}

/**
 * Open the catalogue on a new Event, made current, holding these Items.
 *
 * @param {string}   name    The Event's name.
 * @param {Object}   options
 * @param {number}   options.width
 * @param {Object[]} [options.items] Each { title, donor, quantity }.
 */
async function openCatalogue( name, { width, items = [] } ) {
	const opened = await site.open( '/auction/catalogue/', { width } );
	const { page } = opened;
	page.setDefaultTimeout( 10000 ); // A step that never comes fails in 10 s, not 30.
	const eventId = await addEvent( page, name );
	await rest( page, CURRENT_EVENT, { id: eventId } );
	for ( const { title, donor = '', quantity = 1 } of items ) {
		await rest( page, ITEMS, {
			title,
			status: 'publish',
			mhba_auction_event: [ eventId ],
			mhba_auction_new_donor_name: donor,
			meta: { mhba_auction_quantity: quantity },
		} );
	}
	await page.reload( { waitUntil: 'networkidle' } );
	return { ...opened, eventId, form: page.locator( '.mhba-auction-catalogue__form' ) };
}

/** The page had no errors, no refused requests and no sideways scroll. */
async function assertNoProblems( { problems, checkSidewaysScroll } ) {
	await checkSidewaysScroll();
	assert.deepEqual( problems, [] );
}

function itemRow( page, title ) {
	return page.locator( '.mhba-auction-catalogue__item', { hasText: title } );
}

/** Hold every POST to a matching address until the returned function is called. */
async function hold( page, matches ) {
	let release;
	const released = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route( ( url ) => matches( decodeURIComponent( url.href ) ), async ( route ) => {
		if ( route.request().method() === 'POST' ) {
			await released;
		}
		await route.continue();
	} );
	return release;
}

test( 'add an Item with a photo and a new Donor, on a phone', async () => {
	const opened = await openCatalogue( 'Add', { width: PHONE } );
	const { page, form } = opened;
	const donor = `Brød & Honning ${ run }`;

	await page.getByRole( 'button', { name: '+ Add Item' } ).click();
	await form.getByLabel( 'Description' ).fill( 'Blåbær & honey jar' );
	await form.locator( 'input[type=file]' ).first().setInputFiles( { name: 'jar.png', mimeType: 'image/png', buffer: await page.screenshot() } );
	await form.getByAltText( "The Item's photo" ).waitFor();
	await form.getByLabel( 'Donor' ).fill( donor );
	await form.getByText( `New Donor ‘${ donor }’ will be created when you save.` ).waitFor();
	await form.getByRole( 'button', { name: 'Save Item' } ).click();
	await form.getByText( 'Saved.' ).waitFor();
	await form.getByRole( 'heading', { name: 'Item #1' } ).waitFor();

	await form.getByRole( 'button', { name: '← Items' } ).click();
	await page.reload( { waitUntil: 'networkidle' } );
	const row = itemRow( page, 'Blåbær & honey jar' );
	assert.match( await row.innerText(), /#1/ );
	assert.ok( ( await row.innerText() ).includes( donor ) );
	assert.equal( await row.locator( 'img' ).count(), 1 );
	await assertNoProblems( opened );
} );

test( 'edit an Item: nothing can be typed while it saves, so "Saved." is true', async () => {
	const opened = await openCatalogue( 'Edit', { width: LAPTOP, items: [ { title: 'Smoker' } ] } );
	const { page, form } = opened;
	const location = form.getByLabel( 'Where the Item is now' );

	await itemRow( page, 'Smoker' ).click();
	await location.fill( 'Shed' );
	const release = await hold( page, ( url ) => url.includes( `${ ITEMS }/` ) );
	await location.press( 'Enter' );
	await form.getByRole( 'button', { name: 'Saving…' } ).waitFor();
	await page.keyboard.type( ' and more' );
	assert.equal( await location.isDisabled(), true );
	assert.equal( await form.getByLabel( 'Description' ).isDisabled(), true );
	release();

	await form.getByText( 'Saved.' ).waitFor();
	assert.equal( await location.isEnabled(), true );
	assert.equal( await location.inputValue(), 'Shed' );
	await page.reload( { waitUntil: 'networkidle' } );
	assert.equal( await location.inputValue(), 'Shed' );
	await assertNoProblems( opened );
} );

test( 'put an Item into a Package, rename the Package, and take the Item out again', async () => {
	const opened = await openCatalogue( 'Packages', { width: LAPTOP, items: [ { title: 'Extractor' }, { title: 'Hive tool' } ] } );
	const { page, form } = opened;
	const packages = page.locator( '.mhba-auction-catalogue__packages > li' );
	const save = async () => {
		await form.getByRole( 'button', { name: 'Save Item' } ).click();
		await form.getByText( 'Saved.' ).waitFor();
	};

	await itemRow( page, 'Hive tool' ).click();
	await form.getByLabel( 'Package' ).selectOption( { label: 'P1 · Extractor' } );
	await save();

	await page.getByRole( 'button', { name: 'Packages', exact: true } ).click();
	const pack = packages.filter( { hasText: 'P1' } );
	await pack.getByText( 'Hive tool' ).waitFor();
	assert.equal( await packages.count(), 1 );
	await pack.getByRole( 'button', { name: 'Rename' } ).click();
	await pack.getByLabel( 'Package title' ).fill( 'Starter kit' );
	await pack.getByRole( 'button', { name: 'Save title' } ).click();
	await pack.getByRole( 'heading', { name: 'Starter kit' } ).waitFor();

	await form.getByLabel( 'Package' ).selectOption( { label: 'Its own Package' } );
	await save();
	await packages.nth( 1 ).getByText( 'Hive tool' ).first().waitFor();
	assert.equal( await packages.count(), 2 );
	await assertNoProblems( opened );
} );

test( 'import a CSV: problem rows and Likely duplicates are skipped, unless chosen', async () => {
	const opened = await openCatalogue( 'Import', {
		width: PHONE,
		items: [
			{ title: 'Hand-poured beeswax candles', donor: 'Example Apiary', quantity: 6 },
			{ title: 'Mead-making class', donor: 'Café Zoë' },
		],
	} );
	const { page } = opened;
	const section = page.locator( '.mhba-auction-catalogue__import' );

	await section.getByRole( 'button', { name: 'Import from a spreadsheet' } ).click();
	await section.getByLabel( 'CSV file' ).setInputFiles( path.join( __dirname, '../fixtures/item-import-duplicates.csv' ) );
	await section.getByRole( 'button', { name: 'Check the file' } ).click();
	await section.getByText( '1 row has a problem and will be skipped' ).waitFor();
	await section.getByText( '4 rows are likely duplicates' ).waitFor();
	await section.getByText( 'Looks like Item #1: Hand-poured beeswax candles' ).waitFor();
	assert.equal( await section.locator( '.mhba-auction-catalogue__import-problems li' ).count(), 1, 'The problem row says why.' );
	await section.getByRole( 'button', { name: 'Add 4 Items' } ).waitFor();
	assert.equal( await page.locator( '.mhba-auction-catalogue__item' ).count(), 2, 'The preview saves nothing.' );

	await section.getByLabel( 'Import anyway: row 5' ).check();
	await section.getByRole( 'button', { name: 'Add 5 Items' } ).click();
	await section.getByText( `5 Items added to Import ${ run }.` ).waitFor();
	await itemRow( page, 'Carved demo dipper' ).waitFor();
	assert.equal( await page.locator( '.mhba-auction-catalogue__item' ).count(), 7 );
	await assertNoProblems( opened );
} );

test( 'a new Item goes into the Event the page shows, whichever is current by then', async () => {
	const opened = await openCatalogue( 'Shown', { width: LAPTOP } );
	const { page, form, eventId } = opened;

	await rest( page, CURRENT_EVENT, { id: await addEvent( page, 'Made current elsewhere' ) } );
	await page.getByRole( 'button', { name: '+ Add Item' } ).click();
	await form.getByLabel( 'Description' ).fill( 'Veil' );
	await form.getByRole( 'button', { name: 'Save Item' } ).click();
	await form.getByText( 'Saved.' ).waitFor();

	const inEvent = await rest( page, `${ ITEMS }?mhba_auction_event=${ eventId }` );
	assert.equal( inEvent.length, 1 );
	await assertNoProblems( opened );
} );

test( 'the import follows a Current Event changed while a file is being checked', async () => {
	const opened = await openCatalogue( 'Before', { width: LAPTOP } );
	const { page } = opened;
	const next = await addEvent( page, 'After' );
	const section = page.locator( '.mhba-auction-catalogue__import' );

	await section.getByRole( 'button', { name: 'Import from a spreadsheet' } ).click();
	await section.getByLabel( 'CSV file' ).setInputFiles( path.join( __dirname, '../fixtures/item-import.csv' ) );
	const release = await hold( page, ( url ) => url.includes( '/item-import/preview' ) );
	await section.getByRole( 'button', { name: 'Check the file' } ).click();
	await section.getByRole( 'button', { name: 'Checking…' } ).waitFor();
	await page.getByRole( 'button', { name: 'Change Event' } ).click();
	await page.locator( '.mhba-auction-catalogue__event-row', { hasText: `After ${ run }` } ).getByRole( 'button', { name: 'Make current' } ).click();
	await page.getByText( `Showing: After ${ run }` ).first().waitFor();
	release();

	await section.getByText( `The Current Event is now After ${ run }` ).waitFor();
	assert.equal( await section.getByLabel( 'Add the Items to' ).inputValue(), String( next ) );
	assert.equal( await section.getByRole( 'button', { name: /^Add \d/ } ).count(), 0, 'The old preview is gone.' );
	await section.getByRole( 'button', { name: 'Check the file' } ).click();
	await section.getByRole( 'button', { name: 'Add 5 Items' } ).click();
	await section.getByText( `5 Items added to After ${ run }.` ).waitFor();
	assert.equal( ( await rest( page, `${ ITEMS }?mhba_auction_event=${ next }` ) ).length, 5 );
	await assertNoProblems( opened );
} );
