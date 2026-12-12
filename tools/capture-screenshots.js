#!/usr/bin/env node
/**
 * Captures WordPress admin screenshots through the Chrome DevTools Protocol.
 *
 * Usage:
 *   node tools/capture-screenshots.js <cookies.json> <targets.json>
 *
 * The cookies file contains the WordPress authentication cookies and the
 * targets file describes the pages to capture:
 *
 *   [
 *     {
 *       "url": "http://localhost:8888/wordpress/wp-admin/admin.php?page=pollido",
 *       "file": "assets/screenshots/screenshot-1.png",
 *       "width": 1200,
 *       "height": 900,
 *       "scale": 2
 *     }
 *   ]
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );

const {
	closeTarget,
	connect,
	launchChrome,
	openTarget,
	waitForEvent,
} = require( './lib/cdp.js' );

/**
 * Captures a single page.
 *
 * @param {object} client  CDP client.
 * @param {object} target  Target description.
 * @param {object} cookies Authentication cookies.
 * @return {Promise<string>} Written file path.
 */
async function capture( client, target, cookies ) {
	await client.send( 'Page.enable' );
	await client.send( 'Network.enable' );

	await client.send( 'Emulation.setDeviceMetricsOverride', {
		width: target.width || 1200,
		height: target.height || 900,
		deviceScaleFactor: target.scale || 2,
		mobile: false,
	} );

	for ( const [ name, value ] of Object.entries( cookies ) ) {
		await client.send( 'Network.setCookie', {
			name,
			value,
			domain: 'localhost',
			path: '/',
			httpOnly: true,
		} );
	}

	const loaded = waitForEvent( client, 'Page.loadEventFired' );

	await client.send( 'Page.navigate', { url: target.url } );
	await loaded;

	// Give fonts, images and admin scripts a moment to settle.
	await client.send( 'Runtime.evaluate', {
		expression: 'document.fonts.ready.then(() => new Promise(r => setTimeout(r, 600)))',
		awaitPromise: true,
	} );

	const { data } = await client.send( 'Page.captureScreenshot', {
		format: 'png',
		captureBeyondViewport: true,
	} );

	fs.mkdirSync( path.dirname( target.file ), { recursive: true } );
	fs.writeFileSync( target.file, Buffer.from( data, 'base64' ) );

	return target.file;
}

/**
 * Captures every target.
 *
 * @return {Promise<void>} Resolves when all screenshots are written.
 */
async function main() {
	const cookies = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) ).cookies;
	const targets = JSON.parse( fs.readFileSync( process.argv[ 3 ], 'utf8' ) );
	const chrome = await launchChrome();

	try {
		for ( const target of targets ) {
			const tab = await openTarget( chrome.port );
			const client = await connect( tab.webSocketDebuggerUrl );

			try {
				const file = await capture( client, target, cookies );

				console.log( `Yazıldı: ${ file }` );
			} finally {
				client.close();
				await closeTarget( chrome.port, tab.id );
			}
		}
	} finally {
		await chrome.stop();
	}
}

main().catch( ( error ) => {
	console.error( 'Hata:', error.message );
	process.exit( 1 );
} );
