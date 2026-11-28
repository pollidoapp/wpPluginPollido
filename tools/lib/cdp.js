'use strict';

/**
 * Minimal Chrome DevTools Protocol client.
 *
 * Used by the icon generator and the screenshot capture tool so that both
 * share the same headless Chrome handling.
 */

const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const net = require( 'net' );
const os = require( 'os' );
const path = require( 'path' );

const CHROME_CANDIDATES = [
	process.env.CHROME_PATH,
	'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
	'/Applications/Chromium.app/Contents/MacOS/Chromium',
	'/usr/bin/google-chrome',
	'/usr/bin/google-chrome-stable',
	'/usr/bin/chromium',
	'/usr/bin/chromium-browser',
].filter( Boolean );

/**
 * Locates the Chrome binary.
 *
 * @return {string} Absolute path.
 */
function findChrome() {
	for ( const candidate of CHROME_CANDIDATES ) {
		if ( fs.existsSync( candidate ) ) {
			return candidate;
		}
	}

	throw new Error( 'Chrome bulunamadı. CHROME_PATH ortam değişkeni ile belirtin.' );
}

/**
 * Reserves a free TCP port.
 *
 * @return {Promise<number>} Port number.
 */
function findFreePort() {
	return new Promise( ( resolve, reject ) => {
		const server = net.createServer();

		server.unref();
		server.on( 'error', reject );
		server.listen( 0, '127.0.0.1', () => {
			const { port } = server.address();

			server.close( () => resolve( port ) );
		} );
	} );
}

/**
 * Waits until the DevTools endpoint answers.
 *
 * @param {number} port DevTools port.
 * @return {Promise<void>} Resolves when Chrome is ready.
 */
async function waitForEndpoint( port ) {
	const deadline = Date.now() + 20000;

	while ( Date.now() < deadline ) {
		try {
			const response = await fetch( `http://127.0.0.1:${ port }/json/version` );

			if ( response.ok ) {
				return;
			}
		} catch ( error ) {
			// Chrome is not listening yet.
		}

		await new Promise( ( resolve ) => setTimeout( resolve, 200 ) );
	}

	throw new Error( 'Chrome DevTools uç noktası zaman aşımına uğradı.' );
}

/**
 * Launches a headless Chrome instance.
 *
 * @return {Promise<{port: number, stop: function}>} Chrome handle.
 */
async function launchChrome() {
	const port = await findFreePort();
	const userDataDir = fs.mkdtempSync( path.join( os.tmpdir(), 'pollido-chrome-' ) );

	const child = spawn(
		findChrome(),
		[
			'--headless=new',
			`--remote-debugging-port=${ port }`,
			'--disable-gpu',
			'--hide-scrollbars',
			'--no-first-run',
			'--no-default-browser-check',
			`--user-data-dir=${ userDataDir }`,
			'about:blank',
		],
		{ stdio: 'ignore' }
	);

	await waitForEndpoint( port );

	return {
		port,
		async stop() {
			child.kill();

			// Chrome keeps writing to its profile while it shuts down.
			await new Promise( ( resolve ) => setTimeout( resolve, 300 ) );

			try {
				fs.rmSync( userDataDir, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 } );
			} catch ( error ) {
				// A leftover temporary profile is harmless.
			}
		},
	};
}

/**
 * Opens a new browser target.
 *
 * @param {number} port DevTools port.
 * @return {Promise<object>} Target information.
 */
async function openTarget( port ) {
	const response = await fetch( `http://127.0.0.1:${ port }/json/new?about:blank`, { method: 'PUT' } );

	if ( ! response.ok ) {
		throw new Error( `Hedef oluşturulamadı: ${ response.status }` );
	}

	return response.json();
}

/**
 * Closes a browser target.
 *
 * @param {number} port DevTools port.
 * @param {string} id   Target id.
 * @return {Promise<void>} Resolves when the target is closed.
 */
async function closeTarget( port, id ) {
	await fetch( `http://127.0.0.1:${ port }/json/close/${ id }` );
}

/**
 * Connects to a target through its WebSocket endpoint.
 *
 * @param {string} wsUrl WebSocket URL.
 * @return {Promise<object>} CDP client.
 */
function connect( wsUrl ) {
	return new Promise( ( resolve, reject ) => {
		const socket = new WebSocket( wsUrl );
		const pending = new Map();
		const listeners = [];
		let nextId = 1;

		socket.addEventListener( 'open', () => {
			resolve( {
				send( method, params = {} ) {
					const id = nextId++;

					return new Promise( ( res, rej ) => {
						pending.set( id, { resolve: res, reject: rej } );
						socket.send( JSON.stringify( { id, method, params } ) );
					} );
				},
				on( event, handler ) {
					listeners.push( { event, handler } );
				},
				close() {
					socket.close();
				},
			} );
		} );

		socket.addEventListener( 'error', reject );

		socket.addEventListener( 'message', ( event ) => {
			const message = JSON.parse( event.data );

			if ( message.id && pending.has( message.id ) ) {
				const { resolve: res, reject: rej } = pending.get( message.id );

				pending.delete( message.id );

				if ( message.error ) {
					rej( new Error( `${ message.error.message }` ) );
				} else {
					res( message.result );
				}

				return;
			}

			listeners
				.filter( ( listener ) => listener.event === message.method )
				.forEach( ( listener ) => listener.handler( message.params ) );
		} );
	} );
}

/**
 * Waits for a CDP event.
 *
 * @param {object} client  CDP client.
 * @param {string} event   Event name.
 * @param {number} timeout Timeout in milliseconds.
 * @return {Promise<object>} Event parameters.
 */
function waitForEvent( client, event, timeout = 20000 ) {
	return new Promise( ( resolve, reject ) => {
		const timer = setTimeout( () => reject( new Error( `${ event } zaman aşımına uğradı` ) ), timeout );

		client.on( event, ( params ) => {
			clearTimeout( timer );
			resolve( params );
		} );
	} );
}

module.exports = {
	closeTarget,
	connect,
	findChrome,
	launchChrome,
	openTarget,
	waitForEvent,
};
