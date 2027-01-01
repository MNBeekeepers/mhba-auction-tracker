/**
 * This folder's local site in headless Chrome, logged in, with everything that
 * goes wrong on a page collected. Shared by npm run browse and the browser tests.
 */
const { execFileSync } = require( 'node:child_process' );
const path = require( 'node:path' );
const { chromium } = require( 'playwright-core' );
const { siteUrl } = require( './worktree-ports.cjs' );

/**
 * A logged-in cookie for the user, made by WordPress itself.
 *
 * @param {string} login       WordPress user login.
 * @param {string} environment 'development' or 'tests'.
 * @return {{name: string, value: string}} The cookie.
 */
function loginCookie( login, environment ) {
	const container = environment === 'tests' ? 'tests-cli' : 'cli';
	const php = `$u = get_user_by( 'login', ${ JSON.stringify( login ) } ); if ( $u ) { echo 'COOKIE', "\\t", LOGGED_IN_COOKIE, "\\t", wp_generate_auth_cookie( $u->ID, time() + HOUR_IN_SECONDS, 'logged_in' ); }`;
	let out;
	try {
		out = execFileSync( 'npx', [ 'wp-env', 'run', container, 'wp', 'eval', php ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } );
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

/**
 * Start Chrome, logged in to the local site.
 *
 * @param {Object} options
 * @param {string} options.user          WordPress login to browse as; no password is typed or stored.
 * @param {string} [options.environment] 'development', or 'tests' for the tests site.
 * @return {Promise<{open: Function, close: Function}>} open( path, { width } ) opens a page; close() ends Chrome.
 */
async function openSite( { user, environment = 'development' } ) {
	const url = await siteUrl( path.resolve( __dirname, '..' ), environment );
	const cookie = { ...loginCookie( user, environment ), domain: 'localhost', path: '/' };
	// GitHub's runners come with Chrome; elsewhere it's Playwright's own Chromium.
	const browser = await chromium.launch( process.env.CI ? { channel: 'chrome' } : {} ).catch( ( error ) => {
		throw /Executable doesn't exist/.test( error.message )
			? new Error( "Playwright's Chromium isn't installed. Run: npx playwright-core install chromium" )
			: error;
	} );

	/**
	 * @param {string}   pagePath           Path on the site, e.g. /auction/catalogue/.
	 * @param {Object}   [options]
	 * @param {number}   [options.width]    Viewport width in px.
	 * @param {string[]} [options.problems] Where to collect them; pass one to keep them when the page never opens.
	 * @return {Promise<{page: Object, problems: string[], checkSidewaysScroll: Function}>} The page, and
	 *   what went wrong on it so far: console errors, uncaught errors and failed requests.
	 */
	async function open( pagePath, { width = 1280, problems = [] } = {} ) {
		const context = await browser.newContext( { viewport: { width, height: 900 } } );
		await context.addCookies( [ cookie ] );
		const page = await context.newPage();
		page.on( 'console', ( m ) => m.type() === 'error' && problems.push( `console: ${ m.text() }` ) );
		page.on( 'pageerror', ( e ) => problems.push( `uncaught: ${ e.message }` ) );
		page.on( 'response', ( r ) => r.status() >= 400 && problems.push( `${ r.status() } ${ r.request().method() } ${ r.url() }` ) );
		page.on( 'requestfailed', ( r ) => problems.push( `failed ${ r.method() } ${ r.url() }: ${ r.failure()?.errorText }` ) );

		async function checkSidewaysScroll() {
			const { scrollWidth, clientWidth } = await page.evaluate( () => ( {
				scrollWidth: document.documentElement.scrollWidth,
				clientWidth: document.documentElement.clientWidth,
			} ) );
			if ( scrollWidth > clientWidth ) {
				problems.push( `sideways scroll at ${ width } px: ${ scrollWidth } > ${ clientWidth }` );
			}
		}

		await page.goto( url + pagePath, { waitUntil: 'networkidle' } );
		return { page, problems, checkSidewaysScroll };
	}

	return { open, close: () => browser.close() };
}

module.exports = { openSite };
