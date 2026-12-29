/**
 * Helpers of the JavaScript unit tests.
 */
import fs from 'fs';
import path from 'path';
import { vi } from 'vitest';

const ROOT = path.resolve( import.meta.dirname, '../..' );

/**
 * A file of the plugin, as text.
 *
 * @param {string} file Path from the plugin folder.
 *
 * @return {string} Contents.
 */
function read( file ) {
	return fs.readFileSync( path.join( ROOT, file ), 'utf8' );
}

/**
 * Puts a server-rendered table in the page and runs view.js on it, as the
 * browser does once the page has loaded.
 *
 * The fixture is the block's real output: regenerate it from the
 * integration tests' fake data when the markup changes.
 *
 * @param {Object} [config] Values to change in the (first) table's config.
 * @param {number} [copies] How many times the page has the table.
 *
 * @return {Promise<HTMLElement>} The (first) block's root.
 */
async function loadTable( config, copies = 1 ) {
	document.body.innerHTML = read( 'tests/js/fixtures/table.html' ).repeat(
		copies
	);
	const root = document.querySelector( '.stringbook' );
	if ( config ) {
		const script = root.querySelector( '.stringbook-config' );
		script.textContent = JSON.stringify(
			Object.assign( JSON.parse( script.textContent ), config )
		);
	}

	// A fresh copy of the script each time, imported so the coverage counts it.
	vi.resetModules();
	await import( '../../blocks/stringbook/view.js' );
	return root;
}

/**
 * The block's first-page data, from the fixture.
 *
 * @return {Object} { total, page, pages, items }.
 */
function initialData() {
	const html = read( 'tests/js/fixtures/table.html' );
	const match = html.match(
		/class="stringbook-initial">([\s\S]*?)<\/script>/
	);
	return JSON.parse( match[ 1 ] );
}

/**
 * A fetch() answer.
 *
 * @param {Object} data   JSON body.
 * @param {number} status HTTP status.
 *
 * @return {Promise<Object>} Response.
 */
function jsonResponse( data, status = 200 ) {
	return Promise.resolve( {
		ok: status >= 200 && status < 300,
		status,
		json: () => Promise.resolve( data ),
	} );
}

/**
 * Waits for pending promises (a mocked fetch and its then()s).
 *
 * @return {Promise<void>} Resolved after them.
 */
function flush() {
	return new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

export { read, loadTable, initialData, jsonResponse, flush };
