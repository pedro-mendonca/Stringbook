/**
 * End-to-end tests of the settings page.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	syncProjects,
	removeProjects,
	attachScreenshot,
} = require( '../utils' );

/**
 * The row of the core project in the projects table.
 *
 * @param {import('@playwright/test').Page} page Page.
 *
 * @return {import('@playwright/test').Locator} Row.
 */
function coreRow( page ) {
	return page.locator( '.translation-lookup-projects tbody tr' ).filter( {
		has: page.locator( 'input[name$="[path]"][value="wp/dev"]' ),
	} );
}

test.describe( 'Settings page', () => {
	test.afterAll( () => {
		removeProjects();
	} );

	test( 'lists the projects and their catalogs', async ( {
		admin,
		page,
	} ) => {
		syncProjects();
		await admin.visitAdminPage(
			'options-general.php',
			'page=translation-lookup'
		);

		const row = coreRow( page );
		await expect( row ).toBeVisible();
		await expect(
			row.locator( '.translation-lookup-language' )
		).toHaveValue( /pt\/default/ );
		await attachScreenshot(
			'Projects',
			page.locator( '.translation-lookup-projects' )
		);

		await page.getByRole( 'link', { name: 'Synchronisation' } ).click();
		const status = page.locator( '#translation-lookup-sync-status' );
		await expect( status ).toContainText( 'Development' );
		await expect( status ).toContainText( 'Administration' );
		await attachScreenshot( 'Sync status', status );
	} );

	test( 'updates a project at once', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage(
			'options-general.php',
			'page=translation-lookup'
		);

		await page
			.getByRole( 'link', { name: 'Update WordPress now' } )
			.click();
		await expect( page.locator( '.notice' ).last() ).toContainText(
			'strings updated'
		);
	} );

	test( 'removes a project after confirming', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage(
			'options-general.php',
			'page=translation-lookup'
		);

		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await coreRow( page )
			.getByRole( 'button', { name: 'Remove WordPress' } )
			.click();
		await expect( coreRow( page ) ).toHaveCount( 0 );

		await page.reload();
		await expect( coreRow( page ) ).toHaveCount( 0 );
	} );

	test( 'suggests the languages of a path', async ( { admin, page } ) => {
		removeProjects();
		await admin.visitAdminPage(
			'options-general.php',
			'page=translation-lookup'
		);

		await page.getByRole( 'button', { name: 'Add project' } ).click();
		const row = page
			.locator( '.translation-lookup-projects tbody tr' )
			.last();
		await row.locator( 'input[name$="[path]"]' ).fill( 'wp/dev' );
		const language = row.locator( '.translation-lookup-language' );
		await language.click();
		await language.fill( 'pt' );
		const suggestion = page
			.locator( '.translation-lookup-autocomplete li' )
			.filter( { hasText: 'Portuguese (Portugal)' } );
		await expect( suggestion ).toContainText( 'pt/default' );
		await suggestion.click();
		await expect( language ).toHaveValue( 'pt/default' );
		await expect( row.locator( 'input[name$="[locale]"]' ) ).toHaveValue(
			'pt'
		);
		await expect(
			row.locator( 'input[name$="[options][set]"]' )
		).toHaveValue( 'default' );
	} );
} );
