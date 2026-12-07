/**
 * Tests of the block's front end (blocks/translation-lookup/view.js).
 */

/**
 * External dependencies
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import { loadTable, initialData, jsonResponse, flush } from './utils';

/**
 * Types in the search field.
 *
 * @param {HTMLElement} root Block.
 * @param {string}      text Search.
 */
function type( root, text ) {
	const input = root.querySelector( '.translation-lookup-input-search' );
	input.value = text;
	input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
}

/**
 * The URL a mocked fetch() was last called with.
 *
 * @param {import('vitest').Mock} fetch Mock.
 *
 * @return {URL} URL.
 */
function lastUrl( fetch ) {
	return new URL( fetch.mock.calls[ fetch.mock.calls.length - 1 ][ 0 ] );
}

describe( 'Translation Lookup table', () => {
	let fetch;

	beforeEach( () => {
		window.history.replaceState( null, '', '/glossary/' );
		fetch = vi.fn( () => jsonResponse( initialData() ) );
		window.fetch = fetch;
	} );

	afterEach( () => {
		vi.useRealTimers();
		document.body.innerHTML = '';
	} );

	it( 'renders the first page from the page, without a request', async () => {
		const root = await loadTable();

		expect( root.classList.contains( 'translation-lookup-js' ) ).toBe(
			true
		);
		expect(
			root.querySelector( '.translation-lookup-status' ).textContent
		).toBe( '5 strings' );
		expect(
			root.querySelectorAll( 'tbody.translation-lookup-item' )
		).toHaveLength( 5 );
		expect( fetch ).not.toHaveBeenCalled();
	} );

	it( 'boxes placeholders and shows the plural forms', async () => {
		const root = await loadTable();
		const placeholders = Array.from(
			root.querySelectorAll( '.translation-lookup-placeholder' )
		).map( ( node ) => node.textContent );

		expect( placeholders ).toContain( '%s' );
		const item = Array.from(
			root.querySelectorAll( 'tbody.translation-lookup-item' )
		).find( ( node ) => node.textContent.includes( '%s posts' ) );
		expect( item.textContent ).toContain( '%s artigos' );
		expect( item.querySelectorAll( 'tr' ).length ).toBeGreaterThan( 1 );
	} );

	it( 'shows the context and the short catalog label', async () => {
		const root = await loadTable();
		const item = Array.from(
			root.querySelectorAll( 'tbody.translation-lookup-item' )
		).find( ( node ) => node.textContent.includes( 'Publicar' ) );

		expect(
			item.querySelector( '.translation-lookup-meta' ).textContent
		).toContain( 'verb' );
		expect( root.textContent ).toContain( 'Administration' );
	} );

	it( 'links strings to their platform', async () => {
		const root = await loadTable();
		const link = root.querySelector(
			'.translation-lookup-results a[href*="translate.wordpress.org"]'
		);

		expect( link ).not.toBeNull();
		expect( link.title ).toContain( 'Open in GlotPress' );
		expect( link.target ).toBe( '_blank' );
	} );

	it( 'searches after a pause, and keeps the search in the URL', async () => {
		vi.useFakeTimers();
		const root = await loadTable();
		const result = initialData();
		result.total = 1;
		result.items = [ result.items[ 0 ] ];
		fetch.mockImplementation( () => jsonResponse( result ) );

		type( root, 'post' );
		expect( fetch ).not.toHaveBeenCalled();
		vi.advanceTimersByTime( 400 );
		expect( fetch ).toHaveBeenCalledTimes( 1 );

		const url = lastUrl( fetch );
		expect( url.searchParams.get( 's' ) ).toBe( 'post' );
		expect( url.searchParams.get( 'scope' ) ).toBe( 'any' );
		expect( url.searchParams.get( 'catalog' ) ).toBe( '0' );
		expect( url.searchParams.get( 'projects' ) ).toBe( 'core' );
		expect( url.searchParams.get( 'page' ) ).toBe( '1' );

		vi.useRealTimers();
		await flush();
		expect(
			root.querySelector( '.translation-lookup-status' ).textContent
		).toBe( '1 string' );
		expect(
			root.querySelector( '.translation-lookup-results mark' ).textContent
		).toMatch( /post/i );
		expect(
			new URL( window.location.href ).searchParams.get( 'lookup_s' )
		).toBe( 'post' );
	} );

	it( 'highlights a word of one letter only as a whole word', async () => {
		vi.useFakeTimers();
		const root = await loadTable();
		const result = initialData();
		result.total = 1;
		result.items = [
			Object.assign( {}, result.items[ 0 ], {
				singular: 'Move to Trash',
				plural: '',
				translations: [ 'Mover para o lixo' ],
			} ),
		];
		fetch.mockImplementation( () => jsonResponse( result ) );

		type( root, 'mover para o lixo' );
		vi.advanceTimersByTime( 400 );
		vi.useRealTimers();
		await flush();

		const marks = ( selector ) =>
			Array.from(
				root.querySelectorAll( selector + ' mark' ),
				( mark ) => mark.textContent
			);
		// Not the "o" of "Move" and "to".
		expect( marks( '.translation-lookup-original' ) ).toEqual( [] );
		expect( marks( '.translation-lookup-translation' ) ).toEqual( [
			'Mover',
			'para',
			'o',
			'lixo',
		] );
	} );

	it( 'asks for one catalog when the Project filter changes', async () => {
		const root = await loadTable();
		const select = root.querySelector(
			'.translation-lookup-input-project'
		);
		select.value = select.options[ 2 ].value;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();

		expect( lastUrl( fetch ).searchParams.get( 'catalog' ) ).toBe(
			select.options[ 2 ].value
		);
		expect(
			new URL( window.location.href ).searchParams.get( 'lookup_project' )
		).toBe( select.options[ 2 ].value );
	} );

	it( 'sends the search options', async () => {
		const root = await loadTable();
		root.querySelector( '.translation-lookup-input-case' ).checked = true;
		root.querySelector(
			'.translation-lookup-input-scope[value="translation"]'
		).checked = true;
		root.querySelector(
			'.translation-lookup-input-with[value="plural"]'
		).checked = true;
		root.querySelector( '.translation-lookup-form' ).dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
		await flush();

		const url = lastUrl( fetch );
		expect( url.searchParams.get( 'case' ) ).toBe( '1' );
		expect( url.searchParams.get( 'scope' ) ).toBe( 'translation' );
		expect( url.searchParams.get( 'with' ) ).toBe( 'plural' );
	} );

	it( 'says so when the search fails', async () => {
		const root = await loadTable();
		fetch.mockImplementation( () => jsonResponse( {}, 500 ) );
		root.querySelector( '.translation-lookup-form' ).dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
		await flush();

		expect(
			root.querySelector( '.translation-lookup-status' ).textContent
		).toBe( 'The search failed. Please try again.' );
		expect( root.hasAttribute( 'aria-busy' ) ).toBe( false );
	} );

	it( 'pages through the results', async () => {
		const many = initialData();
		many.total = 25;
		many.pages = 3;
		fetch.mockImplementation( () =>
			jsonResponse( Object.assign( {}, many, { page: 2 } ) )
		);
		const root = await loadTable();
		root.translationLookupTable.render( many );

		const next = Array.from(
			root.querySelectorAll( '.translation-lookup-pagination button' )
		).find( ( button ) =>
			/Next/.test( button.textContent + button.title )
		);
		expect( next ).toBeDefined();
		next.click();
		await flush();

		expect( lastUrl( fetch ).searchParams.get( 'page' ) ).toBe( '2' );
		expect(
			new URL( window.location.href ).searchParams.get( 'lookup_page' )
		).toBe( '2' );
	} );

	it( 'never touches the address in the block editor', async () => {
		document.body.innerHTML = '';
		await loadTable();
		const root = document.querySelector( '.translation-lookup' );
		const preview = root.cloneNode( true );
		document.body.appendChild( preview );

		const table = window.translationLookupTable.mount( preview );
		expect( table.preview ).toBe( true );
		type( preview, 'post' );
		preview
			.querySelector( '.translation-lookup-form' )
			.dispatchEvent(
				new Event( 'submit', { bubbles: true, cancelable: true } )
			);
		await flush();

		expect( fetch ).toHaveBeenCalled();
		expect( window.location.search ).toBe( '' );
		expect( window.translationLookupTable.mount( null ) ).toBeNull();
	} );
} );
