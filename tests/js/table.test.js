/**
 * Tests of the block's front end (blocks/stringbook/view.js).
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
	const input = root.querySelector( '.stringbook-input-search' );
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

describe( 'Stringbook table', () => {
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

		expect( root.classList.contains( 'stringbook-js' ) ).toBe( true );
		expect( root.querySelector( '.stringbook-status' ).textContent ).toBe(
			'5 strings'
		);
		expect( root.querySelectorAll( 'tbody.stringbook-item' ) ).toHaveLength(
			5
		);
		expect( fetch ).not.toHaveBeenCalled();
	} );

	it( 'boxes placeholders and shows the plural forms', async () => {
		const root = await loadTable();
		const placeholders = Array.from(
			root.querySelectorAll( '.stringbook-placeholder' )
		).map( ( node ) => node.textContent );

		expect( placeholders ).toContain( '%s' );
		const item = Array.from(
			root.querySelectorAll( 'tbody.stringbook-item' )
		).find( ( node ) => node.textContent.includes( '%s posts' ) );
		expect( item.textContent ).toContain( '%s artigos' );
		expect( item.querySelectorAll( 'tr' ).length ).toBeGreaterThan( 1 );
	} );

	it( 'shows the context and the short catalog label', async () => {
		const root = await loadTable();
		const item = Array.from(
			root.querySelectorAll( 'tbody.stringbook-item' )
		).find( ( node ) => node.textContent.includes( 'Publicar' ) );

		expect(
			item.querySelector( '.stringbook-meta' ).textContent
		).toContain( 'verb' );
		expect( root.textContent ).toContain( 'Administration' );
	} );

	it( 'links strings to their platform', async () => {
		const root = await loadTable();
		const link = root.querySelector(
			'.stringbook-results a[href*="translate.wordpress.org"]'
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
		expect( root.querySelector( '.stringbook-status' ).textContent ).toBe(
			'1 string'
		);
		expect(
			root.querySelector( '.stringbook-results mark' ).textContent
		).toMatch( /post/i );
		expect(
			new URL( window.location.href ).searchParams.get( 'stringbook_s' )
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
		expect( marks( '.stringbook-original' ) ).toEqual( [] );
		expect( marks( '.stringbook-translation' ) ).toEqual( [
			'Mover',
			'para',
			'o',
			'lixo',
		] );
	} );

	it( 'marks zero width characters wherever they are, but not joiners', async () => {
		vi.useFakeTimers();
		const root = await loadTable();
		const result = initialData();
		result.total = 1;
		result.items = [
			Object.assign( {}, result.items[ 0 ], {
				singular: 'Image',
				plural: '',
				translations: [
					'\uFEFFImagem\u200Bde %s\u2060ok \u200C\u{1F469}\u200D\u{1F4BB} ',
				],
			} ),
		];
		fetch.mockImplementation( () => jsonResponse( result ) );

		type( root, 'imagem' );
		vi.advanceTimersByTime( 400 );
		vi.useRealTimers();
		await flush();

		const cell = root.querySelector( '.stringbook-translation' );
		const marks = Array.from(
			cell.querySelectorAll( '.stringbook-invisible' ),
			( node ) => [ node.textContent, node.title ]
		);
		// The leading byte order mark is not taken for a leading space.
		expect( marks ).toEqual( [
			[ 'BOM', 'byte order mark (zero width no-break space)' ],
			[ 'ZWSP', 'zero width space' ],
			[ 'WJ', 'word joiner' ],
			[ '·', 'space' ],
		] );
		expect( cell.querySelector( 'mark' ).textContent ).toBe( 'Imagem' );
		expect(
			cell.querySelector( '.stringbook-placeholder' ).textContent
		).toBe( '%s' );
		expect( cell.textContent ).toContain(
			'\u200C\u{1F469}\u200D\u{1F4BB}'
		);
	} );

	it( 'asks for one catalog when the Project filter changes', async () => {
		const root = await loadTable();
		const select = root.querySelector( '.stringbook-input-project' );
		select.value = select.options[ 2 ].value;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();

		expect( lastUrl( fetch ).searchParams.get( 'catalog' ) ).toBe(
			select.options[ 2 ].value
		);
		expect(
			new URL( window.location.href ).searchParams.get(
				'stringbook_project'
			)
		).toBe( select.options[ 2 ].value );
	} );

	it( 'sends the search options', async () => {
		const root = await loadTable();
		root.querySelector( '.stringbook-input-case' ).checked = true;
		root.querySelector(
			'.stringbook-input-scope[value="translation"]'
		).checked = true;
		root.querySelector( '.stringbook-input-with[value="plural"]' ).checked =
			true;
		root.querySelector( '.stringbook-form' ).dispatchEvent(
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
		root.querySelector( '.stringbook-form' ).dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
		await flush();

		expect( root.querySelector( '.stringbook-status' ).textContent ).toBe(
			'The search failed. Please try again.'
		);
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
		root.stringbookTable.render( many );

		const next = Array.from(
			root.querySelectorAll( '.stringbook-pagination button' )
		).find( ( button ) =>
			/Next/.test( button.textContent + button.title )
		);
		expect( next ).toBeDefined();
		next.click();
		await flush();

		expect( lastUrl( fetch ).searchParams.get( 'page' ) ).toBe( '2' );
		expect(
			new URL( window.location.href ).searchParams.get(
				'stringbook_page'
			)
		).toBe( '2' );
	} );

	it( 'never touches the address in the block editor', async () => {
		document.body.innerHTML = '';
		await loadTable();
		const root = document.querySelector( '.stringbook' );
		const preview = root.cloneNode( true );
		document.body.appendChild( preview );

		const table = window.stringbookTable.mount( preview );
		expect( table.preview ).toBe( true );
		type( preview, 'post' );
		preview
			.querySelector( '.stringbook-form' )
			.dispatchEvent(
				new Event( 'submit', { bubbles: true, cancelable: true } )
			);
		await flush();

		expect( fetch ).toHaveBeenCalled();
		expect( window.location.search ).toBe( '' );
		expect( window.stringbookTable.mount( null ) ).toBeNull();
	} );
} );
