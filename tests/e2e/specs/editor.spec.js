/**
 * End-to-end tests of the block in the editor.
 */
const { test, expect } = require( '../coverage' );
const {
	PROJECT,
	syncProjects,
	removeProjects,
	answerRoute,
	attachScreenshot,
} = require( '../utils' );

// The block does not need the label.
const DEFINITION = { ...PROJECT };
delete DEFINITION.label;

/**
 * Opens a new post with the block, and the block's settings.
 *
 * @param {Object} fixtures        Fixtures of the test.
 * @param {Object} fixtures.admin  Admin.
 * @param {Object} fixtures.editor Editor.
 * @param {Object} fixtures.page   Page.
 * @param {Object} attributes      Block attributes.
 *
 * @return {Promise<import('@playwright/test').Locator>} The block's settings.
 */
async function openBlock( { admin, editor, page }, attributes = {} ) {
	await admin.createNewPost();
	await editor.insertBlock( { name: 'stringbook/stringbook', attributes } );
	await editor.openDocumentSettingsSidebar();
	await page.getByRole( 'tab', { name: 'Block' } ).click();
	return page.locator( '.block-editor-block-inspector' );
}

/**
 * The attributes of a Stringbook block of the post.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {number}                          index Which one.
 *
 * @return {Promise<Object>} Attributes.
 */
function attributesOf( page, index = 0 ) {
	return page.evaluate(
		( i ) =>
			window.wp.data
				.select( 'core/block-editor' )
				.getBlocks()
				.filter( ( { name } ) => name === 'stringbook/stringbook' )[ i ]
				.attributes,
		index
	);
}

