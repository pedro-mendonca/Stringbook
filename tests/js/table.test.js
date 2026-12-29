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

/**
 * Submits the search form, which searches without the pause of typing.
 *
 * @param {HTMLElement} root Block.
 */
function submit( root ) {
	root.querySelector( '.stringbook-form' ).dispatchEvent(
		new Event( 'submit', { bubbles: true, cancelable: true } )
	);
}

/**
 * Shows only one string, the first of the fixture with some values changed.
 *
 * @param {HTMLElement} root   Block.
 * @param {Object}      values Values to change.
 */
function renderString( root, values ) {
	const [ item ] = initialData().items;
	root.stringbookTable.render( {
		total: 1,
		page: 1,
		pages: 1,
		items: [ { ...item, ...values } ],
	} );
}

/**
 * The texts of the elements that match a selector.
 *
 * @param {HTMLElement} root     Block.
 * @param {string}      selector Selector.
 *
 * @return {string[]} Texts.
 */
function texts( root, selector ) {
	return Array.from(
		root.querySelectorAll( selector ),
		( node ) => node.textContent
	);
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

	it( 'searches when an option changes', async () => {
		const root = await loadTable( { include: 'core|wp/dev' } );
		const scope = root.querySelector(
			'.stringbook-input-scope[value="original"]'
		);
		scope.checked = true;
		scope.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await flush();

		const { searchParams } = lastUrl( fetch );
		expect( searchParams.get( 'scope' ) ).toBe( 'original' );
		expect( searchParams.get( 'include' ) ).toBe( 'core|wp/dev' );
		expect(
			new URL( window.location.href ).searchParams.get(
				'stringbook_scope'
			)
		).toBe( 'original' );
	} );

	it( 'asks for a longer search instead of sending a short one', async () => {
		const root = await loadTable();
		type( root, 'p' );
		submit( root );
		await flush();

		expect( root.querySelector( '.stringbook-status' ).textContent ).toBe(
			'Type at least 2 characters.'
		);
		expect( fetch ).not.toHaveBeenCalled();
	} );

	it( 'drops the answer of a search that a newer one replaced', async () => {
		const root = await loadTable();
		const signals = [];
		fetch.mockImplementation( ( url, { signal } ) => {
			signals.push( signal );
			if ( signals.length > 1 ) {
				return jsonResponse( { ...initialData(), total: 2 } );
			}
			return new Promise( ( resolve, reject ) =>
				signal.addEventListener( 'abort', () =>
					reject( signal.reason )
				)
			);
		} );

		submit( root );
		await flush();
		submit( root );
		await flush();

		expect( signals[ 0 ].aborted ).toBe( true );
		expect( signals[ 1 ].aborted ).toBe( false );
		expect( root.querySelector( '.stringbook-status' ).textContent ).toBe(
			'2 strings'
		);
	} );

	it( 'sorts by a column: A to Z, Z to A, then the default order', async () => {
		const root = await loadTable();
		const button = () =>
			root.querySelector( '.stringbook-sort[data-sort="original"]' );
		const steps = [
			[ 'Sort by Original, A to Z', 'original', 'asc', 'ascending' ],
			[ 'Sort by Original, Z to A', 'original', 'desc', 'descending' ],
			[ 'Back to the default order', null, null, 'none' ],
		];

		for ( const [ title, orderby, order, ariaSort ] of steps ) {
			expect( button().title ).toBe( title );
			button().click();
			await flush();

			const { searchParams } = lastUrl( fetch );
			expect( searchParams.get( 'orderby' ) ).toBe( orderby );
			expect( searchParams.get( 'order' ) ).toBe( order );
			expect( button().closest( 'th' ).getAttribute( 'aria-sort' ) ).toBe(
				ariaSort
			);
			// The table is new, but the keyboard stays on the same header.
			expect( document.activeElement ).toBe( button() );
		}
	} );

	it( 'has plain headers when sorting is off', async () => {
		const root = await loadTable( { sortable: false } );

		expect( root.querySelector( '.stringbook-sort' ) ).toBeNull();
		expect( texts( root, 'th' ) ).toEqual( [
			'Original',
			'Translation',
			'Project',
		] );
	} );

	it( 'gives a repeated table its own parameters, and restores its search', async () => {
		window.history.replaceState(
			null,
			'',
			'/glossary/?stringbook2_s=post&stringbook2_scope=translation' +
				'&stringbook2_with=comment,plural&stringbook2_case=1' +
				'&stringbook2_project=2&stringbook2_per_page=25' +
				'&stringbook2_sort=original&stringbook2_order=desc&stringbook2_page=3'
		);
		fetch.mockImplementation( () =>
			jsonResponse( { ...initialData(), page: 3 } )
		);
		await loadTable( {}, 2 );
		await flush();
		const [ first, second ] = document.querySelectorAll( '.stringbook' );

		// Only the second table had a search.
		expect( fetch ).toHaveBeenCalledTimes( 1 );
		expect( Object.fromEntries( lastUrl( fetch ).searchParams ) ).toEqual(
			expect.objectContaining( {
				s: 'post',
				scope: 'translation',
				with: 'comment,plural',
				case: '1',
				catalog: '2',
				per_page: '25',
				orderby: 'original',
				order: 'desc',
				page: '3',
			} )
		);
		expect( first.querySelector( '.stringbook-input-search' ).value ).toBe(
			''
		);
		expect( first.querySelector( '.stringbook-input-search' ).name ).toBe(
			'stringbook_s'
		);
		expect( second.querySelector( '.stringbook-input-search' ).name ).toBe(
			'stringbook2_s'
		);
		// The address still has the whole search.
		expect(
			Object.fromEntries( new URL( window.location.href ).searchParams )
		).toEqual( {
			stringbook2_s: 'post',
			stringbook2_scope: 'translation',
			stringbook2_with: 'comment,plural',
			stringbook2_case: '1',
			stringbook2_project: '2',
			stringbook2_per_page: '25',
			stringbook2_sort: 'original',
			stringbook2_order: 'desc',
			stringbook2_page: '3',
		} );
	} );

	it( 'leaves a repeated table without a search as the server sent it', async () => {
		await loadTable( {}, 3 );
		await flush();

		expect( fetch ).not.toHaveBeenCalled();
		expect(
			Array.from(
				document.querySelectorAll( '.stringbook-input-search' ),
				( input ) => input.name
			)
		).toEqual( [ 'stringbook_s', 'stringbook2_s', 'stringbook3_s' ] );
	} );

	it( 'links each string when there is no project column', async () => {
		const root = await loadTable( { showProjects: false } );
		const link = root.querySelector( '.stringbook-original a' );

		expect( root.querySelector( '.stringbook-project' ) ).toBeNull();
		expect( link.getAttribute( 'aria-label' ) ).toBe( 'Open in GlotPress' );
		expect( link.href ).toBe( initialData().items[ 0 ].link );
		expect( link.rel ).toBe( 'noopener' );
	} );

	it( 'names the project without a link when links are off', async () => {
		const root = await loadTable( { showLinks: false } );
		const project = root.querySelector( '.stringbook-project' );

		expect( project.textContent ).toBe( 'Development' );
		expect( project.querySelector( 'span' ).title ).toBe(
			'WordPress - 7.2.x - Development'
		);
		expect( root.querySelector( '.stringbook-results a' ) ).toBeNull();
	} );

	it( 'labels the plural forms with the numbers they are for', async () => {
		const root = await loadTable();
		const plural = {
			singular: '%s post',
			plural: '%s posts',
			translations: [ '%s wpis', '%s wpisy', '%s wpisów' ],
		};
		const labels = '.stringbook-translation .stringbook-form-label';

		renderString( root, {
			...plural,
			catalog: {
				id: 1,
				name: 'Development',
				plurals: [ '1', '2, 3, 4…', '0, 5, 6…' ],
			},
		} );
		expect( texts( root, labels ) ).toEqual( [
			'1',
			'2, 3, 4…',
			'0, 5, 6…',
		] );
		expect( root.querySelector( labels ).title ).toBe(
			'Used for numbers like these'
		);
		// The plural faces the second and third forms.
		expect(
			root.querySelector( '.stringbook-original.stringbook-cont' ).rowSpan
		).toBe( 2 );

		// Without the language's rule, only their order is known.
		renderString( root, {
			...plural,
			catalog: { id: 1, name: 'Development', plurals: null },
		} );
		expect( texts( root, labels ) ).toEqual( [
			'Form 1',
			'Form 2',
			'Form 3',
		] );
	} );

	it( 'shows a plural string without a translation', async () => {
		const root = await loadTable();
		renderString( root, { plural: 'Posts', translations: [] } );

		expect( texts( root, '.stringbook-translation' ) ).toHaveLength( 1 );
		expect( root.querySelector( '.stringbook-translation' ).rowSpan ).toBe(
			2
		);
		expect(
			root.querySelector( '.stringbook-translation .stringbook-text' )
				.textContent
		).toBe( '' );
	} );

	it( 'lists the references below the original', async () => {
		const root = await loadTable( { showRefs: true } );
		renderString( root, {
			references: [ 'wp-admin/edit.php:20', 'wp-includes/post.php:10' ],
		} );

		const references = root.querySelector(
			'.stringbook-original .stringbook-references'
		);
		expect( references.open ).toBe( false );
		expect( texts( references, 'li code' ) ).toEqual( [
			'wp-admin/edit.php:20',
			'wp-includes/post.php:10',
		] );

		// Below the plural, when there is one.
		renderString( root, {
			plural: 'Posts',
			translations: [ 'Artigo', 'Artigos' ],
		} );
		expect(
			root.querySelector(
				'.stringbook-original.stringbook-cont .stringbook-references'
			)
		).not.toBeNull();
	} );

	it.each( [
		[ 'references', 'edit.php', '.stringbook-references' ],
		[ 'comments', 'Number', '.stringbook-comment' ],
	] )(
		'opens the %s when the search is in them',
		async ( scope, term, selector ) => {
			const root = await loadTable( {
				showRefs: false,
				showComments: false,
			} );
			expect( root.querySelector( selector ) ).toBeNull();

			root.querySelector(
				'.stringbook-input-scope[value="' + scope + '"]'
			).checked = true;
			type( root, term );
			submit( root );
			await flush();

			const open = Array.from( root.querySelectorAll( selector ) );
			expect( open.length ).toBeGreaterThan( 0 );
			expect( open.every( ( details ) => details.open ) ).toBe( true );
			expect( texts( root, selector + ' mark' ) ).toEqual( [ term ] );
		}
	);

	it( 'marks spaces, tabs and line breaks that nothing would show', async () => {
		const root = await loadTable();
		renderString( root, {
			singular: '\tOne two\nthree ',
			translations: [ 'Um' ],
		} );

		const text = root.querySelector(
			'.stringbook-original .stringbook-text'
		);
		expect( text.textContent ).toBe( '→One two↵three·' );
		expect(
			Array.from(
				text.querySelectorAll( '.stringbook-invisible' ),
				( node ) => node.title
			)
		).toEqual( [ 'tab', 'line break', 'space' ] );
		expect( text.querySelectorAll( 'br' ) ).toHaveLength( 1 );
	} );

	describe( 'pagination', () => {
		let root;

		beforeEach( async () => {
			fetch.mockImplementation( ( url ) =>
				jsonResponse( {
					...initialData(),
					total: 50,
					pages: 5,
					page: Number( new URL( url ).searchParams.get( 'page' ) ),
				} )
			);
			root = await loadTable();
			root.stringbookTable.render( {
				...initialData(),
				total: 50,
				pages: 5,
				page: 2,
			} );
		} );

		const input = () => root.querySelector( '.stringbook-page-input' );
		const disabled = () =>
			Array.from(
				root.querySelectorAll( '.stringbook-pagination button' ),
				( button ) => button.disabled
			);

		it( 'goes to the first and last pages, and stops there', async () => {
			expect( disabled() ).toEqual( [ false, false, false, false ] );

			root.querySelector( '.stringbook-last' ).click();
			await flush();
			expect( input().value ).toBe( '5' );
			expect( disabled() ).toEqual( [ false, false, true, true ] );

			root.querySelector( '.stringbook-first' ).click();
			await flush();
			expect( input().value ).toBe( '1' );
			expect( disabled() ).toEqual( [ true, true, false, false ] );
		} );

		it( 'goes to a typed page with Enter', async () => {
			const press = ( key ) =>
				input().dispatchEvent(
					new window.KeyboardEvent( 'keydown', {
						key,
						cancelable: true,
					} )
				);
			input().value = '4';
			press( '4' );
			await flush();
			expect( fetch ).not.toHaveBeenCalled();

			press( 'Enter' );
			await flush();
			expect( lastUrl( fetch ).searchParams.get( 'page' ) ).toBe( '4' );
		} );

		it.each( [
			[ '99', '5' ],
			[ '-3', '1' ],
		] )( 'takes page %s as page %s', async ( typed, page ) => {
			input().value = typed;
			input().dispatchEvent( new Event( 'change' ) );
			await flush();

			expect( lastUrl( fetch ).searchParams.get( 'page' ) ).toBe( page );
		} );

		it( 'stays on the page when what is typed is not a number', async () => {
			input().value = '';
			input().dispatchEvent( new Event( 'change' ) );
			await flush();

			expect( input().value ).toBe( '2' );
			expect( fetch ).not.toHaveBeenCalled();
		} );

		it( 'scrolls back to the top of the table only when it is out of view', async () => {
			root.scrollIntoView = vi.fn();
			root.querySelector( '.stringbook-next' ).click();
			expect( root.scrollIntoView ).not.toHaveBeenCalled();

			root.getBoundingClientRect = () => ( { top: -200 } );
			root.querySelector( '.stringbook-next' ).click();
			expect( root.scrollIntoView ).toHaveBeenCalledTimes( 1 );
		} );
	} );
} );
