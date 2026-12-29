/**
 * End-to-end tests of the settings page.
 */
const { test, expect } = require( '../coverage' );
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
	return page.locator( '.stringbook-projects tbody tr' ).filter( {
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
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );

		const row = coreRow( page );
		await expect( row ).toBeVisible();
		await expect( row.locator( '.stringbook-language' ) ).toHaveValue(
			/pt\/default/
		);
		await attachScreenshot(
			'Projects',
			page.locator( '.stringbook-projects' )
		);

		await page.getByRole( 'link', { name: 'Synchronisation' } ).click();
		const status = page.locator( '#stringbook-sync-status' );
		await expect( status ).toContainText( 'Development' );
		await expect( status ).toContainText( 'Administration' );
		await attachScreenshot( 'Sync status', status );
	} );

	test( 'copies the shortcode of a project', async ( {
		admin,
		context,
		page,
	} ) => {
		await context.grantPermissions( [ 'clipboard-read' ] );
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );

		const row = coreRow( page );
		const tip = row.locator( '.stringbook-tip-content' );
		await expect( tip ).toBeHidden();
		await row.locator( 'summary' ).click();
		await expect( tip ).toBeVisible();
		await attachScreenshot(
			'Shortcode of a project',
			page.locator( 'body' )
		);

		await tip.getByRole( 'button', { name: 'Copy' } ).click();
		await expect(
			tip.getByRole( 'button', { name: 'Copied!' } )
		).toBeFocused();
		expect(
			await page.evaluate( () => window.navigator.clipboard.readText() )
		).toBe( '[stringbook path="wp/dev" locale="pt"]' );

		await page.keyboard.press( 'Escape' );
		await expect( tip ).toBeHidden();
		await expect( row.locator( 'summary' ) ).toBeFocused();

		await page.keyboard.press( 'Enter' );
		await expect( tip ).toBeVisible();
		await page.locator( 'h1' ).click();
		await expect( tip ).toBeHidden();
	} );

	test( 'opens the help of the shortcode from its tip', async ( {
		admin,
		page,
	} ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		await coreRow( page ).locator( 'summary' ).click();
		await page.getByRole( 'link', { name: 'All the attributes' } ).click();

		await expect(
			page.getByRole( 'link', { name: 'Help', exact: true } )
		).toHaveAttribute( 'aria-current', 'page' );
		const help = page.locator( '#stringbook-help-shortcode' );
		await expect( help ).toBeInViewport();
		await expect(
			help.getByRole( 'row', { name: 'with_options' } )
		).toBeVisible();
	} );

	test( 'updates a project at once', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );

		await page
			.getByRole( 'link', { name: 'Update WordPress now' } )
			.click();
		await expect( page.locator( '.notice' ).last() ).toContainText(
			'strings updated'
		);
	} );

	test( 'removes a project after confirming', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );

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
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );

		await page.getByRole( 'button', { name: 'Add project' } ).click();
		const row = page.locator( '.stringbook-projects tbody tr' ).last();
		await row.locator( 'input[name$="[path]"]' ).fill( 'wp/dev' );
		const language = row.locator( '.stringbook-language' );
		await language.click();
		await language.fill( 'pt' );
		const suggestion = page
			.locator( '.stringbook-autocomplete li' )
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