test.describe( 'Block in the editor', () => {
	test.beforeAll( () => {
		syncProjects();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		removeProjects();
	} );

	test( 'previews the real table and its options', async ( {
		admin,
		editor,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await admin.createNewPost();
		await editor.insertBlock( {
			name: 'stringbook/stringbook',
			attributes: { projects: [ DEFINITION ] },
		} );

		const preview = editor.canvas.locator( '.stringbook' );
		await expect( preview.locator( '.stringbook-status' ) ).toHaveText(
			'5 strings'
		);

		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'tab', { name: 'Block' } ).click();
		const inspector = page.locator( '.block-editor-block-inspector' );
		await expect(
			inspector.getByRole( 'combobox', { name: 'Language' } )
		).toHaveValue( 'pt/default' );
		await expect( inspector ).toContainText( 'Administration (2)' );

		await preview
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( 'artigo' );
		await expect( preview.locator( '.stringbook-status' ) ).toHaveText(
			'2 strings'
		);
		await attachScreenshot( 'Editor preview', preview );

		expect( errors ).toEqual( [] );
	} );

	test( 'finds a project, and chooses its language and sub-projects', async ( {
		admin,
		editor,
		page,
	} ) => {
		const inspector = await openBlock( { admin, editor, page } );
		const project = async () =>
			( await attributesOf( page ) ).projects?.[ 0 ];
		await expect(
			editor.canvas.getByText( 'Choose a project in the block settings' )
		).toBeVisible();

		const search = inspector.getByRole( 'searchbox', { name: 'Project' } );
		await search.fill( 'nothing like this' );
		await expect( inspector ).toContainText( 'No projects found.' );
		// The directory of plugins and themes has no fixture: it fails.
		await expect(
			inspector.locator( '.components-notice.is-warning' )
		).toContainText( 'directory did not answer' );

		// Already on the site: with its language.
		await search.fill( 'wp/dev' );
		await inspector
			.getByRole( 'button', { name: 'On this site · pt/default' } )
			.click();
		await expect( search ).toHaveValue( '' );
		expect( await project() ).toMatchObject( DEFINITION );
		await expect( inspector ).toContainText( 'On this site: 5 strings' );

		// Sub-projects: only the ticked ones, and all of them again.
		const main = inspector.getByRole( 'checkbox', {
			name: 'Main project',
		} );
		const sub = inspector.getByRole( 'checkbox', {
			name: 'Administration',
		} );
		await sub.uncheck();
		expect( ( await project() ).include ).toEqual( [ 'wp/dev' ] );
		await sub.check();
		expect( ( await project() ).include ).toEqual( [] );
		await main.uncheck();
		expect( ( await project() ).include ).toEqual( [ 'wp/dev/admin' ] );

		// Another language is another project, with every sub-project.
		await inspector
			.getByRole( 'combobox', { name: 'Language' } )
			.selectOption( 'fr/default' );
		expect( await project() ).toMatchObject( {
			locale: 'fr',
			options: { set: 'default' },
			include: [],
		} );
		await expect( inspector ).toContainText(
			'Added to the site when you save'
		);

		await inspector
			.getByRole( 'button', { name: 'Remove from the table' } )
			.click();
		expect( ( await attributesOf( page ) ).projects ).toEqual( [] );

		// Not on the site: the first language, as none is the site's.
		await search.fill( 'development' );
		await inspector
			.getByRole( 'button', { name: 'WordPress › Development' } )
			.click();
		await expect
			.poll( project )
			.toMatchObject( { path: 'wp/dev', subprojects: true } );
		await expect
			.poll( async () => ( await project() ).locale )
			.not.toBe( '' );
	} );

	test( 'says what happens with a project that is not ready', async ( {
		admin,
		editor,
		page,
	} ) => {
		const info = {
			canAdd: false,
			hosts: [ 'translate.wordpress.org', 'translate.example.com' ],
			providers: [ { id: 'glotpress', name: 'GlotPress' } ],
			siteLocale: 'pt_PT',
			projects: [],
		};
		await answerRoute( page, 'editor/projects', info );
		const inspector = await openBlock(
			{ admin, editor, page },
			{ projects: [ DEFINITION ] }
		);
		await expect( inspector ).toContainText(
			'Needs an administrator to save this page'
		);

		await answerRoute( page, 'editor/projects', {
			...info,
			projects: [ { ...PROJECT, id: 'core', strings: 0, catalogs: [] } ],
		} );
		await inspector
			.getByRole( 'button', { name: 'Refresh status' } )
			.click();
		await expect( inspector ).toContainText( 'Downloading…' );

		// Another address has its own searches.
		await expect( inspector ).toContainText( 'Search by name, slug' );
		await inspector
			.getByRole( 'combobox', { name: 'Address' } )
			.selectOption( 'translate.example.com' );
		await expect( inspector ).toContainText(
			'Search by project name or path.'
		);
	} );

	test( 'says what failed', async ( { admin, editor, page } ) => {
		const failure = ( message ) => [ { code: 'failed', message }, 500 ];
		await answerRoute(
			page,
			'editor/projects',
			...failure( 'No projects.' )
		);
		await answerRoute( page, 'editor/tree', ...failure( 'No tree.' ) );
		await answerRoute( page, 'editor/search', ...failure( 'No search.' ) );
		await page.route( /block-renderer/, ( route ) =>
			route.fulfill( { status: 500, json: { message: 'No preview.' } } )
		);
		const gone = {
			...DEFINITION,
			base_url: 'https://gone.example.org',
		};
		const inspector = await openBlock(
			{ admin, editor, page },
			{ projects: [ gone ] }
		);

		await expect( inspector ).toContainText( 'No projects.' );
		await expect( inspector ).toContainText( 'No tree.' );
		await expect( inspector ).toContainText( 'gone.example.org' );
		// The languages: the site's own answer.
		await expect( inspector ).toContainText(
			'This address is not allowed'
		);
		await expect(
			editor.canvas.getByText( 'No preview.' ).first()
		).toBeVisible();
	} );

	test( 'warns about an address that is no longer allowed', async ( {
		admin,
		editor,
		page,
	} ) => {
		await answerRoute( page, 'editor/languages', [] );
		const inspector = await openBlock(
			{ admin, editor, page },
			{
				projects: [
					{ ...DEFINITION, base_url: 'https://gone.example.org' },
				],
			}
		);

		await expect( inspector ).toContainText(
			'This host is no longer allowed: choose another.'
		);
		await expect(
			inspector.getByRole( 'combobox', { name: 'Address' } )
		).toHaveValue( 'gone.example.org' );
		await expect( inspector ).toContainText(
			'This project has no translations.'
		);
	} );

	test( 'saves every display and search option', async ( {
		admin,
		editor,
		page,
	} ) => {
		const inspector = await openBlock(
			{ admin, editor, page },
			{ projects: [ DEFINITION ] }
		);
		const before = await attributesOf( page );
		const panel = ( name ) =>
			inspector.locator( '.components-panel__body' ).filter( {
				has: page.getByRole( 'button', { name, exact: true } ),
			} );
		const display = panel( 'Display' );
		const search = panel( 'Search and filters' );
		await inspector
			.getByRole( 'button', { name: 'Display', exact: true } )
			.click();
		await inspector
			.getByRole( 'button', { name: 'Search and filters', exact: true } )
			.click();

		// The options of the title come with it.
		await display.getByLabel( 'Project title', { exact: true } ).check();
		await display.getByLabel( 'Link the title to the project' ).uncheck();
		await display.getByLabel( 'Title level' ).selectOption( '4' );
		await display.getByLabel( 'Maximum width' ).first().fill( '700' );
		await display.getByLabel( 'Maximum width' ).first().press( 'Enter' );
		await display
			.getByRole( 'spinbutton', { name: 'Strings per page' } )
			.fill( '20' );

		const toggles = [
			[ display, 'Language', 'showLanguage' ],
			[ display, 'Translation progress', 'showProgress' ],
			[ display, 'Date of the last update', 'showUpdated' ],
			[ display, 'Comments for translators', 'showComments' ],
			[ display, 'Source references', 'showReferences' ],
			[ display, 'Links to the translation platform', 'showLinks' ],
			[ search, 'Case-sensitive search', 'allowCase' ],
			[ search, 'Project filter', 'showProjectFilter' ],
			[ search, 'Sorting by column', 'allowSorting' ],
			[ search, 'Strings per page', 'showPerPage' ],
		];
		const expected = {
			showTitle: true,
			linkTitle: false,
			titleLevel: 4,
			perPage: 20,
			scopes: before.scopes.filter( ( scope ) => scope !== 'context' ),
			withOptions: before.withOptions.filter(
				( option ) => option !== 'plural'
			),
		};
		for ( const [ where, name, attribute ] of toggles ) {
			await where.getByRole( 'checkbox', { name, exact: true } ).click();
			expected[ attribute ] = ! before[ attribute ];
		}
		await search.getByLabel( 'Context only' ).uncheck();
		await search.getByLabel( 'With plural' ).uncheck();

		const after = await attributesOf( page );
		expect( after ).toMatchObject( expected );
		expect( after.width ).toMatch( /^700(%|px)$/ );

		// The preview follows them.
		const preview = editor.canvas.locator( '.stringbook' );
		await expect( preview.locator( 'h4.stringbook-title' ) ).toHaveText(
			'WordPress - 7.2.x - Development'
		);
		await expect( preview.locator( '.stringbook-title a' ) ).toHaveCount(
			0
		);
		await expect( preview.locator( '.stringbook-input-case' ) ).toHaveCount(
			0
		);
	} );

	test( 'gives each table of a post its own key', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		for ( let i = 0; i < 3; i++ ) {
			await editor.insertBlock( {
				name: 'stringbook/stringbook',
				attributes: { projects: [ DEFINITION ] },
			} );
		}
		const keys = async () => [
			( await attributesOf( page, 0 ) ).key || '',
			( await attributesOf( page, 1 ) ).key,
			( await attributesOf( page, 2 ) ).key,
		];
		await expect.poll( keys ).toEqual( [ '', '2', '3' ] );
	} );
} );
