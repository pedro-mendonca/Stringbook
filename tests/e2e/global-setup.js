/**
 * Global setup of the end-to-end tests: the `@wordpress/scripts` setup (log
 * in), after clearing the coverage of an earlier run.
 */
const baseSetup = require( '@wordpress/scripts/config/playwright/global-setup.js' );
const { CoverageReport } = require( 'monocart-coverage-reports' );
const { options } = require( './coverage' );

module.exports = async ( config ) => {
	new CoverageReport( options ).cleanCache();
	await baseSetup( config );
};
