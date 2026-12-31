#!/usr/bin/env node
/**
 * Give this folder its own wp-env ports (npm run env:ports), so several Worktrees and the
 * main checkout can run wp-env at once (#60).
 */

const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const net = require( 'node:net' );
const path = require( 'node:path' );

// wp-env reads this git-ignored file over .wp-env.json.
const OVERRIDE = '.wp-env.override.json';
const DEFAULT_PORTS = { port: 8888, testsPort: 8889 };
const FIRST_WORKTREE_PORT = 8890;
const LAST_WORKTREE_PORT = 8998;
// How long env:ports waits for another Worktree's lock, when a lock counts as left by a crash,
// and how often it looks again.
const LOCK_WAIT_MS = 30_000;
const STALE_LOCK_MS = 60_000;
const LOCK_RETRY_MS = 200;

/**
 * The ports a folder's override sets, or null when it has none (or can't be read).
 *
 * @param {string} folder A checkout of the repo.
 * @return {{port: number, testsPort: number}|null} Its ports.
 */
function readOverride( folder ) {
	try {
		const { port, testsPort } = JSON.parse( fs.readFileSync( path.join( folder, OVERRIDE ), 'utf8' ) );
		return Number.isInteger( port ) && Number.isInteger( testsPort ) ? { port, testsPort } : null;
	} catch {
		return null;
	}
}

/**
 * The folder's wp-env ports, writing a pair for a Worktree the first time.
 *
 * @param {Object}   options
 * @param {string}   options.folder       The folder wp-env runs in.
 * @param {boolean}  options.isMain       True for the main checkout.
 * @param {string[]} options.otherFolders The repo's other Worktrees and main checkout.
 * @param {Function} options.isBusy       async ( port ) => true when something listens on it.
 * @return {Promise<{port: number, testsPort: number}>} The folder's ports.
 */
async function ensurePorts( { folder, isMain, otherFolders, isBusy } ) {
	if ( isMain ) {
		return DEFAULT_PORTS;
	}
	const own = readOverride( folder );
	if ( own ) {
		return own;
	}
	const claimed = otherFolders.flatMap( ( other ) => {
		const ports = readOverride( other );
		return ports ? [ ports.port, ports.testsPort ] : [];
	} );
	const isTaken = async ( candidate ) => claimed.includes( candidate ) || ( await isBusy( candidate ) );
	let port = FIRST_WORKTREE_PORT;
	while ( ( await isTaken( port ) ) || ( await isTaken( port + 1 ) ) ) {
		port += 2;
		if ( port > LAST_WORKTREE_PORT ) {
			throw new Error( `No free pair of ports from ${ FIRST_WORKTREE_PORT } to ${ LAST_WORKTREE_PORT }.` );
		}
	}
	const ports = { port, testsPort: port + 1 };
	fs.writeFileSync( path.join( folder, OVERRIDE ), JSON.stringify( ports, null, '\t' ) + '\n' );
	return ports;
}

/**
 * The folder's local site URL, as wp-env itself works it out: .wp-env.json, then the
 * override, then WP_ENV_PORT.
 *
 * @param {string} folder      The folder wp-env runs in.
 * @param {string} environment 'development', or 'tests' for the tests site.
 * @return {Promise<string>} The site URL, e.g. http://localhost:8890.
 */
async function siteUrl( folder, environment = 'development' ) {
	const { loadConfig } = require( '@wordpress/env/lib/config' );
	const config = await loadConfig( folder );
	return config.env[ environment ].config.WP_SITEURL;
}

/**
 * True when something already listens on the port.
 *
 * @param {number} port The port.
 * @return {Promise<boolean>} Whether it's busy.
 */
function isBusy( port ) {
	return new Promise( ( resolve ) => {
		const server = net.createServer();
		server.once( 'error', () => resolve( true ) );
		server.listen( port, () => server.close( () => resolve( false ) ) );
	} );
}

/**
 * Run git in the current folder.
 *
 * @param {...string} args git's arguments.
 * @return {string} Its trimmed output.
 */
function git( ...args ) {
	return execFileSync( 'git', args, { encoding: 'utf8' } ).trim();
}

/**
 * Run fn while holding a lock every Worktree of the repo shares, so two Worktrees set up at
 * the same moment can't both pick the same free pair. A lock left by a crash expires after a minute.
 *
 * @param {string}   lockDir A path inside the git common dir.
 * @param {Function} fn      async () => result.
 * @return {Promise<*>} fn's result.
 */
async function withLock( lockDir, fn ) {
	const deadline = Date.now() + LOCK_WAIT_MS;
	for ( ;; ) {
		try {
			fs.mkdirSync( lockDir );
			break;
		} catch ( error ) {
			if ( error.code !== 'EEXIST' ) {
				throw error;
			}
			const lock = fs.statSync( lockDir, { throwIfNoEntry: false } );
			if ( ! lock ) {
				continue; // Released just now: try again at once.
			}
			if ( Date.now() - lock.mtimeMs > STALE_LOCK_MS ) {
				fs.rmSync( lockDir, { recursive: true, force: true } );
			} else if ( Date.now() > deadline ) {
				throw new Error( `another Worktree holds ${ lockDir }; try again.` );
			} else {
				await new Promise( ( resolve ) => setTimeout( resolve, LOCK_RETRY_MS ) );
			}
		}
	}
	try {
		return await fn();
	} finally {
		fs.rmSync( lockDir, { recursive: true, force: true } );
	}
}

module.exports = { ensurePorts, siteUrl };

if ( require.main === module ) {
	( async () => {
		const folder = git( 'rev-parse', '--show-toplevel' );
		const commonDir = path.resolve( folder, git( 'rev-parse', '--git-common-dir' ) );
		const isMain = path.resolve( folder, git( 'rev-parse', '--git-dir' ) ) === commonDir;
		const otherFolders = git( 'worktree', 'list', '--porcelain' )
			.split( '\n' )
			.filter( ( line ) => line.startsWith( 'worktree ' ) )
			.map( ( line ) => line.slice( 'worktree '.length ) )
			.filter( ( other ) => path.resolve( other ) !== path.resolve( folder ) );
		const ports = await withLock( path.join( commonDir, 'mhba-wp-env-ports.lock' ), () =>
			ensurePorts( { folder, isMain, otherFolders, isBusy } )
		);
		console.log( `Site: ${ await siteUrl( folder ) } (tests site on port ${ ports.testsPort })` );
	} )().catch( ( error ) => {
		console.error( `env:ports: ${ error.message }` );
		process.exit( 1 );
	} );
}
