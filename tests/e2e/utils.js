/**
 * Helpers of the end-to-end tests.
 */
const { execFileSync } = require( 'child_process' );
const { test } = require( '@playwright/test' );

/**
 * The core project of the fixtures: WordPress Development, in Portuguese
 * (Portugal), with its sub-projects.
 */
const PROJECT = {
	label: 'WordPress',
	provider: 'glotpress',
	base_url: 'https://translate.wordpress.org',
	path: 'wp/dev',
	locale: 'pt',
	options: { set: 'default' },
	subprojects: true,
};

/**
 * Run a WP-CLI command in the wp-env site.
 *
 * @param {string[]} args WP-CLI command arguments.
 *
 * @return {string} Command output.
 */
function wpCli( args ) {
	return execFileSync(
		'npx',
		[ 'wp-env', 'run', 'cli', 'wp' ].concat( args ),
		{
			encoding: 'utf8',
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		}
	);
}

/**
 * Save the settings page's projects and download them now.
 *
 * @param {Object} projects Projects, keyed by id. Default: the core project.
 */
function syncProjects( projects = { core: PROJECT } ) {
	wpCli( [ 'option', 'delete', 'stringbook_block_projects' ] );
	wpCli( [
		'option',
		'update',
		'stringbook_projects',
		JSON.stringify( projects ),
		'--format=json',
	] );
	wpCli( [ 'eval', 'Stringbook\\Sync::run( true );' ] );
}

/**
 * Remove every project and its strings.
 */
function removeProjects() {
	wpCli( [ 'option', 'delete', 'stringbook_block_projects' ] );
	wpCli( [
		'option',
		'update',
		'stringbook_projects',
		'[]',
		'--format=json',
	] );
	wpCli( [ 'eval', 'Stringbook\\Sync::run();' ] );
}

/**
 * Block markup of a table of the core project.
 *
 * @param {Object} attributes Attributes to add.
 *
 * @return {string} Block markup.
 */
function tableBlock( attributes = {} ) {
	const { label, ...definition } = PROJECT;
	return (
		'<!-- wp:stringbook/stringbook ' +
		JSON.stringify( { projects: [ definition ], ...attributes } ) +
		' /-->'
	);
}

/**
 * Answer a route of the plugin's REST API in place of the site, for what the
 * fixtures cannot give, such as failures.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          route  Route, such as "editor/search".
 * @param {Object}                          json   Answer.
 * @param {number}                          status HTTP status.
 */
async function answerRoute( page, route, json, status = 200 ) {
	await page.route(
		( url ) =>
			decodeURIComponent( url.href ).includes( 'stringbook/v1/' + route ),
		( request ) => request.fulfill( { status, json } )
	);
}

/**
 * Attach a screenshot of a page part to the test, shown in the HTML report.
 *
 * @param {string}                             name    Screenshot name.
 * @param {import('@playwright/test').Locator} locator Page part.
 */
async function attachScreenshot( name, locator ) {
	await test.info().attach( name, {
		body: await locator.screenshot(),
		contentType: 'image/png',
	} );
}

module.exports = {
	PROJECT,
	wpCli,
	syncProjects,
	removeProjects,
	tableBlock,
	answerRoute,
	attachScreenshot,
};
