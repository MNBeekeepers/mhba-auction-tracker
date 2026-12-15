/**
 * Tests for bin/worktree-ports.cjs: each Worktree gets its own wp-env ports (#60).
 * Run with: npm run test:js
 */
const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );

const { ensurePorts, siteUrl } = require( '../../bin/worktree-ports.cjs' );

const OVERRIDE = '.wp-env.override.json';
const nothingBusy = async () => false;

function tempFolder() {
	return fs.mkdtempSync( path.join( os.tmpdir(), 'mhba-ports-' ) );
}

test( 'the main checkout keeps the default ports and writes nothing', async () => {
	const folder = tempFolder();

	const ports = await ensurePorts( { folder, isMain: true, otherFolders: [], isBusy: nothingBusy } );

	assert.deepEqual( ports, { port: 8888, testsPort: 8889 } );
	assert.equal( fs.existsSync( path.join( folder, OVERRIDE ) ), false );
} );

function writtenOverride( folder ) {
	return JSON.parse( fs.readFileSync( path.join( folder, OVERRIDE ), 'utf8' ) );
}

test( 'a Worktree with nothing else claimed gets 8890 and 8891, written to its override', async () => {
	const folder = tempFolder();

	const ports = await ensurePorts( { folder, isMain: false, otherFolders: [], isBusy: nothingBusy } );

	assert.deepEqual( ports, { port: 8890, testsPort: 8891 } );
	assert.deepEqual( writtenOverride( folder ), { port: 8890, testsPort: 8891 } );
} );

test( 'a Worktree skips a pair another Worktree has claimed', async () => {
	const other = tempFolder();
	fs.writeFileSync( path.join( other, OVERRIDE ), JSON.stringify( { port: 8890, testsPort: 8891 } ) );
	const folder = tempFolder();

	const ports = await ensurePorts( { folder, isMain: false, otherFolders: [ other ], isBusy: nothingBusy } );

	assert.deepEqual( ports, { port: 8892, testsPort: 8893 } );
} );

test( 'a Worktree skips a pair where either port is already listening', async () => {
	const folder = tempFolder();
	const isBusy = async ( port ) => port === 8891 || port === 8892;

	const ports = await ensurePorts( { folder, isMain: false, otherFolders: [], isBusy } );

	assert.deepEqual( ports, { port: 8894, testsPort: 8895 } );
} );

test( 'a Worktree that already has ports keeps them, even while its own wp-env holds them', async () => {
	const folder = tempFolder();
	fs.writeFileSync( path.join( folder, OVERRIDE ), JSON.stringify( { port: 8896, testsPort: 8897 } ) );
	const everythingBusy = async () => true;

	const ports = await ensurePorts( { folder, isMain: false, otherFolders: [], isBusy: everythingBusy } );

	assert.deepEqual( ports, { port: 8896, testsPort: 8897 } );
} );

test( "the site URL follows the folder's override, as wp-env reads it", async () => {
	const folder = tempFolder();
	fs.writeFileSync( path.join( folder, OVERRIDE ), JSON.stringify( { port: 8896, testsPort: 8897 } ) );
	const home = process.env.WP_ENV_HOME;
	process.env.WP_ENV_HOME = tempFolder(); // wp-env writes a cache file there, not in ~/.wp-env.
	try {
		assert.equal( await siteUrl( folder ), 'http://localhost:8896' );
	} finally {
		if ( home === undefined ) {
			delete process.env.WP_ENV_HOME;
		} else {
			process.env.WP_ENV_HOME = home;
		}
	}
} );
