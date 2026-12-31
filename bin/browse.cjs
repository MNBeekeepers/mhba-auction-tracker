#!/usr/bin/env node
/**
 * Open a page of the local site in headless Chrome, logged in, and report
 * what went wrong: console errors, uncaught errors, failed requests, and
 * sideways scroll. The agent's way to check a screen when the desktop
 * browser can't reach this folder's site (port 8888 in the main checkout; see npm run env:ports).
 *
 *   npm run browse -- /auction/catalogue/
 *   npm run browse -- /auction/catalogue/ --width=360 --user=<login>
 *   npm run browse -- /auction/catalogue/ --steps=path/to/demo.cjs
 *
 * --user    WordPress login to browse as (default admin); the login cookie
 *           comes from WP-CLI, so no password is typed or stored.
 * --width   viewport width in px (default 1280); also checks sideways scroll.
 * --steps   a module exporting async ( page ) => {}, run after the page loads:
 *           click through a ticket's demo and throw on a wrong result.
 *
 * Exits 0 when nothing went wrong, 1 otherwise.
 */
const path = require( 'node:path' );
const { openSite } = require( './local-browser.cjs' );

function parseArgs( argv ) {
	const args = { path: '/', user: 'admin', width: 1280, steps: '' };
	for ( const arg of argv ) {
		const match = arg.match( /^--(user|width|steps)=(.*)$/ );
		if ( match ) {
			args[ match[ 1 ] ] = match[ 1 ] === 'width' ? Number( match[ 2 ] ) : match[ 2 ];
		} else {
			args.path = arg;
		}
	}
	return args;
}

( async () => {
	const args = parseArgs( process.argv.slice( 2 ) );
	let problems = [];
	let site;
	try {
		site = await openSite( { user: args.user } );
		const opened = await site.open( args.path, { width: args.width } );
		problems = opened.problems;
		const { page } = opened;
		if ( args.steps ) {
			await require( path.resolve( args.steps ) )( page );
			await page.waitForLoadState( 'networkidle' );
		}
		await opened.checkSidewaysScroll();
		console.log( `${ page.url() } as ${ args.user } at ${ args.width } px: "${ await page.title() }"` );
	} catch ( e ) {
		problems.push( `error: ${ e.message.split( '\n' )[ 0 ] }` );
	} finally {
		await site?.close();
	}
	console.log( problems.length ? problems.join( '\n' ) : 'No problems.' );
	process.exit( problems.length ? 1 : 0 );
} )();
