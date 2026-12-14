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
const { execFileSync } = require( 'node:child_process' );
const path = require( 'node:path' );
const { chromium } = require( 'playwright-core' );
const { siteUrl } = require( './worktree-ports.cjs' );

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

/**
 * A logged-in cookie for the user, made by WordPress itself.
 *
 * @param {string} login WordPress user login.
 * @return {{name: string, value: string}} The cookie.
 */
function loginCookie( login ) {
	const php = `$u = get_user_by( 'login', ${ JSON.stringify( login ) } ); if ( $u ) { echo 'COOKIE', "\\t", LOGGED_IN_COOKIE, "\\t", wp_generate_auth_cookie( $u->ID, time() + HOUR_IN_SECONDS, 'logged_in' ); }`;
	let out;
	try {
		out = execFileSync( 'npx', [ 'wp-env', 'run', 'cli', 'wp', 'eval', php ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	} catch {
		throw new Error( 'WP-CLI failed. Is the local site running? Try: npm run env:start' );
	}
	const line = out.split( '\n' ).find( ( l ) => l.startsWith( 'COOKIE\t' ) );
	if ( ! line ) {
		throw new Error( `No WordPress user "${ login }" on the local site.` );
	}
	const [ , name, value ] = line.split( '\t' );
	return { name, value };
}

( async () => {
	const args = parseArgs( process.argv.slice( 2 ) );
	const problems = [];
	const browser = await chromium.launch();
	try {
		const context = await browser.newContext( { viewport: { width: args.width, height: 900 } } );
		await context.addCookies( [ { ...loginCookie( args.user ), domain: 'localhost', path: '/' } ] );
		const page = await context.newPage();
		page.on( 'console', ( m ) => m.type() === 'error' && problems.push( `console: ${ m.text() }` ) );
		page.on( 'pageerror', ( e ) => problems.push( `uncaught: ${ e.message }` ) );
		page.on( 'response', ( r ) => r.status() >= 400 && problems.push( `${ r.status() } ${ r.request().method() } ${ r.url() }` ) );
		page.on( 'requestfailed', ( r ) => problems.push( `failed ${ r.method() } ${ r.url() }: ${ r.failure()?.errorText }` ) );

		await page.goto( ( await siteUrl( path.resolve( __dirname, '..' ) ) ) + args.path, { waitUntil: 'networkidle' } );
		if ( args.steps ) {
			await require( path.resolve( args.steps ) )( page );
			await page.waitForLoadState( 'networkidle' );
		}
		const { scrollWidth, clientWidth } = await page.evaluate( () => document.documentElement );
		if ( scrollWidth > clientWidth ) {
			problems.push( `sideways scroll at ${ args.width } px: ${ scrollWidth } > ${ clientWidth }` );
		}
		console.log( `${ page.url() } as ${ args.user } at ${ args.width } px: "${ await page.title() }"` );
	} catch ( e ) {
		problems.push( `error: ${ e.message.split( '\n' )[ 0 ] }` );
	} finally {
		await browser.close();
	}
	console.log( problems.length ? problems.join( '\n' ) : 'No problems.' );
	process.exit( problems.length ? 1 : 0 );
} )();
