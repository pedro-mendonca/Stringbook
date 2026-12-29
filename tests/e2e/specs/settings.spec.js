/**
 * End-to-end tests of the settings page.
 */
const { test, expect } = require( '../coverage' );
const {
	syncProjects,
	removeProjects,
	answerRoute,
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

		// The button goes back to "Copy" after a while.
		await expect( tip.locator( '.stringbook-copy' ) ).toHaveText( 'Copy' );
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

	test( 'says how an update went', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		const update = page.getByRole( 'link', {
			name: 'Update WordPress now',
		} );
		const notice = page.locator( '.stringbook-action-notice' );
		const route = 'admin/projects/core/sync';

		for ( const [ messages, type, text ] of [
			[ [], 'success', 'Updated: no changes since the last download.' ],
			[
				[
					{ level: 'success', message: 'One is updated.' },
					{ level: 'warning', message: 'Another is empty.' },
				],
				'warning',
				'Another is empty.',
			],
			[
				[
					{ level: 'error', message: 'One failed.' },
					{ level: 'warning', message: 'Another is empty.' },
				],
				'error',
				'One failed.',
			],
		] ) {
			await answerRoute( page, route, { messages } );
			await update.click();
			await expect( notice ).toHaveClass(
				new RegExp( 'notice-' + type )
			);
			await expect( notice ).toContainText( text );

			await notice
				.getByRole( 'button', { name: 'Dismiss this notice.' } )
				.click();
			await expect( notice ).toHaveCount( 0 );
		}

		await answerRoute( page, route, { message: 'The site is busy.' }, 500 );
		await update.click();
		await expect( notice ).toHaveClass( /notice-error/ );
		await expect( notice ).toContainText( 'The site is busy.' );
		// It can be tried again.
		await expect( update ).not.toHaveAttribute( 'aria-disabled' );
	} );

	test( 'updates a project once, however many clicks', async ( {
		admin,
		page,
	} ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		let requests = 0;
		let answer;
		const wait = new Promise( ( resolve ) => {
			answer = resolve;
		} );
		await page.route(
			( url ) =>
				decodeURIComponent( url.href ).includes( 'projects/core/sync' ),
			async ( route ) => {
				requests++;
				await wait;
				await route.fulfill( { json: { messages: [] } } );
			}
		);

		const update = page.getByRole( 'link', {
			name: 'Update WordPress now',
		} );
		await update.click();
		await expect( update ).toHaveAttribute( 'aria-disabled', 'true' );
		// Playwright itself would wait for the link to be enabled.
		await update.dispatchEvent( 'click' );
		answer();

		await expect( page.locator( '.stringbook-action-notice' ) ).toHaveCount(
			1
		);
		expect( requests ).toBe( 1 );
	} );

	test( 'keeps a project that could not be removed', async ( {
		admin,
		page,
	} ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		const remove = coreRow( page ).getByRole( 'button', {
			name: 'Remove WordPress',
		} );

		// Not confirmed: nothing happens.
		page.once( 'dialog', ( dialog ) => dialog.dismiss() );
		await remove.click();
		await expect( coreRow( page ) ).toBeVisible();
		await expect( page.locator( '.stringbook-action-notice' ) ).toHaveCount(
			0
		);

		await answerRoute(
			page,
			'admin/projects/core',
			{ message: 'This project no longer exists.' },
			404
		);
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await remove.click();
		await expect( page.locator( '.stringbook-action-notice' ) ).toHaveText(
			/This project no longer exists\./
		);
		await expect( coreRow( page ) ).toBeVisible();
		await expect( remove ).toBeEnabled();
	} );

	test( 'finds a project by its name', async ( { admin, page } ) => {
		syncProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		const add = page.getByRole( 'button', { name: 'Add project' } );
		const row = page.locator( '.stringbook-projects tbody tr' ).last();
		const input = ( name ) => row.locator( `[name$="[${ name }]"]` );
		const language = row.locator( '.stringbook-language' );
		const suggestions = page.locator(
			'.stringbook-autocomplete:visible li'
		);

		// Not on the site: its name and path.
		await add.click();
		await input( 'path' ).pressSequentially( 'archive' );
		await expect(
			page.locator( '.ui-helper-hidden-accessible' ).filter( {
				hasText: 'Nothing found.',
			} )
		).toHaveCount( 1 );
		await expect( suggestions ).toHaveCount( 0 );
		await input( 'path' ).fill( 'meta' );
		await expect( suggestions ).toHaveText( [ /^Meta\s*meta$/ ] );
		// Moving through the list keeps what was typed.
		await page.keyboard.press( 'ArrowDown' );
		await expect( input( 'path' ) ).toHaveValue( 'meta' );
		await page.keyboard.press( 'Enter' );
		await expect( input( 'label' ) ).toHaveValue( 'Meta' );
		await expect( language ).toHaveValue( '' );

		// A new row goes away without asking.
		await row.locator( '.stringbook-remove' ).click();
		await expect( input( 'path' ) ).toHaveValue( 'wp/dev' );
		await expect( input( 'label' ) ).toBeFocused();

		// Already on the site: its language and sub-projects too.
		await add.click();
		await input( 'label' ).fill( 'Core' );
		await input( 'path' ).pressSequentially( 'wp/dev' );
		await suggestions
			.filter( { hasText: 'on this site (pt/default)' } )
			.click();
		await expect( input( 'label' ) ).toHaveValue( 'Core' );
		await expect( language ).toHaveValue( 'pt/default' );
		await expect( input( 'subprojects' ) ).toBeChecked();
	} );

	test( 'takes a typed language, and says what is missing', async ( {
		admin,
		page,
	} ) => {
		removeProjects();
		await admin.visitAdminPage( 'options-general.php', 'page=stringbook' );
		await page.getByRole( 'button', { name: 'Add project' } ).click();
		const row = page.locator( '.stringbook-projects tbody tr' ).last();
		const path = row.locator( '[name$="[path]"]' );
		const locale = row.locator( '[name$="[locale]"]' );
		const set = row.locator( '[name$="[options][set]"]' );
		const language = row.locator( '.stringbook-language' );
		const suggestions = page.locator(
			'.stringbook-autocomplete:visible li'
		);

		await language.click();
		await expect( suggestions ).toHaveText( [
			'Choose the project first.',
		] );

		// The set is GlotPress's default one unless typed.
		await language.fill( 'PT' );
		await language.press( 'Tab' );
		await expect( language ).toHaveValue( 'pt/default' );
		await language.fill( 'pt/ao90' );
		await language.press( 'Tab' );
		await expect( locale ).toHaveValue( 'pt' );
		await expect( set ).toHaveValue( 'ao90' );
		await language.fill( '' );
		await language.press( 'Tab' );
		await expect( locale ).toHaveValue( '' );

		// A failure is not remembered: the next try asks again.
		await path.fill( 'wp/missing' );
		await language.click();
		await expect( suggestions ).toHaveClass( [ /ui-state-disabled/ ] );
		await path.fill( 'wp/dev' );
		await language.click();
		await expect( suggestions ).toHaveCount( 2 );

		// The only row left: the keyboard goes to "Add project".
		await page.keyboard.press( 'Escape' );
		const rows = page.locator( '.stringbook-projects tbody tr' );
		for ( let left = await rows.count(); left > 0; left-- ) {
			await rows.last().locator( '.stringbook-remove' ).click();
		}
		await expect(
			page.getByRole( 'button', { name: 'Add project' } )
		).toBeFocused();
	} );
} );
