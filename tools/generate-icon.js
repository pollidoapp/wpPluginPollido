#!/usr/bin/env node
/**
 * Generates the Pollido plugin icon set.
 *
 * Usage:
 *   node tools/generate-icon.js
 *
 * The brand artwork lives in assets/images/pollido-mark.svg and is placed on a
 * rounded dark tile, following the WordPress plugin icon conventions: a
 * square badge with the brand glyph centered and enough padding to stay
 * legible at menu size (20px).
 *
 * The PNG files are rasterised from the generated SVG with headless Chrome, so
 * the vector source and the raster exports always match.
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

const ROOT = path.resolve( __dirname, '..' );
const IMAGES_DIR = path.join( ROOT, 'assets/images' );
const MARK_FILE = path.join( IMAGES_DIR, 'pollido-mark.svg' );
const ICON_FILE = path.join( IMAGES_DIR, 'icon.svg' );

const SIZES = [
	{ file: 'icon-128x128.png', size: 128 },
	{ file: 'icon-256x256.png', size: 256 },
	{ file: 'icon-32.png', size: 32 },
	{ file: 'icon-20.png', size: 20 },
	{ file: 'icon-40.png', size: 40 },
];

const CANVAS = 128;
const TILE_RADIUS = 26;
const GLYPH_WIDTH = 96;

/**
 * Prefixes the ids of the brand artwork so that the icon can be embedded
 * next to other copies of the mark without id collisions.
 *
 * @param {string} svg Brand artwork.
 * @return {string} Namespaced artwork.
 */
function namespaceIds( svg ) {
	return svg
		.replace( /id="(clippath|shading)/g, 'id="pm-$1' )
		.replace( /url\(#(clippath|shading)/g, 'url(#pm-$1' );
}

/**
 * Builds the plugin icon SVG.
 *
 * @param {string} mark Brand artwork.
 * @return {string} Icon SVG.
 */
function buildIconSvg( mark ) {
	const viewBox = /viewBox="([^"]+)"/.exec( mark );
	const [, , markWidth, markHeight ] = viewBox ? viewBox[ 1 ].split( /\s+/ ).map( Number ) : [ 0, 0, 1, 1 ];
	const glyphHeight = ( GLYPH_WIDTH * markHeight ) / markWidth;
	const glyphX = ( CANVAS - GLYPH_WIDTH ) / 2;
	const glyphY = ( CANVAS - glyphHeight ) / 2;

	const artwork = namespaceIds( mark ).replace(
		/<svg([^>]*)>/,
		`<svg$1 x="${ glyphX.toFixed( 3 ) }" y="${ glyphY.toFixed( 3 ) }" width="${ GLYPH_WIDTH }" height="${ glyphHeight.toFixed( 3 ) }">`
	);

	// Transparent background + light glyph so WordPress dimming (opacity ~0.5)
	// keeps the mark visible. The glyph uses the brand yellow (#FDB813) with
	// a white stroke for contrast on both light and dark admin schemes.
	return [
		'<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128" role="img" aria-label="Pollido">',
		'<defs>',
		'<filter id="pollido-glow" x="-20%" y="-20%" width="140%" height="140%">',
		'<feDropShadow dx="0" dy="0" stdDeviation="1.5" flood-color="#FDB813" flood-opacity="0.6"/>',
		'</filter>',
		'</defs>',
		// Subtle dark tile for context (very low opacity so it doesn't kill dimming)
		'<rect width="128" height="128" rx="26" fill="#0A0A0F" fill-opacity="0.15"/>',
		artwork
			.replace( /fill="#FFFFFF"/g, 'fill="#FDB813" filter="url(#pollido-glow)"' )
			.replace( /fill="#5B4CE8"/g, 'fill="#FFFFFF"' ),
		'</svg>',
	].join( '' );
}

/**
 * Rasterises an SVG document at the given size.
 *
 * @param {object} client CDP client.
 * @param {string} svg    Icon SVG.
 * @param {number} size   Output size in pixels.
 * @return {Promise<Buffer>} PNG data.
 */
async function rasterise( client, svg, size ) {
	const html = [
		'<!doctype html><html><head><meta charset="utf-8">',
		'<style>html,body{margin:0;padding:0;background:transparent;}',
		`svg{display:block;width:${ size }px;height:${ size }px;}</style>`,
		'</head><body>',
		svg.replace( 'width="128" height="128"', `width="${ size }" height="${ size }"` ),
		'</body></html>',
	].join( '' );

	await client.send( 'Page.enable' );
	await client.send( 'Emulation.setDefaultBackgroundColorOverride', {
		color: { r: 0, g: 0, b: 0, a: 0 },
	} );
	await client.send( 'Emulation.setDeviceMetricsOverride', {
		width: size,
		height: size,
		deviceScaleFactor: 1,
		mobile: false,
	} );

	const loaded = waitForEvent( client, 'Page.loadEventFired' );

	await client.send( 'Page.navigate', {
		url: `data:text/html;charset=utf-8,${ encodeURIComponent( html ) }`,
	} );

	await loaded;

	const { data } = await client.send( 'Page.captureScreenshot', {
		format: 'png',
		fromSurface: true,
		captureBeyondViewport: true,
		clip: { x: 0, y: 0, width: size, height: size, scale: 1 },
	} );

	return Buffer.from( data, 'base64' );
}

/**
 * Generates every icon file.
 *
 * @return {Promise<void>} Resolves when all files are written.
 */
async function main() {
	if ( ! fs.existsSync( MARK_FILE ) ) {
		throw new Error( `Marka dosyası bulunamadı: ${ MARK_FILE }` );
	}

	const mark = fs.readFileSync( MARK_FILE, 'utf8' );
	const svg = buildIconSvg( mark );

	fs.writeFileSync( ICON_FILE, `${ svg }\n` );
	console.log( `Yazıldı: ${ ICON_FILE }` );

	const chrome = await launchChrome();

	try {
		for ( const target of SIZES ) {
			const tab = await openTarget( chrome.port );
			const client = await connect( tab.webSocketDebuggerUrl );

			try {
				const png = await rasterise( client, svg, target.size );
				const file = path.join( IMAGES_DIR, target.file );

				fs.writeFileSync( file, png );
				console.log( `Yazıldı: ${ file } (${ target.size}x${ target.size }, ${ png.length } byte)` );
			} finally {
				client.close();
				await closeTarget( chrome.port, tab.id );
			}
		}
	} finally {
		chrome.stop();
	}
}

main().catch( ( error ) => {
	console.error( 'Hata:', error.message );
	process.exit( 1 );
} );
