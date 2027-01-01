/**
 * The page checker behind npm run browse and the other browser tests
 * (bin/local-browser.cjs): that it reports what's wrong. Its sideways-scroll
 * check once measured nothing, so every page passed.
 */
const { test, before, after } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { openSite } = require( '../../bin/local-browser.cjs' );

let site;
before( async () => {
	site = await openSite( { user: 'demo-manager', environment: 'tests' } );
} );
after( () => site?.close() );

test( 'a page wider than the screen is reported, and one that fits is not', async () => {
	const { page, problems, checkSidewaysScroll } = await site.open( '/auction/', { width: 360 } );
	await checkSidewaysScroll();
	assert.deepEqual( problems, [] );

	await page.evaluate( () => document.body.insertAdjacentHTML( 'beforeend', '<div style="width: 500px">Wide</div>' ) );
	await checkSidewaysScroll();
	assert.deepEqual( problems, [ 'sideways scroll at 360 px: 500 > 360' ] );
} );

test( 'a script error, a console error and a refused request are reported', async () => {
	const { page, problems } = await site.open( '/auction/' );
	await page.evaluate( async () => {
		setTimeout( () => {
			throw new Error( 'fake script error' );
		} );
		window.console.error( 'fake console error' );
		await window.fetch( '/wp-json/no-such-route' );
	} );

	for ( const expected of [ 'uncaught: fake script error', 'console: fake console error', /^404 GET .*no-such-route/ ] ) {
		assert.ok( problems.some( ( p ) => ( expected.test ? expected.test( p ) : p === expected ) ), `${ expected } in ${ problems }` );
	}
} );
