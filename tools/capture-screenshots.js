#!/usr/bin/env node
/**
 * Captures WordPress admin screenshots through the Chrome DevTools Protocol.
 *
 * Usage:
 *   node tools/capture-screenshots.js <cookies.json> <targets.json>
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );

const CDP_HOST = process.env.CDP_HOST || 'http://localhost:9222';

async function getTarget() {
	const response = await fetch( `${ CDP_HOST }/json/new?about:blank`, { method: 'PUT' } );
	if ( ! response.ok ) {
		throw new Error( `Hedef oluşturulamadı: ${ response.status }` );
	}

	return response.json();
}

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

function waitForEvent( client, event, timeout = 20000 ) {
	return new Promise( ( resolve, reject ) => {
		const timer = setTimeout( () => reject( new Error( `${ event } zaman aşımına uğradı` ) ), timeout );

		client.on( event, ( params ) => {
			clearTimeout( timer );
			resolve( params );
		} );
	} );
}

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

async function main() {
	const cookies = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) ).cookies;
	const targets = JSON.parse( fs.readFileSync( process.argv[ 3 ], 'utf8' ) );

	for ( const target of targets ) {
		const tab = await getTarget();
		const client = await connect( tab.webSocketDebuggerUrl );

		try {
			const file = await capture( client, target, cookies );
			console.log( `Yazıldı: ${ file }` );
		} finally {
			client.close();
			await fetch( `${ CDP_HOST }/json/close/${ tab.id }` );
		}
	}
}

main().catch( ( error ) => {
	console.error( 'Hata:', error.message );
	process.exit( 1 );
} );
