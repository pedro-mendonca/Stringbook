/**
 * Global teardown of the end-to-end tests: writes the coverage the tests
 * recorded (see coverage.js).
 */
const { CoverageReport } = require( 'monocart-coverage-reports' );
const { options } = require( './coverage' );

module.exports = async () => {
	await new CoverageReport( options ).generate();
};
