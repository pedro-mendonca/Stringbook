/**
 * JavaScript coverage of the end-to-end tests.
 *
 * The plugin's scripts that only run in a browser (the block editor's
 * editor.js and the settings page's admin.js) are covered by these tests,
 * not by the unit tests. Each test's page records Chromium's coverage of
 * the plugin's scripts; global-teardown.js turns it into
 * artifacts/coverage/lcov.info, which the workflow sends to Codecov.
 */
const {
	test: base,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );
const { CoverageReport } = require( 'monocart-coverage-reports' );

// The plugin's folder, which wp-env names after the checkout (Stringbook in CI).
const PLUGIN_URL = /\/wp-content\/plugins\/stringbook\//i;

/**
 * Options of the coverage report: the plugin's scripts only, with their
 * paths from the plugin folder, as Codecov expects them.
 *
 * @type {Object}
 */
const options = {
	name: 'End-to-end tests',
	outputDir: './artifacts/coverage',
	reports: [ [ 'lcovonly', { file: 'lcov.info' } ], [ 'console-summary' ] ],
	entryFilter: ( entry ) =>
		PLUGIN_URL.test( entry.url ) && /\.js(\?|$)/.test( entry.url ),
	// From the plugin folder, without WordPress's ?ver= (written as -ver=).
	sourcePath: ( filePath ) =>
		filePath
			.split( PLUGIN_URL )
			.pop()
			.replace( /\.js[-?].*$/, '.js' ),
	sourceFilter: ( sourcePath ) => ! sourcePath.includes( 'node_modules' ),
};

/**
 * Starts recording the coverage of a page.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function start( page ) {
	await page.coverage.startJSCoverage( { resetOnNavigation: false } );
}

/**
 * Stops recording, and adds what the page ran to the report.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function save( page ) {
	const coverage = await page.coverage.stopJSCoverage();
	if ( coverage.length ) {
		await new CoverageReport( options ).add( coverage );
	}
}

const test = base.extend( {
	page: async ( { page }, run ) => {
		await start( page );

		// Chromium forgets what a page ran when it leaves it, whatever
		// resetOnNavigation says: save it before.
		[ 'goto', 'reload' ].forEach( ( name ) => {
			const navigate = page[ name ].bind( page );
			page[ name ] = async ( ...args ) => {
				await save( page );
				await start( page );
				return navigate( ...args );
			};
		} );

		await run( page );
		await save( page );
	},
} );

module.exports = { test, expect, options };
