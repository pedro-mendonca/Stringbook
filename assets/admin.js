/**
 * Settings › Stringbook: the projects table.
 *
 * Enhances fields that also work without JavaScript:
 * - project path: search on the chosen install, as in the block;
 * - language: searchable list of the project's languages, which fills the
 *   hidden locale and option fields (on GlotPress, the translation set);
 * - a trash button per row and an "Add project" button;
 * - a Copy button for each project's shortcode.
 *
 * The Update and trash actions run through the REST API, without reloading
 * the page, and end with an admin notice at the top. Their links and the
 * <noscript> checkbox still work without JavaScript.
 *
 * @param {Object} wp The wp global.
 */
( function ( wp ) {
	'use strict';

	var config = window.stringbookAdmin || {};
	var t = config.i18n || {};
	var table = document.querySelector( '.stringbook-projects' );
	var $ = window.jQuery;
	if ( ! table || ! wp || ! wp.apiFetch || ! $ || ! $.fn.autocomplete ) {
		return;
	}
	var tbody = table.querySelector( 'tbody' );
	var template = document.getElementById( 'stringbook-project-template' );
	var cache = {};

	/**
	 * Shows an admin notice at the top of the page, below the title, and
	 * announces it to screen readers.
	 *
	 * @param {string}   type  success, warning, error or info.
	 * @param {string[]} lines Paragraphs.
	 */
	function notice( type, lines ) {
		var box = document.createElement( 'div' );
		box.className =
			'notice notice-' +
			type +
			' is-dismissible stringbook-action-notice';
		lines.forEach( function ( line ) {
			var p = document.createElement( 'p' );
			p.textContent = line;
			box.appendChild( p );
		} );
		var dismiss = document.createElement( 'button' );
		dismiss.type = 'button';
		dismiss.className = 'notice-dismiss';
		var label = document.createElement( 'span' );
		label.className = 'screen-reader-text';
		label.textContent = t.dismiss;
		dismiss.appendChild( label );
		dismiss.addEventListener( 'click', function () {
			box.parentNode.removeChild( box );
		} );
		box.appendChild( dismiss );

		var anchor =
			document.querySelector( '.wrap .wp-header-end' ) ||
			document.querySelector( '.wrap h1' );
		anchor.parentNode.insertBefore( box, anchor.nextSibling );
		if ( wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak(
				lines.join( ' ' ),
				'error' === type ? 'assertive' : 'polite'
			);
		}
	}

	/**
	 * Reloads the Synchronisation section (projects, counts, dates, last run)
	 * from the server, without reloading the page.
	 */
	function refreshStatus() {
		var current = document.getElementById( 'stringbook-sync-status' );
		if ( ! current || ! window.fetch ) {
			return;
		}
		window
			.fetch( window.location.href, { credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.text();
			} )
			.then( function ( html ) {
				var fresh = new DOMParser()
					.parseFromString( html, 'text/html' )
					.getElementById( 'stringbook-sync-status' );
				if ( fresh ) {
					current.replaceWith( document.importNode( fresh, true ) );
				}
			} )
			.catch( function () {
				// The status stays as it was until the page is reloaded.
			} );
	}

	function failed( error ) {
		notice( 'error', [
			error && error.message ? error.message : t.failed,
		] );
	}

	/**
	 * Update action: downloads one project again.
	 *
	 * @param {HTMLAnchorElement} link The Update link.
	 */
	function updateSource( link ) {
		if ( link.classList.contains( 'is-busy' ) ) {
			return;
		}
		link.classList.add( 'is-busy' );
		link.setAttribute( 'aria-disabled', 'true' );
		wp.apiFetch( {
			path:
				config.adminApi +
				'projects/' +
				encodeURIComponent( link.getAttribute( 'data-project' ) ) +
				'/sync',
			method: 'POST',
		} )
			.then( function ( data ) {
				var messages = data.messages || [];
				var level = 'success';
				messages.forEach( function ( message ) {
					if ( 'error' === message.level ) {
						level = 'error';
					} else if (
						'warning' === message.level &&
						'error' !== level
					) {
						level = 'warning';
					}
				} );
				notice(
					level,
					messages.length
						? messages.map( function ( message ) {
								return message.message;
							} )
						: [ t.unchanged ]
				);
				refreshStatus();
			} )
			.catch( failed )
			.then( function () {
				link.classList.remove( 'is-busy' );
				link.removeAttribute( 'aria-disabled' );
			} );
	}

	/**
	 * Trash action of a saved project, once confirmed: removes it and its
	 * strings, then its row.
	 *
	 * @param {string}              id     Source id.
	 * @param {HTMLTableRowElement} row    Its row.
	 * @param {HTMLButtonElement}   button The trash button.
	 */
	function removeSource( id, row, button ) {
		button.disabled = true;
		wp.apiFetch( {
			path: config.adminApi + 'projects/' + encodeURIComponent( id ),
			method: 'DELETE',
		} )
			.then( function ( data ) {
				var focus =
					row.nextElementSibling || row.previousElementSibling;
				row.parentNode.removeChild( row );
				notice( 'success', [ data.message ] );
				( focus
					? focus.querySelector( 'input:not([type="hidden"])' )
					: document.querySelector( '.stringbook-add-project' )
				).focus();
				refreshStatus();
			} )
			.catch( function ( error ) {
				button.disabled = false;
				failed( error );
			} );
	}

	// Update links, in the projects table and in the table of block projects.
	document.addEventListener( 'click', function ( event ) {
		var link =
			event.target.closest &&
			event.target.closest( 'a.stringbook-update[data-project]' );
		if ( link ) {
			event.preventDefault();
			updateSource( link );
		}
	} );

	/**
	 * Closes the open shortcode tips, but for the one an element is in.
	 *
	 * @param {?Element} except Element.
	 */
	function closeTips( except ) {
		document
			.querySelectorAll( '.stringbook-tip[open]' )
			.forEach( function ( tip ) {
				if ( ! except || ! tip.contains( except ) ) {
					tip.open = false;
				}
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		closeTips( event.target );
	} );
	document.addEventListener( 'focusin', function ( event ) {
		closeTips( event.target );
	} );
	document.addEventListener( 'keydown', function ( event ) {
		var tip = document.querySelector( '.stringbook-tip[open]' );
		if ( tip && 'Escape' === event.key ) {
			if ( tip.contains( event.target ) ) {
				tip.querySelector( 'summary' ).focus();
			}
			closeTips();
		}
	} );

	// Copy buttons, with the clipboard library that WordPress bundles.
	if ( window.ClipboardJS ) {
		table
			.querySelectorAll( '.stringbook-copy' )
			.forEach( function ( button ) {
				var label = button.textContent;
				var timer;
				button.hidden = false;
				new window.ClipboardJS( button, {
					container: button.parentNode,
				} ).on( 'success', function ( event ) {
					event.clearSelection();
					button.focus();
					button.textContent = t.copied;
					wp.a11y.speak( t.copied );
					clearTimeout( timer );
					timer = setTimeout( function () {
						button.textContent = label;
					}, 3000 );
				} );
			} );
	}

	function field( row, key ) {
		return row.querySelector( '[name$="[' + key + ']"]' );
	}

	function fetchJson( route, params ) {
		var query = Object.keys( params )
			.map( function ( key ) {
				return (
					encodeURIComponent( key ) +
					'=' +
					encodeURIComponent( params[ key ] )
				);
			} )
			.join( '&' );
		var path = config.api + route + '?' + query;
		if ( ! cache[ path ] ) {
			cache[ path ] = wp
				.apiFetch( { path: path } )
				.catch( function ( error ) {
					delete cache[ path ];
					throw error;
				} );
		}
		return cache[ path ];
	}

	/**
	 * Suggestions under a text field, with the jQuery UI autocomplete that
	 * WordPress bundles and styles (as for tags), so it looks like core.
	 *
	 * @param {HTMLInputElement}                              input  Text field.
	 * @param {function(string, boolean): ?Promise<Object[]>} source Query and whether it was typed → Promise of { label, detail, value }, or null for none.
	 * @param {function(Object): void}                        onPick Called with the chosen item.
	 */
	function combobox( input, source, onPick ) {
		var $input = $( input );
		var typed = false;
		var request = 0;

		$input
			.on( 'input', function () {
				typed = true;
			} )
			.autocomplete( {
				minLength: 0,
				delay: 300,
				position: {
					my: 'left top+2',
					at: 'left bottom',
					collision: 'none',
				},
				classes: {
					'ui-autocomplete':
						'wp-tags-autocomplete stringbook-autocomplete',
				},
				messages: {
					noResults: t.noResults,
					results: function ( count ) {
						return ( t.results || '%d' ).replace( '%d', count );
					},
				},
				source: function ( req, respond ) {
					var mine = ++request;
					var result = source( req.term.trim(), typed );
					if ( ! result ) {
						respond( [] );
						return;
					}
					$input.addClass( 'ui-autocomplete-loading' );
					result
						.then( function ( found ) {
							if ( mine === request ) {
								respond( found );
							}
						} )
						.catch( function ( error ) {
							if ( mine === request ) {
								respond( [
									{
										label:
											( error && error.message ) ||
											t.error,
										disabled: true,
									},
								] );
							}
						} )
						.then( function () {
							$input.removeClass( 'ui-autocomplete-loading' );
						} );
				},
				focus: function () {
					return false; // Keep what was typed while moving through the list.
				},
				select: function ( event, ui ) {
					if ( ! ui.item.disabled ) {
						onPick( ui.item );
						typed = false;
					}
					return false;
				},
			} )
			.on( 'focus', function () {
				typed = false;
				$input.autocomplete( 'search', $input.val() );
			} );

		// A name and, below it, the details (path, locale, percent).
		$input.autocomplete( 'instance' )._renderItem = function ( ul, item ) {
			var li = $( '<li>' );
			var wrap = $( '<div>' ).appendTo( li );
			$( '<span>' )
				.addClass( 'stringbook-ac-label' )
				.text( item.label )
				.appendTo( wrap );
			if ( item.detail ) {
				$( '<span>' )
					.addClass( 'stringbook-ac-detail' )
					.text( item.detail )
					.appendTo( wrap );
			}
			if ( item.disabled ) {
				li.addClass( 'ui-state-disabled' );
			}
			return li.appendTo( ul );
		};
	}

	function setupRow( row ) {
		var base = field( row, 'base_url' );
		var path = field( row, 'path' );
		var locale = field( row, 'locale' );
		var provider = field( row, 'provider' );
		var options = Array.prototype.slice.call(
			row.querySelectorAll( '[data-option]' )
		);
		var label = field( row, 'label' );
		var subprojects = field( row, 'subprojects' );
		var language = row.querySelector( '.stringbook-language' );

		// The language as users know it: the locale, then the platform's
		// options, such as pt/default on GlotPress.
		function code( localeValue, values ) {
			return [ localeValue ]
				.concat(
					options.map( function ( input ) {
						return values[ input.getAttribute( 'data-option' ) ];
					} )
				)
				.join( '/' );
		}

		function currentOptions() {
			var values = {};
			options.forEach( function ( input ) {
				values[ input.getAttribute( 'data-option' ) ] = input.value;
			} );
			return values;
		}

		// Language: searchable among the project's languages.
		language.parentNode.hidden = false;
		row.querySelectorAll( '.stringbook-code' ).forEach( function ( node ) {
			node.hidden = true;
		} );
		language.value = locale.value
			? code( locale.value, currentOptions() )
			: '';

		function setLanguage( localeValue, values ) {
			locale.value = localeValue;
			options.forEach( function ( input ) {
				var name = input.getAttribute( 'data-option' );
				input.value =
					( values && values[ name ] ) ||
					input.getAttribute( 'data-default' ) ||
					'';
			} );
			language.value = localeValue
				? code( localeValue, currentOptions() )
				: '';
		}

		// Typed as locale/option/…: the parts fill the fields in order.
		language.addEventListener( 'change', function () {
			var parts = language.value.trim().toLowerCase().split( '/' );
			var values = {};
			options.forEach( function ( input, i ) {
				values[ input.getAttribute( 'data-option' ) ] = parts[ i + 1 ];
			} );
			setLanguage( parts[ 0 ] || '', values );
		} );

		function install() {
			return { provider: provider.value, base: base.value };
		}

		combobox(
			language,
			function ( query, typed ) {
				var value = path.value.trim();
				if ( ! value ) {
					return Promise.reject( { message: t.pathFirst } );
				}
				var words = query
					.toLowerCase()
					.split( /\s+/ )
					.filter( Boolean );
				return fetchJson(
					'languages',
					Object.assign( install(), { path: value } )
				).then( function ( languages ) {
					// Until something is typed, the field shows the chosen language: list them all.
					return languages
						.filter( function ( lang ) {
							var text = (
								lang.name +
								' ' +
								code( lang.locale, lang.options || {} ) +
								' ' +
								lang.wp_locale
							).toLowerCase();
							return (
								! typed ||
								words.every( function ( word ) {
									return text.indexOf( word ) !== -1;
								} )
							);
						} )
						.map( function ( lang ) {
							return {
								label: lang.name,
								detail:
									code( lang.locale, lang.options || {} ) +
									' · ' +
									lang.percent +
									'%',
								value: lang,
							};
						} );
				} );
			},
			function ( item ) {
				setLanguage( item.value.locale, item.value.options );
			}
		);

		// Project path: search by name or path, on the chosen install.
		combobox(
			path,
			function ( query ) {
				if ( query.length < 2 ) {
					return null;
				}
				return fetchJson(
					'search',
					Object.assign( install(), { q: query } )
				).then( function ( data ) {
					return ( data.results || [] ).map( function ( result ) {
						return {
							label: result.name,
							detail:
								result.path +
								( result.local
									? ' · ' +
										t.onSite +
										' (' +
										code(
											result.locale,
											result.options || {}
										) +
										')'
									: '' ),
							value: result,
						};
					} );
				} );
			},
			function ( item ) {
				var result = item.value;
				path.value = result.path;
				if ( ! label.value.trim() ) {
					label.value = result.name;
				}
				if ( result.local ) {
					setLanguage( result.locale, result.options );
					subprojects.checked = !! result.subprojects;
				}
			}
		);

		// Trash: a new row goes away; a saved project is removed at once, after confirming.
		var button = row.querySelector( '.stringbook-remove' );
		button.hidden = false;
		button.addEventListener( 'click', function () {
			var id = button.getAttribute( 'data-project' );
			if ( id ) {
				if (
					// Removing is destructive and immediate: ask first, as core does.
					// eslint-disable-next-line no-alert
					window.confirm(
						t.confirm.replace(
							'%s',
							button.getAttribute( 'data-label' )
						)
					)
				) {
					removeSource( id, row, button );
				}
				return;
			}
			var focus = row.nextElementSibling || row.previousElementSibling;
			row.parentNode.removeChild( row );
			( focus
				? focus.querySelector( 'input:not([type="hidden"])' )
				: document.querySelector( '.stringbook-add-project' )
			).focus();
		} );
	}

	table.querySelectorAll( '.stringbook-code-head' ).forEach( function ( th ) {
		th.hidden = true;
	} );
	table.querySelector( '.stringbook-language-head' ).hidden = false;
	tbody.querySelectorAll( 'tr' ).forEach( setupRow );

	var next = tbody.querySelectorAll( 'tr' ).length;
	var add = document.querySelector( '.stringbook-add-project' );
	add.hidden = false;
	add.addEventListener( 'click', function () {
		var row = template.content.querySelector( 'tr' ).cloneNode( true );
		var index = String( next++ );
		// The template's names and ids hold __i__ in place of the row index.
		[ row ]
			.concat( Array.prototype.slice.call( row.querySelectorAll( '*' ) ) )
			.forEach( function ( node ) {
				Array.prototype.forEach.call(
					node.attributes,
					function ( attr ) {
						if ( attr.value.indexOf( '__i__' ) !== -1 ) {
							attr.value = attr.value
								.split( '__i__' )
								.join( index );
						}
					}
				);
			} );
		tbody.appendChild( row );
		setupRow( row );
		field( row, 'label' ).focus();
	} );
} )( window.wp );
