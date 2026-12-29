# Stringbook – Translation Catalog

Search translations from translate.wordpress.org, or any GlotPress install, on your WordPress site.

![Stringbook banner](./.wordpress-org/banner-1544x500.png)

[![Coding Standards](https://github.com/pedro-mendonca/Stringbook/actions/workflows/coding-standards.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/coding-standards.yml)
[![Static Analysis](https://github.com/pedro-mendonca/Stringbook/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/static-analysis.yml)
[![WP Plugin Check](https://github.com/pedro-mendonca/Stringbook/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/plugin-check.yml)

[![PHP Tests](https://github.com/pedro-mendonca/Stringbook/actions/workflows/phpunit-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/phpunit-tests.yml)
[![JavaScript Unit Tests](https://github.com/pedro-mendonca/Stringbook/actions/workflows/js-unit-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/js-unit-tests.yml)
[![End-to-end Tests](https://github.com/pedro-mendonca/Stringbook/actions/workflows/e2e-tests.yml/badge.svg)](https://github.com/pedro-mendonca/Stringbook/actions/workflows/e2e-tests.yml)
[![codecov](https://codecov.io/gh/pedro-mendonca/Stringbook/branch/main/graph/badge.svg)](https://codecov.io/gh/pedro-mendonca/Stringbook)
[![Codacy Badge](https://app.codacy.com/project/badge/Grade/a62f88cc2bb044fbb9cc9a234883ea4a)](https://app.codacy.com/gh/pedro-mendonca/Stringbook/dashboard?utm_source=gh&utm_medium=referral&utm_content=&utm_campaign=Badge_grade)

## Description

Stringbook keeps a local copy of the translations of projects on a translation platform
(translate.wordpress.org, or any other GlotPress install) and shows them in a fast, searchable block.
Translation teams use it as a glossary: how was this string translated in WordPress, in a plugin, in a theme?

1. **Settings › Stringbook › Projects:** add projects (address, project path, language,
   sub-projects), or add them from the block itself.
2. The plugin downloads each project's translations (one PO export per project and sub-project), then
   checks again as often as set in the settings (once a day by default) and only downloads what changed.
3. Add the **Stringbook** block to a page, or the [`[stringbook]` shortcode](#shortcode) where there are no blocks.

Visitors search with GlotPress's options: case-sensitive search, the term scope (originals,
translations, context, references, comments, both, or any) and "with comment", "with context",
"with plural". Words match in any order; a "quoted phrase" matches as typed. Searches are case and
accent insensitive unless case-sensitive search is ticked. Results are sorted by relevance, or by
column.

The search is kept in the page URL (`?stringbook_s=…`, `stringbook2_s=…` for a second table on the page), so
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
* **Provider:** a translation platform, a PHP class extending `Stringbook\Provider`. GlotPress
  is built in; others can be added with a filter.

## Shortcode

`[stringbook]` shows the block's table where there are no blocks, such as the Classic Editor:

```text
[stringbook path="wp/dev" locale="pt"]
```

A shortcode never adds a project to the site: add it first in Settings › Stringbook › Projects. There, the info icon
next to each project's name has its shortcode, ready to copy, and the Help tab lists the
attributes.

These attributes pick the project, with the values of the Projects table. All are optional, and the first project
that matches all those given is shown. Without any, the table shows the site's project, if there is only one.

| Attribute | Description |
| --- | --- |
| `path` | Project path, such as `wp/dev` or `wp-plugins/akismet`. |
| `locale` | Locale, such as `pt`. |
| `set` | GlotPress's translation set, such as `default`. Other platforms' options work the same way. |
| `address` | Address of the install, such as `https://translate.wordpress.org`. |
| `subprojects` | `true` or `false`: the project with, or without, its sub-projects. |
| `project` | Project id, as in the REST API and the abilities. |

`include` limits the table to some sub-projects: their paths, comma separated.

The other attributes are the block's, in snake case, with the same defaults:

* `true` or `false`: `show_title`, `link_title`, `show_language`, `show_progress`, `show_updated`, `show_comments`,
  `show_references`, `show_links`, `show_project_filter`, `show_per_page`, `allow_case`, `allow_sorting`.
* Comma separated: `scopes` (`original`, `translation`, `context`, `references`, `comments`, `both`, `any`) and
  `with_options` (`comment`, `context`, `plural`).
* Values: `per_page`, `title_level`, `width` (such as `800px`) and `align` (`left`, `center`, `right`, `wide`, `full`).

```text
[stringbook path="wp/dev" locale="pt" include="wp/dev/admin" per_page=25 show_title=true]
```

Quotes are only needed around values with spaces. `1` and `0`, or `yes` and `no`, work too.

In a theme template, use `echo do_shortcode( '[stringbook path="wp/dev" locale="pt"]' );`.

## Styling

The block follows the theme through WordPress's presets (`--wp--preset--*`). Every site has them, from core, and
themes redefine them, so Twenty Twenty-Five's spacing and small font size apply there, core's on a theme that sets
none. Each value has a fallback for a site without presets.

* **Spacing:** `spacing--20` inside cells and between fields, `spacing--30` and `spacing--50` between groups, and the
  theme's block gap (`--wp--style--block-gap`) between the heading, the form, the table and the paging.
* **Text:** `font-size--small` for labels, the status line, the heading details and the project column.
* **Colors:** core's `vivid-green-cyan` (progress bar), `vivid-red` (marked spaces, tabs, new lines and zero width characters) and
  `luminous-vivid-amber` (search terms). Greys (borders, separators, the context and placeholder tags) are mixed from
  the text color, so they follow the theme's text color, the block's own colors (Color settings) and dark sections.
* **Buttons:** the paging and Search buttons have core's `wp-element-button` class: the theme's button colors, border
  and hover.

Every value is a custom property on `.stringbook`, which a theme or Additional CSS can change:

| Property | Default |
| --- | --- |
| `--stringbook-gap` | `var(--wp--style--block-gap, 1em)` |
| `--stringbook-space` | `var(--wp--preset--spacing--20, 0.5em)`: cell padding, between fields. |
| `--stringbook-space-wide` | `var(--wp--preset--spacing--30, 1em)`: between fields side by side. |
| `--stringbook-space-wider` | `var(--wp--preset--spacing--50, 2.5em)`: between the search option groups. |
| `--stringbook-font-size-small` | `var(--wp--preset--font-size--small, 0.875em)` |
| `--stringbook-font-mono` | `var(--wp--preset--font-family--monospace, ui-monospace, …)`: placeholders such as `%s`. |
| `--stringbook-border-color` | `currentcolor` at 15%: lines between strings. |
| `--stringbook-separator-color` | `currentcolor` at 18%: dotted lines between plural forms, placeholder borders. |
| `--stringbook-header-background` | `currentcolor` at 5%: column headers. |
| `--stringbook-sorted-background` | `currentcolor` at 7.5%: the header of the sorted column. |
| `--stringbook-hover-background` | `currentcolor` at 10%: sortable column headers under the pointer or the keyboard focus. |
| `--stringbook-tag-background` | `currentcolor` at 9%: context and placeholders. |
| `--stringbook-highlight` | `var(--wp--preset--color--luminous-vivid-amber)` at 45% |
| `--stringbook-progress-color` | `var(--wp--preset--color--vivid-green-cyan)` |
| `--stringbook-progress-track` | `currentcolor` at 12% |
| `--stringbook-invisible-color` | `var(--wp--preset--color--vivid-red)` |
| `--stringbook-radius` | `3px`: context and placeholders. |

### Matching a theme

Most sites need nothing: the block takes the theme's spacing, small font size, text color, block gap and buttons. To
change it:

1. **One block, in the editor:** the block's Color (text and background, from the theme's palette), Typography (font
   size) and Dimensions (padding, margin) settings, plus alignment and width. The greys follow the text color.
2. **Every block, without code:** Appearance › Editor › Styles › Blocks › Stringbook has the same settings
   for the whole site. Its Advanced › Additional CSS applies to the block only and takes the custom properties as
   plain declarations:

    ```css
    --stringbook-highlight: var(--wp--preset--color--accent-1);
    --stringbook-radius: 0;
    ```

3. **A theme or child theme:** `styles.blocks` in `theme.json`, with the custom properties in `css`:

    ```json
    {
    	"styles": {
    		"blocks": {
    			"stringbook/stringbook": {
    				"color": { "text": "var:preset|color|contrast" },
    				"typography": { "fontSize": "var:preset|font-size|medium" },
    				"css": "--stringbook-progress-color: var(--wp--preset--color--accent-3); --stringbook-font-mono: var(--wp--preset--font-family--fira-code);"
    			}
    		}
    	}
    }
    ```

4. **Classic themes:** Additional CSS in the Customizer, or the theme's stylesheet:

    ```css
    .stringbook {
    	--stringbook-highlight: #ffe58a;
    }
    ```

The custom properties (highlight, progress bar, monospace font, radius, greys) have no setting in the interface: change
them with CSS. The buttons look like every button of the site; to change them in the block only, use
`.stringbook .wp-element-button`.

Small details (the gap between a label and its field, tag padding) stay in `em`: the presets are larger than they
need. The CSS uses native nesting and `color-mix()`, with no build step.

## Hooks

### Filters

#### `stringbook_providers`

The translation platforms the plugin can download from: names of classes extending
`Stringbook\Provider`, keyed by provider id. GlotPress (`glotpress`) is built in.

```php
add_filter(
	'stringbook_providers',
	function ( $providers ) {
		$providers['my-platform'] = 'My_Platform_Provider';
		return $providers;
	}
);
```

See [Adding a translation platform](#adding-a-translation-platform).

#### `stringbook_allowed_hosts`

The addresses the plugin may download translations from. Each is a host (`translate.wordpress.org`) or,
for an install in a folder, a host and folder (`translate.example.com/glotpress`). By default, the list
saved in Settings › Stringbook › Advanced, or the providers' best-known installs.

```php
add_filter(
	'stringbook_allowed_hosts',
	function ( $hosts ) {
		$hosts[] = 'translate.example.com/glotpress';
		return $hosts;
	}
);
```

The plugin only ever downloads from allowed addresses: a project whose address is removed from the list
stops syncing.

#### `stringbook_add_project_capability`

The capability a user needs so that saving a post with a Stringbook block adds a new project to
the site. Default `manage_options`. Users without it can only use projects that are already on the site.

```php
// Let editors add projects from their blocks.
add_filter(
	'stringbook_add_project_capability',
	function () {
		return 'edit_others_posts';
	}
);
```

#### `stringbook_title_url`

Where the block title links to. By default, the project on its platform; on translate.wordpress.org the
locale page, such as `/locale/pt/default/wp/dev/`, which lists the sub-projects.

```php
add_filter(
	'stringbook_title_url',
	function ( $url, $project ) {
		// $project: label, provider, base_url, path, locale, options, subprojects.
		return 'wp/dev' === $project['path'] ? home_url( '/translation-guide/' ) : $url;
	},
	10,
	2
);
```

#### `stringbook_language_name`

The language name shown above a table. By default, the language's own name from WordPress.org
("Português"), or the platform's name for it.

```php
add_filter(
	'stringbook_language_name',
	function ( $name, $wp_locale, $set_name ) {
		return 'pt_PT' === $wp_locale ? 'Português (Portugal)' : $name;
	},
	10,
	3
);
```

### Actions

The scheduled sync runs on the `stringbook_sync` cron hook, at the frequency set in
Settings › Stringbook › Synchronisation (`hourly`, `twicedaily`, `daily`, `weekly`, or `manual`
for none). To run a sync from code or WP-CLI:

```php
$log = Stringbook\Sync::run();        // Downloads what changed.
$log = Stringbook\Sync::run( true );  // Downloads everything again.
$log = Stringbook\Sync::run( true, 'core' ); // One project, by id.
```

```bash
wp eval 'print_r( Stringbook\Sync::run() );'
```

## REST API

### Search strings

`GET /wp-json/stringbook/v1/strings` is public: the block uses it, and other sites and tools can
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
curl 'https://example.com/wp-json/stringbook/v1/strings?s=%22Add+New%22&scope=original&per_page=5'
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

* `GET /stringbook/v1/editor/projects`: the projects on the site.
* `GET /stringbook/v1/editor/search?q=…`: projects on a platform matching a search.
* `GET /stringbook/v1/editor/languages?path=…`: the languages of a project.
* `GET /stringbook/v1/editor/tree?path=…&locale=…&options[set]=…`: a project's catalogs.

Administrators (`manage_options`):

* `POST /stringbook/v1/admin/projects/{id}/sync`: downloads a project again now.
* `DELETE /stringbook/v1/admin/projects/{id}`: removes a project and its strings.

## Abilities (MCP)

On WordPress 6.9 and later, the plugin registers abilities with the
[Abilities API](https://developer.wordpress.org/apis/abilities/), so AI agents and MCP clients (through
the [MCP Adapter](https://github.com/WordPress/mcp-adapter)) can use it.

| Ability | Who | What |
| --- | --- | --- |
| `stringbook/search-strings` | Anyone | Searches the translations, like the REST endpoint. |
| `stringbook/list-projects` | Editors (`edit_posts`) | The projects, their catalogs and the allowed addresses. |
| `stringbook/find-projects` | Editors | Searches a platform for projects (and the plugin and theme directories on WordPress.org). |
| `stringbook/list-languages` | Editors | The languages of a project, with how much is translated. |
| `stringbook/get-sync-status` | Editors | The last sync's log, whether one is running, the next one. |
| `stringbook/add-project` | Administrators | Adds a project. |
| `stringbook/remove-project` | Administrators | Removes a project and its strings. |
| `stringbook/sync` | Administrators | Runs a sync now (`force` downloads everything again). |

A typical agent flow: `find-projects`, `list-languages`, `add-project`, `sync`, then `search-strings`.

```php
$result = wp_get_ability( 'stringbook/search-strings' )->execute(
	array(
		'search' => 'Dashboard',
		'scope'  => 'original',
	)
);
```

## Adding a translation platform

Extend `Stringbook\Provider` and register the class with the `stringbook_providers`
filter. An instance works on one project: `$this->project` holds its `base_url`, `path`, `locale`,
`options` and `subprojects`.

```php
class My_Platform_Provider extends \Stringbook\Provider {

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

Use `wp_safe_remote_get()` with `Stringbook\Provider::user_agent()` and response size limits.
The plugin checks the allowed addresses before it asks a provider for anything. See
`includes/class-provider-glotpress.php` for a full example, and
`includes/class-provider.php` for every method.

## Data

* Options: `stringbook_projects` (settings page projects), `stringbook_block_projects`
  (projects added by blocks), `stringbook_allowed_hosts`, `stringbook_sync_frequency`,
  `stringbook_sync_log`, `stringbook_db_version`, `stringbook_keep_settings`.
* Tables: `{prefix}stringbook_catalogs` and `{prefix}stringbook_strings`.
* Transients: `stringbook_*` (the platforms' answers, for an hour, and the sync lock).

Deleting the plugin removes the scheduled sync, the tables, the sync log and the transients: the
translations are downloaded again if the plugin is installed again. It also removes the settings, unless
**Keep the settings when the plugin is deleted** is on (Settings › Stringbook › Advanced). On a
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

`stringbook.zip` leaves out the files listed in `.distignore`.
`.pcpignore` (for a local Plugin Check run with `--use-pcpignore`) and the
`export-ignore` lines of `.gitattributes` hold the same list, and a unit test
checks that they agree.

## License

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html).
