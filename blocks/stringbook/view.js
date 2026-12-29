/**
 * Front end of the Stringbook block: search and paging over REST.
 */
( function () {
	'use strict';

	var DEBOUNCE = 300;

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	/**
	 * The sort icon of a column header: a triangle up and a triangle down,
	 * the one of the current order solid (the CSS fades the others).
	 *
	 * @param {string} order 'asc', 'desc' or '' when the column is not sorted.
	 * @return {SVGElement} The icon.
	 */
	function sortIcon( order ) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute(
			'class',
			'stringbook-sort-icon' + ( order ? ' is-' + order : '' )
		);
		svg.setAttribute( 'viewBox', '0 0 10 16' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		[
			[ 'asc', 'M1 7 5 2 9 7Z' ],
			[ 'desc', 'M1 9 5 14 9 9Z' ],
		].forEach( function ( triangle ) {
			var path = document.createElementNS( ns, 'path' );
			path.setAttribute( 'class', 'stringbook-sort-' + triangle[ 0 ] );
			path.setAttribute( 'd', triangle[ 1 ] );
			svg.appendChild( path );
		} );
		return svg;
	}

	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return template.replace( /%(?:(\d+)\$)?[sd]/g, function ( match, n ) {
			var value = n ? args[ n - 1 ] : args[ i++ ];
			return value === undefined ? match : String( value );
		} );
	}

	function escapeRegExp( text ) {
		return text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	/**
	 * Words and "quoted phrases" of a search, as the server reads them
	 * (Stringbook\Database::parse_terms).
	 *
	 * @param {string} search The search.
	 */
	function parseTerms( search ) {
		var terms = [];
		// A phrase closes with a quote at the end of a word, so quotes inside it
		// (`"All <span class="count">"`) stay part of it.
		var re = /(?:^|\s)(?:"([\s\S]*?)"(?=\s|$)|"([\s\S]*)$|([^\s]+))/g;
		var match;
		while ( ( match = re.exec( search ) ) && terms.length < 10 ) {
			var term = match[ 3 ]
				? match[ 3 ]
				: ( match[ 2 ] !== undefined ? match[ 2 ] : match[ 1 ] )
						.replace( /\s+/g, ' ' )
						.trim();
			if ( term && terms.indexOf( term ) === -1 ) {
				terms.push( term );
			}
		}
		return terms;
	}

	/**
	 * The words of one character in a search, outside quotes: they count only
	 * as whole words (Stringbook\Database::single_letters).
	 *
	 * @param {string} search The search.
	 */
	function singleLetters( search ) {
		var letters = [];
		var re = /(?:^|\s)(?:"([\s\S]*?)"(?=\s|$)|"([\s\S]*)$|([^\s]+))/g;
		var match;
		while ( ( match = re.exec( search ) ) ) {
			if ( match[ 3 ] && /^\S$/u.test( match[ 3 ] ) ) {
				letters.push( match[ 3 ] );
			}
		}
		return letters;
	}

	/**
	 * Appends text with its printf placeholders (%s, %d, %1$s…) in boxes, as
	 * GlotPress shows them; they are not translated. Same pattern as GlotPress.
	 */
	var PLACEHOLDER = /(%(?:\d+\$(?:\d+)?)?[bcdefgosuxEFGX])/;
	function appendPlaceholders( parent, text, t ) {
		text.split( PLACEHOLDER ).forEach( function ( part, i ) {
			if ( ! part ) {
				return;
			}
			if ( i % 2 ) {
				parent.appendChild(
					el( 'span', 'stringbook-placeholder', part )
				);
			} else {
				appendZeroWidth( parent, part, t );
			}
		} );
	}

	/**
	 * Appends text with its zero width characters marked wherever they are,
	 * one mark each, as nothing shows them: a byte order mark pasted along
	 * with text copied from a file, for example. The zero width joiner and
	 * non-joiner are left alone: scripts and emoji need them, and a mark would
	 * split what they join. Same characters as GlotPress.
	 */
	var ZERO_WIDTH = /([\u200B\u2060\uFEFF])/;
	function appendZeroWidth( parent, text, t ) {
		var names = {
			'\u200B': [ 'ZWSP', t.zeroWidthSpace ],
			'\u2060': [ 'WJ', t.wordJoiner ],
			'\uFEFF': [ 'BOM', t.byteOrderMark ],
		};
		text.split( ZERO_WIDTH ).forEach( function ( part, i ) {
			if ( ! part ) {
				return;
			}
			if ( i % 2 ) {
				var span = el(
					'span',
					'stringbook-invisible stringbook-zero-width',
					names[ part ][ 0 ]
				);
				span.title = names[ part ][ 1 ];
				parent.appendChild( span );
			} else {
				parent.appendChild( document.createTextNode( part ) );
			}
		} );
	}

	function Table( root, param, preview ) {
		this.root = root;
		// In the block editor: the page's address is the editor's, so leave it alone.
		this.preview = !! preview;
		this.config = JSON.parse(
			root.querySelector( '.stringbook-config' ).textContent
		);
		this.param = param || this.config.param || 'stringbook';
		this.t = this.config.i18n;
		this.form = root.querySelector( '.stringbook-form' );
		this.input = this.form.querySelector( '.stringbook-input-search' );
		this.scopes = this.form.querySelectorAll( '.stringbook-input-scope' );
		this.withs = this.form.querySelectorAll( '.stringbook-input-with' );
		this.caseBox = this.form.querySelector( '.stringbook-input-case' );
		this.project = this.form.querySelector( '.stringbook-input-project' );
		this.size = this.form.querySelector( '.stringbook-input-per-page' );
		this.sort = this.form.querySelector( '.stringbook-input-sort' );
		this.focusSort = '';
		this.status = root.querySelector( '.stringbook-status' );
		this.results = root.querySelector( '.stringbook-results' );
		this.nav = root.querySelector( '.stringbook-pagination' );
		this.page = 1;
		this.timer = null;
		this.controller = null;
		this.numberFormat = new Intl.NumberFormat(
			document.documentElement.lang || undefined
		);

		root.classList.add( 'stringbook-js' );
		this.bind();

		var initial = JSON.parse(
			root.querySelector( '.stringbook-initial' ).textContent
		);
		this.page = initial.page;
		this.render( initial );

		if ( ! this.preview && this.param !== this.config.param ) {
			this.restoreFromUrl();
		}
	}

	/**
	 * Applies this table's search from the URL, for a table whose parameters
	 * were renamed here, so the server could not apply them.
	 */
	Table.prototype.restoreFromUrl = function () {
		var query = new URL( window.location.href ).searchParams;
		var self = this;
		var prefix = this.param;
		var found = false;
		[
			[ this.input, '_s' ],
			[ this.project, '_project' ],
			[ this.size, '_per_page' ],
		].forEach( function ( pair ) {
			var value = query.get( prefix + pair[ 1 ] );
			if ( pair[ 0 ] && value !== null ) {
				pair[ 0 ].value = value;
				found = true;
			}
			if ( pair[ 0 ] ) {
				pair[ 0 ].name = prefix + pair[ 1 ];
			}
		} );
		// Search options, under their renamed parameters.
		var scope = query.get( prefix + '_scope' );
		var withs = ( query.get( prefix + '_with' ) || '' ).split( ',' );
		// All the names first: a checked radio unchecks the group it joins.
		Array.prototype.forEach.call( this.scopes, function ( radio ) {
			radio.name = prefix + '_scope';
		} );
		Array.prototype.forEach.call( this.scopes, function ( radio ) {
			radio.checked =
				radio.value === ( scope || self.config.defaultScope || 'any' );
		} );
		Array.prototype.forEach.call( this.withs, function ( box ) {
			box.name = prefix + '_with[]';
			box.checked = withs.indexOf( box.value ) !== -1;
		} );
		if ( this.caseBox ) {
			this.caseBox.name = prefix + '_case';
			this.caseBox.checked = !! query.get( prefix + '_case' );
		}
		found =
			found ||
			!! scope ||
			!! withs[ 0 ] ||
			!! query.get( prefix + '_case' );

		if ( this.sort && query.get( prefix + '_sort' ) ) {
			this.sort.value =
				query.get( prefix + '_sort' ) +
				'|' +
				( query.get( prefix + '_order' ) === 'desc' ? 'desc' : 'asc' );
			found = true;
		}
		if ( found || query.get( prefix + '_page' ) ) {
			this.search(
				Math.max(
					1,
					parseInt( query.get( prefix + '_page' ), 10 ) || 1
				),
				0
			);
		}
	};

	Table.prototype.bind = function () {
		var self = this;

		this.form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			self.search( 1, 0 );
		} );
		this.input.addEventListener( 'input', function () {
			self.search( 1, DEBOUNCE );
		} );
		[ this.project, this.size, this.sort ].forEach( function ( select ) {
			if ( select ) {
				select.addEventListener( 'change', function () {
					self.search( 1, 0 );
				} );
			}
		} );
		// Search options: scope radios, "with" and case checkboxes.
		this.form.addEventListener( 'change', function ( event ) {
			if (
				event.target.matches(
					'.stringbook-input-scope, .stringbook-input-with, .stringbook-input-case'
				)
			) {
				self.search( 1, 0 );
			}
		} );
	};

	Table.prototype.scopeValue = function () {
		var checked = this.form.querySelector(
			'.stringbook-input-scope:checked'
		);
		return checked ? checked.value : this.config.defaultScope || 'any';
	};

	Table.prototype.withValue = function () {
		return Array.prototype.filter
			.call( this.withs, function ( box ) {
				return box.checked;
			} )
			.map( function ( box ) {
				return box.value;
			} )
			.join( ',' );
	};

	Table.prototype.caseSensitive = function () {
		return !! ( this.caseBox && this.caseBox.checked );
	};

	Table.prototype.term = function () {
		return this.input.value.trim();
	};

	Table.prototype.search = function ( page, delay ) {
		var self = this;
		clearTimeout( this.timer );

		var term = this.term();
		if ( term && term.length < this.config.minChars ) {
			this.status.textContent = this.t.tooShort;
			return;
		}
		this.timer = setTimeout( function () {
			self.fetch( page );
		}, delay );
	};

	Table.prototype.params = function ( page ) {
		return {
			s: this.term(),
			scope: this.scopeValue(),
			with: this.withValue(),
			caseSensitive: this.caseSensitive(),
			project: this.project ? this.project.value : '0',
			perPage: this.size
				? this.size.value
				: String( this.config.perPage ),
			sort: this.sort ? this.sort.value : '',
			page: String( page ),
		};
	};

	Table.prototype.fetch = function ( page ) {
		var self = this;
		var params = this.params( page );
		var url = new URL( this.config.restUrl, window.location.href );

		url.searchParams.set( 's', params.s );
		url.searchParams.set( 'scope', params.scope );
		url.searchParams.set( 'catalog', params.project );
		if ( params.with ) {
			url.searchParams.set( 'with', params.with );
		}
		if ( params.caseSensitive ) {
			url.searchParams.set( 'case', '1' );
		}
		url.searchParams.set( 'page', params.page );
		url.searchParams.set( 'per_page', params.perPage );
		if ( params.sort ) {
			url.searchParams.set( 'orderby', params.sort.split( '|' )[ 0 ] );
			url.searchParams.set( 'order', params.sort.split( '|' )[ 1 ] );
		}
		if ( this.config.projects ) {
			url.searchParams.set( 'projects', this.config.projects );
		}
		if ( this.config.include ) {
			url.searchParams.set( 'include', this.config.include );
		}

		if ( this.controller ) {
			this.controller.abort();
		}
		this.controller = new AbortController();
		this.root.setAttribute( 'aria-busy', 'true' );
		this.status.textContent = this.t.loading;

		window
			.fetch( url.toString(), {
				signal: this.controller.signal,
				headers: { Accept: 'application/json' },
				credentials: 'omit',
			} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.json();
			} )
			.then( function ( data ) {
				self.page = data.page;
				self.render( data );
				self.updateUrl( params );
				self.root.removeAttribute( 'aria-busy' );
			} )
			.catch( function ( error ) {
				if ( error.name === 'AbortError' ) {
					return;
				}
				self.status.textContent = self.t.error;
				self.root.removeAttribute( 'aria-busy' );
			} );
	};

	/**
	 * Keeps the search in the address bar so it can be shared or reloaded.
	 *
	 * @param {Object} params Query parameters.
	 */
	Table.prototype.updateUrl = function ( params ) {
		if ( this.preview ) {
			return;
		}
		var url = new URL( window.location.href );
		var prefix = this.param;
		var map = {};
		map[ prefix + '_s' ] = params.s;
		map[ prefix + '_scope' ] =
			params.scope === ( this.config.defaultScope || 'any' )
				? ''
				: params.scope;
		map[ prefix + '_with' ] = params.with;
		map[ prefix + '_case' ] = params.caseSensitive ? '1' : '';
		map[ prefix + '_project' ] =
			params.project === '0' ? '' : params.project;
		map[ prefix + '_per_page' ] =
			params.perPage === String( this.config.defaultSize )
				? ''
				: params.perPage;
		map[ prefix + '_page' ] = params.page === '1' ? '' : params.page;
		map[ prefix + '_sort' ] = params.sort
			? params.sort.split( '|' )[ 0 ]
			: '';
		map[ prefix + '_order' ] =
			params.sort && params.sort.split( '|' )[ 1 ] === 'desc'
				? 'desc'
				: '';
		Object.keys( map ).forEach( function ( key ) {
			if ( map[ key ] ) {
				url.searchParams.set( key, map[ key ] );
			} else {
				url.searchParams.delete( key );
			}
		} );
		window.history.replaceState( window.history.state, '', url.toString() );
	};

	Table.prototype.render = function ( data ) {
		var count = this.numberFormat.format( data.total );
		this.status.textContent = data.total
			? format( data.total === 1 ? this.t.one : this.t.many, count )
			: this.t.none;

		this.results.textContent = '';
		if ( data.items.length ) {
			this.results.appendChild( this.renderTable( data.items ) );
		}
		// Keep the keyboard on the header that was used to sort.
		if ( this.focusSort ) {
			var button = this.results.querySelector(
				'.stringbook-sort[data-sort="' + this.focusSort + '"]'
			);
			if ( button ) {
				button.focus();
			}
			this.focusSort = '';
		}
		this.renderPagination( data );
	};

	Table.prototype.renderTable = function ( items ) {
		var self = this;
		var table = el( 'table', 'stringbook-table' );
		var head = table.createTHead().insertRow();
		var columns = [
			[ 'original', this.t.original ],
			[ 'translation', this.t.translation ],
		].concat(
			this.config.showProjects ? [ [ 'project', this.t.project ] ] : []
		);

		columns.forEach( function ( column ) {
			head.appendChild( self.renderHeader( column[ 0 ], column[ 1 ] ) );
		} );

		// One tbody per string, so its plural forms stay together.
		items.forEach( function ( item ) {
			var body = el( 'tbody', 'stringbook-item' );
			self.renderRows( item ).forEach( function ( row ) {
				body.appendChild( row );
			} );
			table.appendChild( body );
		} );
		return table;
	};

	/**
	 * A column header; a button that sorts by the column when sorting is on:
	 * A to Z, then Z to A, then back to the default order.
	 *
	 * @param {string} key   Column key.
	 * @param {string} label Column label.
	 */
	Table.prototype.renderHeader = function ( key, label ) {
		var self = this;
		var th = el( 'th' );
		th.scope = 'col';
		if ( ! this.config.sortable || ! this.sort ) {
			th.textContent = label;
			return th;
		}

		th.className = 'stringbook-sortable';
		var current = this.sort.value.split( '|' );
		var order = current[ 0 ] === key ? current[ 1 ] : '';
		// Each click goes on to the next order: none, ascending, descending.
		var next = { asc: key + '|desc', desc: '' }[ order ];
		if ( next === undefined ) {
			next = key + '|asc';
		}
		th.setAttribute(
			'aria-sort',
			{ asc: 'ascending', desc: 'descending' }[ order ] || 'none'
		);

		var button = el(
			'button',
			'stringbook-sort' + ( order ? ' is-sorted' : '' )
		);
		button.type = 'button';
		button.setAttribute( 'data-sort', key );
		button.title = next
			? format(
					next === key + '|asc' ? this.t.sortAsc : this.t.sortDesc,
					label
				)
			: this.t.sortOff;
		button.appendChild( document.createTextNode( label ) );
		button.appendChild( sortIcon( order ) );
		button.addEventListener( 'click', function () {
			self.sort.value = next;
			self.focusSort = key;
			self.search( 1, 0 );
		} );
		th.appendChild( button );
		return th;
	};

	/**
	 * A string's rows. Plural strings get one row per translated form, so each
	 * form sits next to the original it translates whatever the language's
	 * number of forms: the singular faces the first form and the plural spans
	 * the others.
	 *
	 * @param {Object} item A string from the REST API.
	 */
	Table.prototype.renderRows = function ( item ) {
		var self = this;
		var t = this.t;
		var forms = item.translations.length ? item.translations : [ '' ];
		var plural = !! item.plural;
		var count = plural ? Math.max( 2, forms.length ) : 1;
		var rows = [];

		for ( var r = 0; r < count; r++ ) {
			rows.push( el( 'tr', r ? 'stringbook-continued' : null ) );
		}

		// Context and comment, to read before the string, get a row of their
		// own: it pushes the original and the translation down alike, so they
		// stay aligned. An empty cell keeps the column lines.
		var contextRow = null;
		var comment = this.renderComment( item );
		var references = this.renderReferences( item );
		if ( item.context || comment ) {
			contextRow = el( 'tr', 'stringbook-meta-row' );
			var meta = el( 'td', 'stringbook-meta' );
			if ( item.context ) {
				var context = el( 'span', 'stringbook-context' );
				context.title = t.context;
				context.appendChild( this.renderText( item.context ) );
				meta.appendChild( context );
			}
			if ( comment ) {
				meta.appendChild( comment );
			}
			contextRow.appendChild( meta );
			contextRow.appendChild(
				el( 'td', 'stringbook-meta stringbook-meta-empty' )
			);
		}

		// Original.
		var first = this.cell( 'stringbook-original', t.original );
		if ( plural ) {
			first.appendChild( this.renderForm( t.singular, item.singular ) );
			var second = this.cell(
				'stringbook-original stringbook-cont',
				t.original
			);
			second.rowSpan = count - 1;
			second.appendChild( this.renderForm( t.plural, item.plural ) );
			rows[ 0 ].appendChild( first );
			rows[ 1 ].appendChild( second );
		} else {
			first.appendChild( this.renderBlock( item.singular ) );
			rows[ 0 ].appendChild( first );
		}
		if (
			! this.config.showProjects &&
			this.config.showLinks &&
			item.link
		) {
			first.appendChild( this.renderLink( item ) );
		}
		// References, where the original comes from, go below it (below the
		// plural, when there is one).
		if ( references ) {
			( plural ? second : first ).appendChild( references );
		}

		// Translation, one cell per form; the last spans any rows left.
		var examples =
			item.catalog &&
			item.catalog.plurals &&
			item.catalog.plurals.length === forms.length
				? item.catalog.plurals
				: null;
		forms.forEach( function ( text, i ) {
			var cell = self.cell(
				'stringbook-translation' + ( i ? ' stringbook-cont' : '' ),
				t.translation
			);
			if ( ! plural ) {
				cell.appendChild( self.renderBlock( text || '' ) );
			} else {
				// Two forms: Singular / Plural. Other counts: the numbers each form
				// is for ("1, 21, 31…"), or "Form 2" when the rule is unknown.
				var label;
				if ( forms.length === 2 ) {
					label = i ? t.plural : t.singular;
				} else {
					label = examples ? examples[ i ] : format( t.form, i + 1 );
				}
				cell.appendChild(
					self.renderForm(
						label,
						text || '',
						forms.length !== 2 && examples ? t.examples : ''
					)
				);
			}
			if ( i === forms.length - 1 ) {
				cell.rowSpan = count - i;
			}
			rows[ i ].appendChild( cell );
		} );

		if ( this.config.showProjects ) {
			var project = this.cell( 'stringbook-project', t.project );
			project.rowSpan = count + ( contextRow ? 1 : 0 );
			project.appendChild( this.renderProject( item ) );
			( contextRow || rows[ 0 ] ).appendChild( project );
		}
		if ( contextRow ) {
			rows.unshift( contextRow );
		}
		return rows;
	};

	Table.prototype.cell = function ( className, label ) {
		var cell = el( 'td', className );
		cell.setAttribute( 'data-label', label );
		return cell;
	};

	/**
	 * The comment for translators, when the table shows comments or the
	 * search looks in them.
	 *
	 * @param {Object} item A string from the REST API.
	 */
	Table.prototype.renderComment = function ( item ) {
		if (
			! item.comments ||
			! ( this.config.showComments || this.scopeValue() === 'comments' )
		) {
			return null;
		}
		// Comments can be long: a disclosure, open when the search is in them.
		var comment = el( 'details', 'stringbook-comment' );
		comment.open = this.scopeValue() === 'comments';
		comment.appendChild(
			el( 'summary', 'stringbook-label', this.t.comment )
		);
		var text = el( 'div', 'stringbook-comment-text' );
		this.appendHighlighted( text, item.comments );
		comment.appendChild( text );
		return comment;
	};

	Table.prototype.renderProject = function ( item ) {
		var labels = this.config.catalogLabels || {};
		var name = labels[ item.catalog.id ] || item.catalog.name;
		var wrap = el( 'span' );
		wrap.title = item.catalog.name;
		if ( this.config.showLinks && item.link ) {
			var link = el( 'a', null, name );
			link.href = item.link;
			link.target = '_blank';
			link.rel = 'noopener';
			link.title = item.catalog.name + ' — ' + this.openIn( item );
			var icon = el( 'span', 'stringbook-external-icon', '↗' );
			icon.setAttribute( 'aria-hidden', 'true' );
			link.appendChild( icon );
			link.appendChild(
				el(
					'span',
					'screen-reader-text',
					' ' + ( this.t.newTab || '' )
				)
			);
			wrap.appendChild( link );
		} else {
			wrap.textContent = name;
		}
		return wrap;
	};

	Table.prototype.renderLink = function ( item ) {
		var link = el( 'a', 'stringbook-link', '↗' );
		link.href = item.link;
		link.target = '_blank';
		link.rel = 'noopener';
		link.title = this.openIn( item );
		link.setAttribute( 'aria-label', link.title );
		return link;
	};

	/**
	 * "Open in GlotPress": the label of a link to the string's platform.
	 *
	 * @param {Object} item String row.
	 * @return {string} Label.
	 */
	Table.prototype.openIn = function ( item ) {
		return ( this.t.openIn || '%s' ).replace( '%s', item.platform || '' );
	};

	/**
	 * A plural form: its label on one line, then the text. Languages with
	 * other than two forms also show the numbers each form is for.
	 *
	 * @param {string} label Form label.
	 * @param {string} text  Form text.
	 * @param {string} title Numbers the form is for.
	 */
	Table.prototype.renderForm = function ( label, text, title ) {
		var form = el( 'div', 'stringbook-plural-form' );
		var head = el(
			'span',
			'stringbook-label stringbook-form-label',
			label
		);
		if ( title ) {
			head.title = title;
		}
		form.appendChild( head );
		form.appendChild( this.renderBlock( text ) );
		return form;
	};

	Table.prototype.renderBlock = function ( text ) {
		var block = el( 'div', 'stringbook-text' );
		block.appendChild( this.renderText( text ) );
		return block;
	};

	/**
	 * Source files the string comes from: a disclosure like the comment,
	 * open when the search is in them.
	 *
	 * @param {Object} item A string from the REST API.
	 */
	Table.prototype.renderReferences = function ( item ) {
		var self = this;
		var scope = this.scopeValue();
		if (
			! item.references ||
			! item.references.length ||
			! ( this.config.showRefs || scope === 'references' )
		) {
			return null;
		}
		var wrap = el( 'details', 'stringbook-references' );
		wrap.open = scope === 'references';
		wrap.appendChild(
			el( 'summary', 'stringbook-label', this.t.references )
		);
		var list = el( 'ul', 'stringbook-reference-list' );
		item.references.forEach( function ( reference ) {
			var code = el( 'code' );
			self.appendHighlighted( code, reference );
			var li = el( 'li' );
			li.appendChild( code );
			list.appendChild( li );
		} );
		wrap.appendChild( list );
		return wrap;
	};
	/**
	 * Shows the text with the search term highlighted, invisible leading and
	 * trailing whitespace made visible, and line breaks marked, as GlotPress does.
	 *
	 * @param {string} text The text.
	 */
	Table.prototype.renderText = function ( text ) {
		var fragment = document.createDocumentFragment();
		// A byte order mark counts as whitespace in JavaScript, but it gets its
		// own mark, wherever it is.
		var match = /^([^\S\uFEFF]*)([\s\S]*?)([^\S\uFEFF]*)$/.exec( text );
		var self = this;

		this.appendWhitespace( fragment, match[ 1 ] );

		match[ 2 ].split( '\n' ).forEach( function ( line, i ) {
			if ( i > 0 ) {
				self.appendWhitespace( fragment, '\n' );
			}
			self.appendHighlighted( fragment, line );
		} );

		this.appendWhitespace( fragment, match[ 3 ] );
		return fragment;
	};

	Table.prototype.appendWhitespace = function ( parent, whitespace ) {
		var t = this.t;
		var invisibles = {
			'\n': [ '↵', t.newline ],
			'\t': [ '→', t.tab ],
			' ': [ '·', t.space ],
		};
		Array.prototype.forEach.call( whitespace, function ( char ) {
			var shown = invisibles[ char ] || invisibles[ ' ' ];
			var span = el( 'span', 'stringbook-invisible', shown[ 0 ] );
			span.title = shown[ 1 ];
			parent.appendChild( span );
			if ( char === '\n' ) {
				parent.appendChild( el( 'br' ) );
			}
		} );
	};

	Table.prototype.appendHighlighted = function ( parent, text ) {
		var labels = this.t;
		var term = this.term();
		var terms =
			term.length < this.config.minChars ? [] : parseTerms( term );
		if ( ! terms.length ) {
			appendPlaceholders( parent, text, labels );
			return;
		}
		// Longest first, so a phrase wins over a word inside it.
		terms.sort( function ( a, b ) {
			return b.length - a.length;
		} );
		// Words of one letter only as whole words, as the server reads them,
		// unless the search has nothing else.
		var letters = singleLetters( term );
		var whole = terms.some( function ( t ) {
			return letters.indexOf( t ) === -1;
		} )
			? letters
			: [];
		var pattern = terms
			.map( function ( t ) {
				return whole.indexOf( t ) === -1
					? escapeRegExp( t )
					: '(?<![\\p{L}\\p{N}])' +
							escapeRegExp( t ) +
							'(?![\\p{L}\\p{N}])';
			} )
			.join( '|' );
		text.split(
			new RegExp(
				'(' + pattern + ')',
				this.caseSensitive() ? 'gu' : 'giu'
			)
		).forEach( function ( part, i ) {
			if ( ! part ) {
				return;
			}
			if ( i % 2 ) {
				var mark = el( 'mark' );
				appendPlaceholders( mark, part, labels );
				parent.appendChild( mark );
			} else {
				appendPlaceholders( parent, part, labels );
			}
		} );
	};

	Table.prototype.renderPagination = function ( data ) {
		var self = this;
		var t = this.t;
		this.nav.textContent = '';
		if ( data.pages <= 1 ) {
			return;
		}

		// Previous and next show an arrow and, on wide screens, their name.
		function button( className, label, title, page, disabled, arrow ) {
			// wp-element-button: the theme's button colors, border and hover.
			var b = el( 'button', className + ' wp-element-button' );
			if ( arrow ) {
				var symbol = el( 'span', 'stringbook-arrow', arrow );
				symbol.setAttribute( 'aria-hidden', 'true' );
				b.appendChild( symbol );
				b.appendChild( el( 'span', 'stringbook-button-text', label ) );
			} else {
				b.textContent = label;
			}
			b.type = 'button';
			b.disabled = disabled;
			if ( title ) {
				b.title = title;
				b.setAttribute( 'aria-label', title );
			}
			b.addEventListener( 'click', function () {
				self.goTo( page );
			} );
			return b;
		}

		this.nav.appendChild(
			button( 'stringbook-first', '«', t.first, 1, data.page <= 1 )
		);
		this.nav.appendChild(
			button(
				'stringbook-previous',
				t.previous,
				'',
				data.page - 1,
				data.page <= 1,
				'‹'
			)
		);

		// "Page [56] of 286": the number can be typed, then Enter jumps there.
		var input = el( 'input', 'stringbook-page-input' );
		input.type = 'number';
		input.min = '1';
		input.max = String( data.pages );
		input.value = String( data.page );
		input.setAttribute( 'aria-label', t.pageNumber );
		// Content width, as the box sizing is content-box: digits plus a little room.
		input.style.width = String( data.pages ).length + 1 + 'ch';
		function jump() {
			var page = Math.min(
				data.pages,
				Math.max( 1, parseInt( input.value, 10 ) || data.page )
			);
			input.value = String( page );
			if ( page !== data.page ) {
				self.goTo( page );
			}
		}
		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				jump();
			}
		} );
		input.addEventListener( 'change', jump );

		var label = el( 'span', 'stringbook-page' );
		var parts = format(
			t.pageOf,
			'\u0000',
			this.numberFormat.format( data.pages )
		).split( '\u0000' );
		label.appendChild( document.createTextNode( parts[ 0 ] ) );
		label.appendChild( input );
		label.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
		this.nav.appendChild( label );

		this.nav.appendChild(
			button(
				'stringbook-next',
				t.next,
				'',
				data.page + 1,
				data.page >= data.pages,
				'›'
			)
		);
		this.nav.appendChild(
			button(
				'stringbook-last',
				'»',
				t.last,
				data.pages,
				data.page >= data.pages
			)
		);
	};

	Table.prototype.goTo = function ( page ) {
		this.search( page, 0 );
		var top = this.root.getBoundingClientRect().top;
		if ( top < 0 ) {
			this.root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	};

	function init() {
		var roots = Array.prototype.filter.call(
			document.querySelectorAll( '.stringbook' ),
			function ( root ) {
				return root.querySelector( '.stringbook-config' );
			}
		);
		// The server numbers the tables of one post's content; tables from
		// elsewhere on the page (a template, a widget) may repeat a prefix.
		var declared = roots.map( function ( root ) {
			return root.stringbookTable
				? root.stringbookTable.param
				: JSON.parse(
						root.querySelector( '.stringbook-config' ).textContent
					).param || 'stringbook';
		} );
		var used = [];
		roots.forEach( function ( root, i ) {
			var param = declared[ i ];
			if ( used.indexOf( param ) !== -1 ) {
				var n = 2;
				while (
					used.indexOf( 'stringbook' + n ) !== -1 ||
					declared.indexOf( 'stringbook' + n ) !== -1
				) {
					n++;
				}
				param = 'stringbook' + n;
			}
			used.push( param );
			if ( ! root.stringbookTable ) {
				root.stringbookTable = new Table( root, param );
			}
		} );
	}

	/**
	 * For the block editor: makes a server-rendered table work, without
	 * touching the editor's address. Returns the table, or null.
	 */
	window.stringbookTable = {
		mount: function ( root ) {
			if ( ! root || ! root.querySelector( '.stringbook-config' ) ) {
				return null;
			}
			if ( ! root.stringbookTable ) {
				root.stringbookTable = new Table( root, null, true );
			}
			return root.stringbookTable;
		},
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
