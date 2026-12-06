/**
 * End-to-end tests of the block on the front end.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { syncProjects, tableBlock, attachScreenshot } = require( '../utils' );

test.describe( 'Table on the front end', () => {
	let postUrl;

	test.beforeAll( async ( { requestUtils } ) => {
		syncProjects();
		const post = await requestUtils.createPost( {
			title: 'Glossary',
			status: 'publish',
			content:
				tableBlock( { showTitle: true, showUpdated: true } ) +
				tableBlock( { showProjectFilter: false } ),
		} );
		postUrl = post.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'shows the heading and every string', async ( { page } ) => {
		await page.goto( postUrl );
		const table = page.locator( '.translation-lookup' ).first();

		await expect(
			table.locator( '.translation-lookup-title a' )
		).toHaveAttribute(
			'href',
			'https://translate.wordpress.org/locale/pt/default/wp/dev/'
		);
		await expect(
			table.locator( '.translation-lookup-progress' )
		).toContainText( '83% translated' );
		await expect(
			table.locator( '.translation-lookup-status' )
		).toHaveText( '5 strings' );
		await expect(
			table.locator( 'tbody.translation-lookup-item' )
		).toHaveCount( 5 );
		await attachScreenshot( 'Table', table );
	} );

	test( 'searches, keeps the search in the URL and restores it', async ( {
		page,
	} ) => {
		await page.goto( postUrl );
		const table = page.locator( '.translation-lookup' ).first();

		await table
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( 'painel' );
		await expect(
			table.locator( '.translation-lookup-status' )
		).toHaveText( '1 string' );
		await expect( table.locator( 'mark' ).first() ).toHaveText( 'Painel' );
		await expect( page ).toHaveURL( /lookup_s=painel/ );

		// The second table keeps its own parameters.
		const second = page.locator( '.translation-lookup' ).nth( 1 );
		await expect(
			second.locator( '.translation-lookup-status' )
		).toHaveText( '5 strings' );

		await page.reload();
		await expect(
			table.getByRole( 'searchbox', { name: 'Search' } )
		).toHaveValue( 'painel' );
		await expect(
			table.locator( '.translation-lookup-status' )
		).toHaveText( '1 string' );
	} );

	test( 'finds phrases in quotes and filters by catalog', async ( {
		page,
	} ) => {
		await page.goto( postUrl );
		const table = page.locator( '.translation-lookup' ).first();

		await table
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( '"%s post"' );
		await expect(
			table.locator( '.translation-lookup-status' )
		).toHaveText( '1 string' );

		await table.getByRole( 'searchbox', { name: 'Search' } ).fill( '' );
		await table
			.getByRole( 'combobox', { name: 'Project' } )
			.selectOption( { label: 'Administration · 100%' } );
		await expect(
			table.locator( '.translation-lookup-status' )
		).toHaveText( '2 strings' );
		await expect( page ).toHaveURL( /lookup_project=\d+/ );
	} );

	test( 'becomes cards on a phone', async ( { page } ) => {
		await page.setViewportSize( { width: 375, height: 800 } );
		await page.goto( postUrl );
		const table = page.locator( '.translation-lookup' ).first();

		await expect(
			table.locator( 'tbody.translation-lookup-item' ).first()
		).toHaveCSS( 'display', 'flex' );
		await attachScreenshot( 'Table on a phone', table );
	} );
} );
