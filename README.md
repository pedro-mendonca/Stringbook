# Translation Lookup

Search translations from translate.wordpress.org, or any GlotPress install, on your WordPress site.

![Translation Lookup banner](./.wordpress-org/banner-1544x500.png)

[![Coding Standards](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/coding-standards.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/coding-standards.yml)
[![Static Analysis](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/static-analysis.yml)
[![WP Plugin Check](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/plugin-check.yml)

[![PHP Tests](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/phpunit-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/phpunit-tests.yml)
[![JavaScript Unit Tests](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/js-unit-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/js-unit-tests.yml)
[![End-to-end Tests](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/e2e-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Translation-Lookup/actions/workflows/e2e-tests.yml)
[![codecov](https://codecov.io/gh/pedro-mendonca/Translation-Lookup/branch/main/graph/badge.svg)](https://codecov.io/gh/pedro-mendonca/Translation-Lookup)
[![Codacy Badge](https://app.codacy.com/project/badge/Grade/a62f88cc2bb044fbb9cc9a234883ea4a)](https://app.codacy.com/gh/pedro-mendonca/Translation-Lookup/dashboard?utm_source=gh&utm_medium=referral&utm_content=&utm_campaign=Badge_grade)

## Description

Translation Lookup keeps a local copy of the translations of projects on a translation platform
(translate.wordpress.org, or any other GlotPress install) and shows them in a fast, searchable block.
Translation teams use it as a glossary: how was this string translated in WordPress, in a plugin, in a theme?

1. **Settings › Translation Lookup › Projects:** add projects (address, project path, language,
   sub-projects), or add them from the block itself.
2. The plugin downloads each project's translations (one PO export per project and sub-project), then
   checks again as often as set in the settings (once a day by default) and only downloads what changed.
3. Add the **Translation Lookup** block to a page.

Visitors search with GlotPress's options: case-sensitive search, the term scope (originals,
translations, context, references, comments, both, or any) and "with comment", "with context",
"with plural". Words match in any order; a "quoted phrase" matches as typed. Searches are case and
accent insensitive unless case-sensitive search is ticked. Results are sorted by relevance, or by
column.

The search is kept in the page URL (`?lookup_s=…`, `lookup2_s=…` for a second table on the page), so
results can be shared as links. The first page comes with the page, so the table shows at once,
without waiting for a request.

The user-facing documentation is in [readme.txt](readme.txt).

### Requirements

* WordPress 6.5 or later (the abilities need 6.9 or later).
* PHP 7.4 or later.
* MySQL or MariaDB with utf8mb4. Searches use the table collation for case and accent insensitive
  matching.

## Words

The plugin, its options, REST API and abilities use the same words:

* **Project:** what a user adds. A project on one install of a translation platform, in one language
  (with the platform's options, such as GlotPress's translation set), optionally with its sub-projects.
  For example `wp/dev` in `pt/default` on translate.wordpress.org.
* **Catalog:** one set of translations downloaded as a PO file. A project gives one catalog, or one per
  sub-project. Each string belongs to one catalog.
* **Provider:** a translation platform, a PHP class extending `Translation_Lookup_Provider`. GlotPress
  is built in; others can be added with a filter.

## Styling

The block follows the theme through WordPress's presets (`--wp--preset--*`). Every site has them, from core, and
themes redefine them, so Twenty Twenty-Five's spacing and small font size apply there, core's on a theme that sets
none. Each value has a fallback for a site without presets.

* **Spacing:** `spacing--20` inside cells and between fields, `spacing--30` and `spacing--50` between groups, and the
  theme's block gap (`--wp--style--block-gap`) between the heading, the form, the table and the paging.
* **Text:** `font-size--small` for labels, the status line, the heading details and the project column.
* **Colors:** core's `vivid-green-cyan` (progress bar), `vivid-red` (marked spaces, tabs and new lines) and
  `luminous-vivid-amber` (search terms). Greys (borders, separators, the context and placeholder tags) are mixed from
  the text color, so they follow the theme's text color, the block's own colors (Color settings) and dark sections.
* **Buttons:** the paging and Search buttons have core's `wp-element-button` class: the theme's button colors, border
  and hover.

Every value is a custom property on `.translation-lookup`, which a theme or Additional CSS can change:

| Property | Default |
| --- | --- |
| `--translation-lookup-gap` | `var(--wp--style--block-gap, 1em)` |
| `--translation-lookup-space` | `var(--wp--preset--spacing--20, 0.5em)`: cell padding, between fields. |
| `--translation-lookup-space-wide` | `var(--wp--preset--spacing--30, 1em)`: between fields side by side. |
| `--translation-lookup-space-wider` | `var(--wp--preset--spacing--50, 2.5em)`: between the search option groups. |
| `--translation-lookup-font-size-small` | `var(--wp--preset--font-size--small, 0.875em)` |
| `--translation-lookup-font-mono` | `var(--wp--preset--font-family--monospace, ui-monospace, …)`: placeholders such as `%s`. |
| `--translation-lookup-border-color` | `currentcolor` at 15%: lines between strings. |
| `--translation-lookup-separator-color` | `currentcolor` at 18%: dotted lines between plural forms, placeholder borders. |
| `--translation-lookup-header-background` | `currentcolor` at 5%: column headers. |
| `--translation-lookup-sorted-background` | `currentcolor` at 7.5%: the header of the sorted column. |
| `--translation-lookup-hover-background` | `currentcolor` at 10%: sortable column headers under the pointer or the keyboard focus. |
| `--translation-lookup-tag-background` | `currentcolor` at 9%: context and placeholders. |
| `--translation-lookup-highlight` | `var(--wp--preset--color--luminous-vivid-amber)` at 45% |
| `--translation-lookup-progress-color` | `var(--wp--preset--color--vivid-green-cyan)` |
| `--translation-lookup-progress-track` | `currentcolor` at 12% |
| `--translation-lookup-invisible-color` | `var(--wp--preset--color--vivid-red)` |
| `--translation-lookup-radius` | `3px`: context and placeholders. |

### Matching a theme

Most sites need nothing: the block takes the theme's spacing, small font size, text color, block gap and buttons. To
change it:

1. **One block, in the editor:** the block's Color (text and background, from the theme's palette), Typography (font
   size) and Dimensions (padding, margin) settings, plus alignment and width. The greys follow the text color.
2. **Every block, without code:** Appearance › Editor › Styles › Blocks › Translation Lookup has the same settings
   for the whole site. Its Advanced › Additional CSS applies to the block only and takes the custom properties as
   plain declarations:

    ```css
    --translation-lookup-highlight: var(--wp--preset--color--accent-1);
    --translation-lookup-radius: 0;
    ```

3. **A theme or child theme:** `styles.blocks` in `theme.json`, with the custom properties in `css`:

    ```json
    {
    	"styles": {
    		"blocks": {
    			"translation-lookup/translation-lookup": {
    				"color": { "text": "var:preset|color|contrast" },
    				"typography": { "fontSize": "var:preset|font-size|medium" },
    				"css": "--translation-lookup-progress-color: var(--wp--preset--color--accent-3); --translation-lookup-font-mono: var(--wp--preset--font-family--fira-code);"
    			}
    		}
    	}
    }
    ```

4. **Classic themes:** Additional CSS in the Customizer, or the theme's stylesheet:

    ```css
    .translation-lookup {
    	--translation-lookup-highlight: #ffe58a;
    }
    ```

The custom properties (highlight, progress bar, monospace font, radius, greys) have no setting in the interface: change
them with CSS. The buttons look like every button of the site; to change them in the block only, use
`.translation-lookup .wp-element-button`.

Small details (the gap between a label and its field, tag padding) stay in `em`: the presets are larger than they
need. The CSS uses native nesting and `color-mix()`, with no build step.

## Hooks

### Filters

#### `translation_lookup_providers`

The translation platforms the plugin can download from: names of classes extending
`Translation_Lookup_Provider`, keyed by provider id. GlotPress (`glotpress`) is built in.

```php
add_filter(
	'translation_lookup_providers',
	function ( $providers ) {
		$providers['my-platform'] = 'My_Platform_Provider';
		return $providers;
	}
);
```

See [Adding a translation platform](#adding-a-translation-platform).

#### `translation_lookup_allowed_hosts`

The addresses the plugin may download translations from. Each is a host (`translate.wordpress.org`) or,
for an install in a folder, a host and folder (`translate.example.com/glotpress`). By default, the list
saved in Settings › Translation Lookup › Advanced, or the providers' best-known installs.

```php
add_filter(
	'translation_lookup_allowed_hosts',
	function ( $hosts ) {
		$hosts[] = 'translate.example.com/glotpress';
		return $hosts;
	}
);
```

The plugin only ever downloads from allowed addresses: a project whose address is removed from the list
stops syncing.

#### `translation_lookup_add_project_capability`

The capability a user needs so that saving a post with a Translation Lookup block adds a new project to
the site. Default `manage_options`. Users without it can only use projects that are already on the site.

```php
// Let editors add projects from their blocks.
add_filter(
	'translation_lookup_add_project_capability',
	function () {
		return 'edit_others_posts';
	}
);
```

#### `translation_lookup_title_url`

Where the block title links to. By default, the project on its platform; on translate.wordpress.org the
locale page, such as `/locale/pt/default/wp/dev/`, which lists the sub-projects.

```php
add_filter(
	'translation_lookup_title_url',
	function ( $url, $project ) {
		// $project: label, provider, base_url, path, locale, options, subprojects.
		return 'wp/dev' === $project['path'] ? home_url( '/translation-guide/' ) : $url;
	},
	10,
	2
);
```

#### `translation_lookup_language_name`

The language name shown above a table. By default, the language's own name from WordPress.org
("Português"), or the platform's name for it.

```php
add_filter(
	'translation_lookup_language_name',
	function ( $name, $wp_locale, $set_name ) {
		return 'pt_PT' === $wp_locale ? 'Português (Portugal)' : $name;
	},
	10,
	3
);
```

### Actions

The scheduled sync runs on the `translation_lookup_sync` cron hook, at the frequency set in
Settings › Translation Lookup › Synchronisation (`hourly`, `twicedaily`, `daily`, `weekly`, or `manual`
for none). To run a sync from code or WP-CLI:

```php
$log = Translation_Lookup_Sync::run();        // Downloads what changed.
$log = Translation_Lookup_Sync::run( true );  // Downloads everything again.
$log = Translation_Lookup_Sync::run( true, 'core' ); // One project, by id.
```

```bash
wp eval 'print_r( Translation_Lookup_Sync::run() );'
```

## REST API

### Search strings

`GET /wp-json/translation-lookup/v1/strings` is public: the block uses it, and other sites and tools can
too. Answers can be cached for five minutes.

| Parameter | Description |
| --- | --- |
| `s` | Words, or a "quoted phrase". Empty lists every string. |
| `scope` | `any` (default), `both`, `original`, `translation`, `context`, `references` or `comments`. |
| `with` | `comment`, `context`, `plural`, comma separated. Only strings that have all of them. |
| `case` | `1` for a case-sensitive search. |
| `orderby` | `original`, `translation` or `project`. Default: relevance. |
| `order` | `asc` (default) or `desc`. |
| `projects` | Project ids, comma separated. |
| `catalog` | One catalog id. |
| `include` | `project id\|catalog path` pairs, comma separated: only these catalogs. |
| `page`, `per_page` | Paging; at most 100 strings per page (default 50). |

```bash
curl 'https://example.com/wp-json/translation-lookup/v1/strings?s=%22Add+New%22&scope=original&per_page=5'
```

```json
{
	"total": 12,
	"page": 1,
	"pages": 3,
	"items": [
		{
			"id": 4021,
			"context": null,
			"singular": "%s post",
			"plural": "%s posts",
			"translations": [ "%s artigo", "%s artigos" ],
			"comments": "translators: %s: Number of posts.",
			"references": [ "wp-admin/edit.php:20" ],
			"catalog": {
				"id": 1,
				"name": "WordPress - 7.2.x - Development",
				"plurals": [ "1", "0, 2, 3…" ]
			},
			"link": "https://translate.wordpress.org/projects/wp/dev/pt/default/?filters[term]=%25s+post&filters[term_scope]=scope_originals",
			"platform": "GlotPress"
		}
	]
}
```

`plurals` gives example numbers for each plural form of the language, or `null`.

### Editor and settings endpoints

Used by the block editor and the settings page; they need `edit_posts`. Each takes `provider` and
`base` (the install's address, which must be allowed):

* `GET /translation-lookup/v1/editor/projects`: the projects on the site.
* `GET /translation-lookup/v1/editor/search?q=…`: projects on a platform matching a search.
* `GET /translation-lookup/v1/editor/languages?path=…`: the languages of a project.
* `GET /translation-lookup/v1/editor/tree?path=…&locale=…&options[set]=…`: a project's catalogs.

Administrators (`manage_options`):

* `POST /translation-lookup/v1/admin/projects/{id}/sync`: downloads a project again now.
* `DELETE /translation-lookup/v1/admin/projects/{id}`: removes a project and its strings.

## Abilities (MCP)

On WordPress 6.9 and later, the plugin registers abilities with the
[Abilities API](https://developer.wordpress.org/apis/abilities/), so AI agents and MCP clients (through
the [MCP Adapter](https://github.com/WordPress/mcp-adapter)) can use it.

| Ability | Who | What |
| --- | --- | --- |
| `translation-lookup/search-strings` | Anyone | Searches the translations, like the REST endpoint. |
| `translation-lookup/list-projects` | Editors (`edit_posts`) | The projects, their catalogs and the allowed addresses. |
| `translation-lookup/find-projects` | Editors | Searches a platform for projects (and the plugin and theme directories on WordPress.org). |
| `translation-lookup/list-languages` | Editors | The languages of a project, with how much is translated. |
| `translation-lookup/get-sync-status` | Editors | The last sync's log, whether one is running, the next one. |
| `translation-lookup/add-project` | Administrators | Adds a project. |
| `translation-lookup/remove-project` | Administrators | Removes a project and its strings. |
| `translation-lookup/sync` | Administrators | Runs a sync now (`force` downloads everything again). |

A typical agent flow: `find-projects`, `list-languages`, `add-project`, `sync`, then `search-strings`.

```php
$result = wp_get_ability( 'translation-lookup/search-strings' )->execute(
	array(
		'search' => 'Dashboard',
		'scope'  => 'original',
	)
);
```

## Adding a translation platform

Extend `Translation_Lookup_Provider` and register the class with the `translation_lookup_providers`
filter. An instance works on one project: `$this->project` holds its `base_url`, `path`, `locale`,
`options` and `subprojects`.

```php
class My_Platform_Provider extends Translation_Lookup_Provider {

	const ID = 'my-platform';

	public static function name() {
		return 'My Platform';
	}

	public static function default_base_url() {
		return 'https://translate.example.com';
	}

	public static function catalog_label() {
		return __( 'File', 'my-plugin' );
	}

	// Options besides the path and the locale, one field each in the settings.
	public static function option_fields() {
		return array();
	}

	// The project's catalogs: path, name, last_modified, language, wp_locale,
	// translated_count, total_count ('' and 0 when unknown).
	public function resolve_catalogs() {}

	// A temporary PO file, which the caller deletes, or a WP_Error.
	public function download_po( $path ) {}

	public function catalog_url( $path ) {}

	public function string_url( $path, $singular ) {}

	// The editor's and settings page's searches.
	public function search( $query ) {}

	public function languages( $path ) {}
}
```

Use `wp_safe_remote_get()` with `Translation_Lookup_Provider::user_agent()` and response size limits.
The plugin checks the allowed addresses before it asks a provider for anything. See
`includes/class-translation-lookup-provider-glotpress.php` for a full example, and
`includes/class-translation-lookup-provider.php` for every method.

## Data

* Options: `translation_lookup_projects` (settings page projects), `translation_lookup_block_projects`
  (projects added by blocks), `translation_lookup_allowed_hosts`, `translation_lookup_sync_frequency`,
  `translation_lookup_sync_log`, `translation_lookup_db_version`, `translation_lookup_keep_settings`.
* Tables: `{prefix}translation_lookup_catalogs` and `{prefix}translation_lookup_strings`.
* Transients: `translation_lookup_*` (the platforms' answers, for an hour, and the sync lock).

Deleting the plugin removes the scheduled sync, the tables, the sync log and the transients: the
translations are downloaded again if the plugin is installed again. It also removes the settings, unless
**Keep the settings when the plugin is deleted** is on (Settings › Translation Lookup › Advanced). On a
multisite network this runs on every site, each with its own setting. Deactivating the plugin deletes
nothing.

## Development

There is no build step: the scripts are plain ES5 that uses the `wp.*` globals. The guide to the code,
for people and coding agents, is [AGENTS.md](AGENTS.md).

```bash
composer install
```

```bash
npm install
```

### Linting

| Command | What |
| --- | --- |
| `composer lint` | Every linter below. |
| `composer lint:php` | PHP_CodeSniffer, WordPress Coding Standards (`composer format:php` fixes). |
| `composer compat:php` | PHP 7.4+ compatibility. |
| `composer lint:phpstan` | PHPStan, level 10. |
| `composer lint:phpmd` | PHP Mess Detector. |
| `npm run lint:js` | ESLint (`npm run lint:js:fix` fixes). |
| `npm run lint:css` | Stylelint (`npm run lint:css:fix` fixes). |
| `npm run lint:md:docs` | Markdownlint. |
| `npm run lint:pkg-json` | package.json lint. |

### Tests

| Command | What |
| --- | --- |
| `composer test` | PHP unit tests (PHPUnit + [WP_Mock](https://github.com/10up/wp_mock)), without WordPress: `tests/phpunit/unit`. |
| `composer test:integration` | PHP integration tests (`WP_UnitTestCase`), with WordPress and MySQL: `tests/phpunit/integration`. |
| `composer test:integration:multisite` | The same, as multisite. |
| `npm run test:unit` | JavaScript unit tests (Vitest + jsdom): `tests/js`. |
| `npm run test:e2e` | End-to-end tests (Playwright) in a `wp-env` site: `tests/e2e`. |

The unit tests are fast and need nothing but Composer. The integration tests need the WordPress test
library and a database:

```bash
bin/install-wp-tests.sh wordpress_test root '' localhost latest
```

```bash
composer test:integration
```

No test uses the network: the integration and end-to-end tests answer the platform's requests from the
fixtures in `tests/phpunit/integration/data`.

The end-to-end tests need Docker:

```bash
npm run wp-env start
```

```bash
npm run test:e2e
```

### Continuous integration

The workflows in `.github/workflows` run on pushes and pull requests to `main` and `dev`:

* **Coding Standards:** PHPCS, PHP compatibility, ESLint, Stylelint, Markdownlint.
* **Static Analysis:** PHPStan on PHP 7.4 to 8.6.
* **PHP Tests:** the unit tests on every supported PHP version; the integration tests on WordPress 6.5
  to 7.1 and trunk, PHP 7.4 to 8.6, MySQL and MariaDB, single site and multisite, with coverage to
  Codecov.
* **JavaScript Unit Tests** (Vitest, the front end) and **End-to-end Tests** (Playwright, which also
  record the coverage of the editor's and the settings page's scripts), with coverage to Codecov.
* **WP Plugin Check**.
* **Deploy to WordPress.org** on tags, and **Plugin Asset/Readme Update** on `main`.

### Building the zip

```bash
composer zip
```

`translation-lookup.zip` leaves out the files listed in `.distignore`.
`.pcpignore` (for a local Plugin Check run with `--use-pcpignore`) and the
`export-ignore` lines of `.gitattributes` hold the same list, and a unit test
checks that they agree.

## License

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html).
