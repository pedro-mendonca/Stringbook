/**
 * End-to-end tests of the block in the editor.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	PROJECT,
	syncProjects,
	removeProjects,
	attachScreenshot,
} = require( '../utils' );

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
		const { label, ...definition } = PROJECT;
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await admin.createNewPost();
		await editor.insertBlock( {
			name: 'translation-lookup/table',
			attributes: { projects: [ definition ] },
		} );

		const preview = editor.canvas.locator( '.translation-lookup' );
		await expect(
			preview.locator( '.translation-lookup-status' )
		).toHaveText( '5 strings' );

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
		await expect(
			preview.locator( '.translation-lookup-status' )
		).toHaveText( '2 strings' );
		await attachScreenshot( 'Editor preview', preview );

		expect( errors ).toEqual( [] );
	} );
} );
