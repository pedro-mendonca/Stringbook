/**
 * Editor side of the Translation Lookup block (no build step needed).
 *
 * The block stores the project it shows as a definition: translation
 * platform (provider), address, path, locale, the platform's options (such as
 * GlotPress's translation set), whether sub-projects are synced, and which of
 * them to show ("include", empty for all). When the post is saved, the server
 * turns a new definition into a synced project; see
 * Translation_Lookup_Block_Projects.
 *
 * @param {Object} wp The wp global.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var apiFetch = wp.apiFetch;
	var addQueryArgs = wp.url.addQueryArgs;
	var blockEditor = wp.blockEditor;
	var c = wp.components;

	var NAME = 'translation-lookup/translation-lookup';
	var API = '/translation-lookup/v1/editor/';
	var DEFAULT_HOST = 'translate.wordpress.org';
	var DEFAULT_PROVIDER = 'glotpress';
	var settingsUrl =
		( window.translationLookupEditor &&
			window.translationLookupEditor.settingsUrl ) ||
		'';

	/*
	 * The block's icon: the plugin's logo in one color (a table with its
	 * header, a row found in two columns, and the lens), drawn on the 24px
	 * grid of the editor's icons. currentColor follows the editor's colors.
	 */
	var ICON = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24' },
		el( 'path', { d: 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3H3Z' } ),
		el( 'path', { d: 'M3 9h1.5v9.5h8V20H5a2 2 0 0 1-2-2Z' } ),
		el( 'path', { d: 'M19.5 9H21v3.5h-1.5Z' } ),
		el( 'path', { d: 'M6 11h5v2H6ZM13 11h5v2h-5ZM6 15h4v1.5H6Z' } ),
		el( 'path', {
			fillRule: 'evenodd',
			d: 'M13.25 16.5a3.25 3.25 0 1 0 6.5 0a3.25 3.25 0 1 0-6.5 0ZM14.75 16.5a1.75 1.75 0 1 1 3.5 0a1.75 1.75 0 1 1-3.5 0Z',
		} ),
		el( 'path', { d: 'M19.13 18.07 21.53 20.47 20.47 21.53 18.07 19.13Z' } )
	);

	// Props that keep current components free of deprecation notices.
	function sized( extra ) {
		return Object.assign(
			{ __next40pxDefaultSize: true, __nextHasNoMarginBottom: true },
			extra
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	function baseUrl( host ) {
		host = ( host || DEFAULT_HOST ).trim().replace( /\/+$/, '' );
		return /^https?:\/\//.test( host ) ? host : 'https://' + host;
	}

	// The address of an install: its host, and its folder if any.
	function hostOf( url ) {
		return ( url || '' )
			.replace( /^https?:\/\//, '' )
			.replace( /\/+$/, '' );
	}

	// The platform's options, such as { set: 'default' }, lowercased.
	function cleanOptions( options ) {
		var clean = {};
		Object.keys( options || {} )
			.sort()
			.forEach( function ( name ) {
				clean[ name ] = String( options[ name ] ).toLowerCase();
			} );
		return clean;
	}

	function normalize( project ) {
		return {
			label: project.label || '',
			provider: project.provider || DEFAULT_PROVIDER,
			base_url: baseUrl( project.base_url ),
			path: ( project.path || '' )
				.replace( /^\/+|\/+$/g, '' )
				.toLowerCase(),
			locale: ( project.locale || '' ).toLowerCase(),
			options: cleanOptions( project.options ),
			subprojects: !! project.subprojects,
			include: project.include || [],
		};
	}

	// A language as short as users know it: pt/default, pt, ...
	function languageCode( project ) {
		var options = cleanOptions( project.options );
		return [ project.locale ]
			.concat(
				Object.keys( options ).map( function ( name ) {
					return options[ name ];
				} )
			)
			.join( '/' );
	}

	function sameProject( a, b ) {
		a = normalize( a );
		b = normalize( b );
		return (
			a.provider === b.provider &&
			a.base_url === b.base_url &&
			a.path === b.path &&
			languageCode( a ) === languageCode( b ) &&
			a.subprojects === b.subprojects
		);
	}

	function findProject( projects, project ) {
		return (
			projects.filter( function ( item ) {
				return sameProject( item, project );
			} )[ 0 ] || null
		);
	}

	// The provider and install of a project, as the editor endpoints take them.
	function installArgs( project ) {
		return {
			provider: project.provider || DEFAULT_PROVIDER,
			base: hostOf( project.base_url ),
		};
	}

	function errorMessage( error ) {
		return (
			( error && error.message ) ||
			__( 'Something went wrong.', 'translation-lookup' )
		);
	}

	/**
	 * GET on an editor endpoint, remembering answers for the session.
	 */
	var cache = {};
	function get( route, args ) {
		var path = addQueryArgs( API + route, args );
		if ( ! cache[ path ] ) {
			cache[ path ] = apiFetch( { path: path } ).catch(
				function ( error ) {
					delete cache[ path ];
					throw error;
				}
			);
		}
		return cache[ path ];
	}

	/**
	 * Runs a request when its inputs change; returns { loading, data, error }.
	 *
	 * @param {string}  route   Route under the editor API.
	 * @param {Object}  args    Query arguments.
	 * @param {boolean} enabled Whether to run it.
	 */
	function useRequest( route, args, enabled ) {
		var state = useState( { loading: false, data: null, error: '' } );
		var key = JSON.stringify( [ route, args, enabled ] );
		useEffect(
			function () {
				if ( ! enabled ) {
					state[ 1 ]( { loading: false, data: null, error: '' } );
					return;
				}
				var alive = true;
				state[ 1 ]( { loading: true, data: null, error: '' } );
				get( route, args ).then(
					function ( data ) {
						if ( alive ) {
							state[ 1 ]( {
								loading: false,
								data: data,
								error: '',
							} );
						}
					},
					function ( error ) {
						if ( alive ) {
							state[ 1 ]( {
								loading: false,
								data: null,
								error: errorMessage( error ),
							} );
						}
					}
				);
				return function () {
					alive = false;
				};
			},
			// The key holds route, args and enabled: args is a new object on each render.
			// eslint-disable-next-line react-hooks/exhaustive-deps
			[ key ]
		);
		return state[ 0 ];
	}

	function ErrorNotice( p ) {
		return p.message
			? el(
					c.Notice,
					{ status: p.status || 'error', isDismissible: false },
					p.message
				)
			: null;
	}

	/* ---------------------------------------------------------------------
	 * Sub-project checkboxes of a project in the table
	 * ------------------------------------------------------------------- */

	function SubprojectChecks( p ) {
		var project = p.project;
		var site = p.site;
		var fromSite = site && site.catalogs && site.catalogs.length;
		var remote = useRequest(
			'tree',
			Object.assign( installArgs( project ), {
				path: project.path,
				locale: project.locale,
				options: cleanOptions( project.options ),
			} ),
			project.subprojects && ! fromSite
		);

		if ( ! project.subprojects ) {
			return null;
		}
		var list = fromSite ? site.catalogs : remote.data;
		if ( remote.loading ) {
			return el( c.Spinner );
		}
		if ( remote.error ) {
			return el( ErrorNotice, {
				message: remote.error,
				status: 'warning',
			} );
		}
		if ( ! list || list.length < 2 ) {
			return null;
		}

		var include = project.include || [];
		function isChecked( path ) {
			return ! include.length || include.indexOf( path ) !== -1;
		}
		function toggle( path, checked ) {
			var next = list
				.map( function ( item ) {
					return item.path;
				} )
				.filter( function ( itemPath ) {
					return itemPath === path ? checked : isChecked( itemPath );
				} );
			// Everything ticked is stored as "all", so new sub-projects show too.
			p.onChange( next.length === list.length ? [] : next );
		}

		var none =
			include.length &&
			! list.some( function ( item ) {
				return isChecked( item.path );
			} );

		// Names repeat their parents' ("WordPress - 7.2.x - Development - Administration",
		// "Plugins - Akismet - Stable (latest release)"): drop the segments all share.
		var parts = list
			.filter( function ( item ) {
				return item.path !== project.path;
			} )
			.map( function ( item ) {
				return ( item.name || item.path ).split( ' - ' );
			} );
		var common = 0;
		while (
			parts.length &&
			parts.every( function ( segments ) {
				return (
					segments.length > common + 1 &&
					segments[ common ] === parts[ 0 ][ common ]
				);
			} )
		) {
			common++;
		}
		function shortName( item ) {
			return ( item.name || item.path )
				.split( ' - ' )
				.slice( common )
				.join( ' - ' );
		}

		return el(
			'fieldset',
			{ className: 'translation-lookup-subprojects' },
			el( 'legend', null, __( 'Show', 'translation-lookup' ) ),
			list.map( function ( item ) {
				var name =
					item.path === project.path
						? __( 'Main project', 'translation-lookup' )
						: shortName( item );
				if ( item.strings ) {
					name = sprintf(
						/* translators: 1: sub-project name, 2: number of strings. */
						__( '%1$s (%2$s)', 'translation-lookup' ),
						name,
						item.strings.toLocaleString()
					);
				}
				if ( typeof item.percent === 'number' ) {
					name = sprintf(
						/* translators: 1: sub-project name, 2: percent translated. */
						__( '%1$s · %2$s%% translated', 'translation-lookup' ),
						name,
						item.percent
					);
				}
				return el( c.CheckboxControl, {
					key: item.path,
					__nextHasNoMarginBottom: true,
					label: name,
					checked: isChecked( item.path ),
					onChange: function ( checked ) {
						toggle( item.path, checked );
					},
				} );
			} ),
			none
				? el( ErrorNotice, {
						message: __(
							'Tick at least one, or this project shows nothing.',
							'translation-lookup'
						),
						status: 'warning',
					} )
				: null
		);
	}

	function ProjectCard( p ) {
		var project = p.project;
		var site = p.info ? findProject( p.info.projects, project ) : null;
		var status;
		if ( ! p.info || ! project.locale ) {
			status = '';
		} else if ( site && site.strings ) {
			status = sprintf(
				/* translators: %s: number of strings. */
				__( 'On this site: %s strings', 'translation-lookup' ),
				site.strings.toLocaleString()
			);
		} else if ( site ) {
			status = __( 'Downloading…', 'translation-lookup' );
		} else if ( p.info.canAdd ) {
			status = __(
				'Added to the site when you save',
				'translation-lookup'
			);
		} else {
			status = __(
				'Needs an administrator to save this page',
				'translation-lookup'
			);
		}

		return el(
			'li',
			{ className: 'translation-lookup-project' },
			el(
				'div',
				{ className: 'translation-lookup-project-head' },
				el(
					'div',
					null,
					el( 'strong', null, project.label || project.path ),
					el( 'br' ),
					el( 'code', null, project.path ),
					hostOf( project.base_url ) !== DEFAULT_HOST
						? el( 'span', null, ' · ' + hostOf( project.base_url ) )
						: null,
					el( 'br' ),
					el(
						'span',
						{ className: 'translation-lookup-status-text' },
						status
					)
				),
				el( c.Button, {
					icon: 'no-alt',
					label: __( 'Remove from the table', 'translation-lookup' ),
					size: 'small',
					isDestructive: true,
					onClick: p.onRemove,
				} )
			),
			el( LanguagePicker, {
				key: 'lang-' + project.base_url + project.path,
				project: project,
				siteLocale: p.info ? p.info.siteLocale : '',
				value: project.locale ? languageCode( project ) : '',
				onChange: function ( language ) {
					// Another language is another project: its sub-projects start all shown.
					p.onChange(
						Object.assign( {}, project, {
							locale: language.locale,
							options: cleanOptions( language.options ),
							include: [],
						} )
					);
				},
			} ),
			project.locale &&
				el( SubprojectChecks, {
					project: project,
					site: site,
					onChange: function ( include ) {
						p.onChange(
							Object.assign( {}, project, { include: include } )
						);
					},
				} )
		);
	}

	/* ---------------------------------------------------------------------
	 * Search and add
	 * ------------------------------------------------------------------- */

	function LanguagePicker( p ) {
		var languages = useRequest(
			'languages',
			Object.assign( installArgs( p.project ), { path: p.project.path } ),
			true
		);
		var list = languages.data || [];

		useEffect(
			function () {
				if ( ! list.length || p.value ) {
					return;
				}
				var match = list.filter( function ( language ) {
					return language.wp_locale === p.siteLocale;
				} )[ 0 ];
				p.onChange( match || list[ 0 ] );
			},
			// Only when the languages arrive: p is new on each render.
			// eslint-disable-next-line react-hooks/exhaustive-deps
			[ languages.data ]
		);

		if ( languages.loading ) {
			return el( c.Spinner );
		}
		if ( languages.error ) {
			return el( ErrorNotice, { message: languages.error } );
		}
		if ( ! list.length ) {
			return el(
				'p',
				null,
				__( 'This project has no translations.', 'translation-lookup' )
			);
		}
		return el(
			c.SelectControl,
			sized( {
				label: __( 'Language', 'translation-lookup' ),
				value: p.value,
				options: list.map( function ( language ) {
					return {
						value: languageCode( language ),
						label: sprintf(
							/* translators: 1: language name, 2: percent translated. */
							__( '%1$s (%2$s%%)', 'translation-lookup' ),
							language.name,
							language.percent
						),
					};
				} ),
				onChange: function ( value ) {
					var picked = list.filter( function ( language ) {
						return languageCode( language ) === value;
					} )[ 0 ];
					if ( picked ) {
						p.onChange( picked );
					}
				},
			} )
		);
	}

	/**
	 * Finds a project on an allowed install. Choosing a result sets
	 * the block's project at once: with its language when it is already on the
	 * site, otherwise the language picker of the project card picks one (the
	 * site's language when the project has it).
	 *
	 * @param {Object} p Component props.
	 */
	function ProjectSearch( p ) {
		var info = p.info;
		var current = p.project;
		var hostState = useState(
			current
				? hostOf( current.base_url )
				: info.hosts[ 0 ] || DEFAULT_HOST
		);
		var queryState = useState( '' );
		var debouncedState = useState( '' );
		var timer = useRef();
		var query = queryState[ 0 ];
		var setDebounced = debouncedState[ 1 ];
		var host = hostState[ 0 ];
		var provider =
			( current && current.provider ) ||
			( info.providers && info.providers[ 0 ]
				? info.providers[ 0 ].id
				: DEFAULT_PROVIDER );

		useEffect(
			function () {
				clearTimeout( timer.current );
				timer.current = setTimeout( function () {
					setDebounced( query.trim() );
				}, 400 );
				return function () {
					clearTimeout( timer.current );
				};
			},
			[ query, setDebounced ]
		);

		var hostAllowed = info.hosts.indexOf( host ) !== -1;
		var search = useRequest(
			'search',
			{ provider: provider, base: host, q: debouncedState[ 0 ] },
			hostAllowed && debouncedState[ 0 ].length >= 2
		);

		function choose( result ) {
			p.onPick(
				normalize( {
					label: result.name,
					provider: provider,
					base_url: host,
					path: result.path,
					locale: result.local ? result.locale : '',
					options: result.local ? result.options : {},
					subprojects: result.local ? result.subprojects : true,
				} )
			);
			queryState[ 1 ]( '' );
			debouncedState[ 1 ]( '' );
		}

		// The allowed hosts, as in the settings page; the current one too if it
		// was removed from the list since.
		var hosts = info.hosts.slice();
		if ( hosts.indexOf( host ) === -1 ) {
			hosts.push( host );
		}

		var parts = [
			el(
				c.SelectControl,
				sized( {
					key: 'host',
					label: __( 'Address', 'translation-lookup' ),
					value: host,
					options: hosts.map( function ( item ) {
						return { value: item, label: item };
					} ),
					help: hostAllowed
						? null
						: __(
								'This host is no longer allowed: choose another.',
								'translation-lookup'
							),
					onChange: function ( value ) {
						hostState[ 1 ]( value );
					},
				} )
			),
			el(
				c.TextControl,
				sized( {
					key: 'q',
					label: __( 'Project', 'translation-lookup' ),
					placeholder: current
						? __(
								'Search to change the project…',
								'translation-lookup'
							)
						: __(
								'Search WordPress, a plugin, a theme…',
								'translation-lookup'
							),
					help:
						host === DEFAULT_HOST
							? __(
									'Search by name, slug or author (WordPress.org username) of a plugin or theme, or by the name of a core project.',
									'translation-lookup'
								)
							: __(
									'Search by project name or path.',
									'translation-lookup'
								),
					type: 'search',
					value: queryState[ 0 ],
					onChange: function ( value ) {
						queryState[ 1 ]( value );
					},
				} )
			),
		];

		if ( search.loading ) {
			parts.push( el( c.Spinner, { key: 'spin' } ) );
		}
		parts.push( el( ErrorNotice, { key: 'err', message: search.error } ) );

		if ( search.data && debouncedState[ 0 ].length >= 2 ) {
			if ( ! search.data.results.length ) {
				parts.push(
					el(
						'p',
						{ key: 'none' },
						__( 'No projects found.', 'translation-lookup' )
					)
				);
			}
			parts.push(
				el(
					'ul',
					{
						key: 'results',
						className: 'translation-lookup-results-list',
					},
					search.data.results.map( function ( result, i ) {
						return el(
							'li',
							{ key: i },
							el(
								c.Button,
								{
									variant: 'tertiary',
									onClick: function () {
										choose( result );
									},
								},
								el(
									'span',
									{
										className:
											'translation-lookup-result-name',
									},
									result.name
								),
								el( 'code', null, result.path ),
								result.local
									? el(
											'span',
											{
												className:
													'translation-lookup-badge',
											},
											sprintf(
												/* translators: %s: language, such as pt/default. */
												__(
													'On this site · %s',
													'translation-lookup'
												),
												languageCode( result )
											)
										)
									: null
							)
						);
					} )
				)
			);
			search.data.errors.forEach( function ( message, i ) {
				parts.push(
					el( ErrorNotice, {
						key: 'e' + i,
						message: message,
						status: 'warning',
					} )
				);
			} );
		}

		return el(
			'div',
			{ className: 'translation-lookup-project-search' },
			parts
		);
	}

	/* ---------------------------------------------------------------------
	 * The block
	 * ------------------------------------------------------------------- */

	// Same rule as Translation_Lookup_Block::width() on the server.
	function validWidth( value ) {
		return /^\d+(\.\d+)?(px|%|em|rem|vw|ch)$/.test( value || '' )
			? value
			: '';
	}

	var UnitControl = c.UnitControl || c.__experimentalUnitControl;

	/**
	 * The table as visitors get it: the server render of the block with the
	 * current attributes, made interactive by view.js (search, sort, pages).
	 * It follows every block option, and reloads shortly after one changes.
	 *
	 * @param {Object} props Component props: attributes, postId.
	 */
	function Preview( props ) {
		var ref = useRef( null );
		var state = useState( { html: '', loading: true, error: '' } );
		var view = state[ 0 ];
		var setView = state[ 1 ];
		var key = JSON.stringify( props.attributes );

		useEffect(
			function () {
				var cancelled = false;
				setView( function ( current ) {
					return Object.assign( {}, current, { loading: true } );
				} );
				var timer = setTimeout(
					function () {
						apiFetch( {
							path:
								'/wp/v2/block-renderer/' +
								NAME +
								'?context=edit' +
								( props.postId
									? '&post_id=' + props.postId
									: '' ),
							method: 'POST',
							data: { attributes: props.attributes },
						} ).then(
							function ( data ) {
								if ( ! cancelled ) {
									setView( {
										html: data.rendered || '',
										loading: false,
										error: '',
									} );
								}
							},
							function ( error ) {
								if ( ! cancelled ) {
									setView( {
										html: '',
										loading: false,
										error: errorMessage( error ),
									} );
								}
							}
						);
					},
					view.html ? 400 : 0
				);
				return function () {
					cancelled = true;
					clearTimeout( timer );
				};
			},
			// The key holds the attributes, a new object on each render; the
			// HTML only sets the delay, and a new one must not reload it.
			// eslint-disable-next-line react-hooks/exhaustive-deps
			[ key ]
		);

		// Insert the markup ourselves, so React leaves the table to view.js.
		useEffect(
			function () {
				var node = ref.current;
				if ( ! node ) {
					return;
				}
				node.innerHTML = view.html;
				var root = node.querySelector( '.translation-lookup' );
				if ( root && window.translationLookupTable ) {
					window.translationLookupTable.mount( root );
				}
			},
			[ view.html ]
		);

		if ( view.error ) {
			return el( ErrorNotice, { message: view.error } );
		}
		return el(
			'div',
			{
				className:
					'translation-lookup-preview' +
					( view.loading ? ' is-loading' : '' ),
			},
			view.loading && ! view.html ? el( c.Spinner ) : null,
			el( 'div', {
				ref: ref,
				className: 'translation-lookup-preview-content',
			} )
		);
	}

	function Edit( p ) {
		var attributes = p.attributes;
		var setAttributes = p.setAttributes;
		var width = validWidth( attributes.width );
		var blockProps = blockEditor.useBlockProps( {
			style: width ? { maxWidth: width } : undefined,
		} );
		var infoState = useState( null );
		var info = infoState[ 0 ];
		var errorState = useState( '' );
		// One project per block: the first definition.
		var project = ( attributes.projects || [] )[ 0 ] || null;

		function load() {
			apiFetch( { path: API + 'projects' } ).then(
				function ( data ) {
					infoState[ 1 ]( data );
					errorState[ 1 ]( '' );
				},
				function ( error ) {
					errorState[ 1 ]( errorMessage( error ) );
				}
			);
		}

		// Once: the retry button calls load() again.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		useEffect( load, [] );

		// Each table on a page keeps its search in its own URL parameters
		// (lookup_s, lookup2_s, ...). The first table has key "", the others a number;
		// a copied block gets a new one.
		var clientId = p.clientId;
		var otherKeys = wp.data.useSelect(
			function ( select ) {
				var store = select( 'core/block-editor' );
				var ids = store.getClientIdsWithDescendants();
				var keys = [];
				for (
					var i = 0;
					i < ids.length && ids[ i ] !== clientId;
					i++
				) {
					var block = store.getBlock( ids[ i ] );
					if ( block && block.name === NAME ) {
						keys.push( block.attributes.key || '' );
					}
				}
				return JSON.stringify( keys ); // A string, so the effect below runs only on change.
			},
			[ clientId ]
		);
		useEffect(
			function () {
				var taken = JSON.parse( otherKeys );
				var key = attributes.key || '';
				if ( taken.indexOf( key ) === -1 ) {
					return;
				}
				var n = 2;
				while ( taken.indexOf( String( n ) ) !== -1 ) {
					n++;
				}
				setAttributes( { key: String( n ) } );
			},
			[ otherKeys, attributes.key, setAttributes ]
		);

		var projectPanel = el(
			c.PanelBody,
			{ title: __( 'Project', 'translation-lookup' ) },
			el( ErrorNotice, { message: errorState[ 0 ] } ),
			! project
				? el(
						'p',
						null,
						__(
							'Choose the project the table shows.',
							'translation-lookup'
						)
					)
				: null,
			info
				? el( ProjectSearch, {
						info: info,
						project: project,
						// One project per block: choosing one replaces the current.
						onPick: function ( picked ) {
							setAttributes( { projects: [ picked ] } );
						},
					} )
				: el( c.Spinner ),
			project
				? el(
						'ul',
						{ className: 'translation-lookup-project-list' },
						el( ProjectCard, {
							project: project,
							info: info,
							onChange: function ( next ) {
								setAttributes( { projects: [ next ] } );
							},
							onRemove: function () {
								setAttributes( { projects: [] } );
							},
						} )
					)
				: null,
			info && project
				? el(
						c.Button,
						{ variant: 'link', onClick: load },
						__( 'Refresh status', 'translation-lookup' )
					)
				: null
		);

		var display = el(
			c.PanelBody,
			{
				title: __( 'Display', 'translation-lookup' ),
				initialOpen: false,
			},
			el( c.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Project title', 'translation-lookup' ),
				help: __(
					'The project name from its translation platform, above the search.',
					'translation-lookup'
				),
				checked: !! attributes.showTitle,
				onChange: function ( value ) {
					setAttributes( { showTitle: value } );
				},
			} ),
			attributes.showTitle &&
				el( c.ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: __(
						'Link the title to the project',
						'translation-lookup'
					),
					checked: attributes.linkTitle !== false,
					onChange: function ( value ) {
						setAttributes( { linkTitle: value } );
					},
				} ),
			attributes.showTitle &&
				el(
					c.SelectControl,
					sized( {
						label: __( 'Title level', 'translation-lookup' ),
						value: String( attributes.titleLevel || 2 ),
						options: [ 2, 3, 4, 5, 6 ].map( function ( level ) {
							/* translators: %d: heading level. */
							return {
								value: String( level ),
								label: sprintf(
									/* translators: %d: heading level, 2 to 6. */
									__( 'Heading %d', 'translation-lookup' ),
									level
								),
							};
						} ),
						onChange: function ( value ) {
							setAttributes( {
								titleLevel: parseInt( value, 10 ) || 2,
							} );
						},
					} )
				),
			el( c.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Language', 'translation-lookup' ),
				help: __(
					'The language of the translations, above the search.',
					'translation-lookup'
				),
				checked: attributes.showLanguage !== false,
				onChange: function ( value ) {
					setAttributes( { showLanguage: value } );
				},
			} ),
			el( c.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Translation progress', 'translation-lookup' ),
				help: __(
					'The share of strings translated, above the search and in the Project filter.',
					'translation-lookup'
				),
				checked: attributes.showProgress !== false,
				onChange: function ( value ) {
					setAttributes( { showProgress: value } );
				},
			} ),
			el( c.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Date of the last update', 'translation-lookup' ),
				help: __(
					'When the translations last changed.',
					'translation-lookup'
				),
				checked: !! attributes.showUpdated,
				onChange: function ( value ) {
					setAttributes( { showUpdated: value } );
				},
			} ),
			UnitControl
				? el(
						UnitControl,
						sized( {
							label: __( 'Maximum width', 'translation-lookup' ),
							help: __(
								'Empty: as wide as the theme allows. With a width, use the toolbar to align the table left, centre or right.',
								'translation-lookup'
							),
							value: attributes.width,
							units: [
								{ value: '%', label: '%', default: 100 },
								{ value: 'px', label: 'px', default: 800 },
								{ value: 'em', label: 'em', default: 50 },
								{ value: 'rem', label: 'rem', default: 50 },
							],
							onChange: function ( value ) {
								setAttributes( { width: validWidth( value ) } );
							},
						} )
					)
				: null,
			el(
				c.RangeControl,
				sized( {
					label: __( 'Strings per page', 'translation-lookup' ),
					help:
						attributes.showPerPage === false
							? ''
							: __(
									'Visitors can change it to 10, 25, 50 or 100.',
									'translation-lookup'
								),
					min: 10,
					max: 100,
					step: 10,
					value: attributes.perPage,
					onChange: function ( value ) {
						setAttributes( { perPage: value || 50 } );
					},
				} )
			),
			[
				[
					'showComments',
					__( 'Comments for translators', 'translation-lookup' ),
				],
				[
					'showReferences',
					__( 'Source references', 'translation-lookup' ),
				],
				[
					'showLinks',
					__(
						'Links to the translation platform',
						'translation-lookup'
					),
				],
			].map( function ( item ) {
				return el( c.ToggleControl, {
					key: item[ 0 ],
					__nextHasNoMarginBottom: true,
					label: item[ 1 ],
					checked: attributes[ item[ 0 ] ],
					onChange: function ( value ) {
						var change = {};
						change[ item[ 0 ] ] = value;
						setAttributes( change );
					},
				} );
			} )
		);

		// What visitors can search and filter by, as in GlotPress's filter.
		function toggle( name, label ) {
			return el( c.ToggleControl, {
				key: name,
				__nextHasNoMarginBottom: true,
				label: label,
				checked: attributes[ name ] !== false,
				onChange: function ( value ) {
					var change = {};
					change[ name ] = value;
					setAttributes( change );
				},
			} );
		}
		function checklist( name, legend, choices ) {
			var current = attributes[ name ] || [];
			return el(
				'fieldset',
				{ key: name, className: 'translation-lookup-subprojects' },
				el( 'legend', null, legend ),
				choices.map( function ( choice ) {
					return el( c.CheckboxControl, {
						key: choice[ 0 ],
						__nextHasNoMarginBottom: true,
						label: choice[ 1 ],
						checked: current.indexOf( choice[ 0 ] ) !== -1,
						onChange: function ( checked ) {
							var next = choices
								.map( function ( item ) {
									return item[ 0 ];
								} )
								.filter( function ( value ) {
									return value === choice[ 0 ]
										? checked
										: current.indexOf( value ) !== -1;
								} );
							var change = {};
							change[ name ] = next;
							setAttributes( change );
						},
					} );
				} )
			);
		}
		var searchPanel = el(
			c.PanelBody,
			{
				title: __( 'Search and filters', 'translation-lookup' ),
				initialOpen: false,
			},
			el(
				'p',
				{ className: 'components-base-control__help' },
				__(
					'What visitors can use. Search options appear under a "Search options" toggle.',
					'translation-lookup'
				)
			),
			toggle(
				'allowCase',
				__( 'Case-sensitive search', 'translation-lookup' )
			),
			checklist( 'scopes', __( 'Term scope', 'translation-lookup' ), [
				[ 'original', __( 'Originals only', 'translation-lookup' ) ],
				[
					'translation',
					__( 'Translations only', 'translation-lookup' ),
				],
				[ 'context', __( 'Context only', 'translation-lookup' ) ],
				[ 'references', __( 'References only', 'translation-lookup' ) ],
				[ 'comments', __( 'Comments only', 'translation-lookup' ) ],
				[
					'both',
					__(
						'Both originals and translations',
						'translation-lookup'
					),
				],
				[ 'any', __( 'Any (the default)', 'translation-lookup' ) ],
			] ),
			checklist( 'withOptions', __( 'Options', 'translation-lookup' ), [
				[ 'comment', __( 'With comment', 'translation-lookup' ) ],
				[ 'context', __( 'With context', 'translation-lookup' ) ],
				[ 'plural', __( 'With plural', 'translation-lookup' ) ],
			] ),
			toggle(
				'showProjectFilter',
				__( 'Project filter', 'translation-lookup' )
			),
			toggle(
				'allowSorting',
				__( 'Sorting by column', 'translation-lookup' )
			),
			toggle(
				'showPerPage',
				__( 'Strings per page', 'translation-lookup' )
			)
		);

		return el(
			'div',
			blockProps,
			el(
				blockEditor.InspectorControls,
				null,
				projectPanel,
				display,
				searchPanel
			),
			project && project.locale
				? el( Preview, {
						attributes: attributes,
						postId: p.context && p.context.postId,
					} )
				: el(
						c.Placeholder,
						{
							icon: ICON,
							label: __(
								'Translation Lookup',
								'translation-lookup'
							),
							instructions: __(
								'Choose a project in the block settings to see the table here.',
								'translation-lookup'
							),
						},
						settingsUrl
							? el(
									c.Button,
									{
										variant: 'secondary',
										href: settingsUrl,
										target: '_blank',
										rel: 'noopener',
										icon: 'external',
										iconPosition: 'right',
									},
									__( 'Sync status', 'translation-lookup' ),
									el(
										c.VisuallyHidden,
										{ as: 'span' },
										__(
											'(opens in a new tab)',
											'translation-lookup'
										)
									)
								)
							: null
					)
		);
	}

	wp.blocks.registerBlockType( NAME, {
		icon: ICON,
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
