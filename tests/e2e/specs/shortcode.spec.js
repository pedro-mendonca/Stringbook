/**
 * End-to-end tests of the [stringbook] shortcode, in posts without blocks, as
 * the Classic Editor saves them.
 */
const { test, expect } = require( '../coverage' );
const { syncProjects, attachScreenshot } = require( '../utils' );

test.describe( 'Shortcode', () => {
	let postUrl;

	test.beforeAll( async ( { requestUtils } ) => {
		syncProjects();
		const post = await requestUtils.createPost( {
			title: 'Classic glossary',
			status: 'publish',
			content:
				'Before the table.\n\n' +
				'[stringbook path="wp/dev" locale="pt" show_title=true allow_case=false]\n\n' +
				'After the table.',
		} );
		postUrl = post.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'shows the table, with its options, between the paragraphs', async ( {
		page,
	} ) => {
		await page.goto( postUrl );
		const table = page.locator( '.stringbook' );

		await expect( table ).toHaveCount( 1 );
		await expect( table.locator( '.stringbook-title' ) ).toBeVisible();
		await expect(
			table.locator( 'input[name="stringbook_case"]' )
		).toHaveCount( 0 );
		await expect( table.locator( 'tbody.stringbook-item' ) ).toHaveCount(
			5
		);
		await expect(
			page.locator( 'p', { hasText: /^After the table\.$/ } )
		).toBeVisible();
		await attachScreenshot( 'Shortcode', table );
	} );

	test( 'searches and keeps the search in the URL', async ( { page } ) => {
		await page.goto( postUrl );
		const table = page.locator( '.stringbook' );

		await table
			.getByRole( 'searchbox', { name: 'Search' } )
			.fill( 'painel' );
		await expect( table.locator( '.stringbook-status' ) ).toHaveText(
			'1 string'
		);
		await expect( page ).toHaveURL( /stringbook_s=painel/ );

		await page.reload();
		await expect( table.locator( '.stringbook-status' ) ).toHaveText(
			'1 string'
		);
	} );
} );
