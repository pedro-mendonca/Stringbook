# AGENTS.md: Stringbook

Guide for AI coding agents and people working on this plugin. Read it before
you change anything. `CLAUDE.md` points here; `README.md` is the guide for
developers who use the plugin (hooks, REST, abilities).

## What the plugin does

The plugin keeps a local copy of the translations of projects on a translation
platform and shows them in a searchable block. The projects usually come from
translate.wordpress.org, but any GlotPress install works, and other platforms
can be added as providers. It was made to replace a heavy TablePress table
of translated strings.

**Words.** The code, the options, the REST API, the abilities and the
interface all use the same two words:

- **project:** what a user adds. A project on one install of a platform, in
  one language (with the platform's options, such as GlotPress's translation
  set), optionally with all its sub-projects. Administrators add projects in
  Settings › Stringbook. Blocks also add projects when their post is
  saved, if the user is allowed to.
- **catalog:** one set of translations downloaded as a PO file. A project
  gives one catalog, or one per sub-project. Each string belongs to one
  catalog.
- **provider:** a translation platform, a class extending
  `Stringbook\Provider`. GlotPress
  (`Stringbook\Provider_GlotPress`) is the only one for now.

The interface never says "GlotPress" where another platform could be meant:
"translation platform", "Address", "Open in %s" (the provider's name).

What happens:

- **Sync:** the plugin downloads each catalog's PO export with one request
  for all strings. It parses the export with WordPress's pomo classes and
  stores the strings in two custom tables. A cron (daily by default; see
  `stringbook_sync_frequency`) asks the provider for each catalog's
  `last_modified` and only downloads catalogs that changed.
- **Block:** the block `stringbook/stringbook` (dynamic, apiVersion 3,
  no build step) shows **one project** with its sub-projects. Its table is
  searched, sorted and paged with AJAX through a public REST endpoint. The
  first page's data is rendered on the server into the page (JSON that
  `view.js` turns into the table), so it shows without a request; without
  JavaScript a notice says the table needs it.
- **Abilities:** the plugin registers abilities with the WordPress Abilities
  API (6.9+), so agents and MCP clients can search strings and manage
  projects.

**Names.** The plugin is "Stringbook": slug and text domain
`stringbook`, main file `stringbook.php`, block
`stringbook/stringbook` ("Stringbook", in `blocks/stringbook/`), REST
namespace `stringbook/v1`, settings page
`options-general.php?page=stringbook`. Every prefix is the full name:

- the PHP namespace `Stringbook`: every file in `includes/` and
  `stringbook.php` declares it, classes have no prefix of their own
  (`Stringbook\Projects` in `class-projects.php`), and global classes are
  imported with `use` (`use WP_Error;`), so docblock types resolve too;
- constants `STRINGBOOK_*` (global, defined with `define()`);
- options, tables, hooks, filters, transients and nonces `stringbook_*`;
- CSS classes, ids and script handles `stringbook-*` (the block's
  wrapper has the class `stringbook`);
- JS globals `stringbook*` (`stringbookAdmin`,
  `stringbookEditor`, `stringbookTable`).

The URL parameters of a table, which visitors see and share, use it too:
`stringbook_s`, `stringbook_page`, … (`stringbook2_…` for a second table).

From 1.0.0 on, what is released stays compatible: option names, tables, block
attributes, URL parameters, REST routes and abilities change only with a
migration or a fallback for the old form. The database version is `1`.
GlotPress is named only as a source of the data, never in the plugin's name,
so it does not look like a GlotPress add-on.

## Requirements and environment

- WordPress 6.5 or later and PHP 7.4 or later. The abilities need 6.9 or
  later and are skipped silently on older versions.
- MySQL or MariaDB with utf8mb4. Searches rely on the table collation
  (for example `utf8mb4_unicode_520_ci`) for case- and accent-insensitive
  matching. Case-sensitive search uses `LIKE BINARY`.
- There is **no build step**: `editor.js`, `view.js` and `assets/admin.js` are
  plain ES5 that uses the `wp.*` globals. Do not add JSX, imports or a bundler
  unless the whole project moves to a build. `@wordpress/scripts` is only used
  for linting.
- The dependencies of the editor script are listed by hand in
  `blocks/stringbook/editor.asset.php`. Update that list when you use a
  new `wp.*` package.

## File map

```text
stringbook.php                             Bootstrap: constants, requires, init() calls, activation hooks.
uninstall.php                              On every site of a network: removes the cron, tables, sync log and transients; the settings too unless stringbook_keep_settings.
readme.txt                                 WordPress.org readme (user-facing docs).
README.md                                  Developer guide: hooks, REST, abilities, providers, development.
includes/
  class-input.php                          to_string()/to_list(): values of unknown type ($_GET, REST, options, filters) as strings and lists.
  class-provider.php                       Abstract provider: registry (filter), the methods every platform implements.
  class-provider-glotpress.php             GlotPress: API walk, PO export, links, editor searches (and the wp.org directories).
  class-projects.php                       Project options: get/merge/normalize/sanitize/validate, keys, allowed hosts.
  class-block-projects.php                 Projects added by blocks; tracks which posts use them.
  class-database.php                       Schema (dbDelta), catalog/string CRUD, search().
  class-sync.php                           Cron + "Sync now": asks providers for catalogs, downloads PO, stores rows, log.
  class-rest.php                           Public REST: GET /strings, query(), sanitizers, plural examples.
  class-rest-editor.php                    REST for the editor and settings page: projects, search, languages, tree.
  class-block.php                          Block registration and server render (form, first page, config JSON).
  class-admin.php                          Settings page: tabs Projects, Synchronisation, Advanced, Help; admin REST routes.
  class-shortcode.php                      The [stringbook] shortcode: finds the project, renders the block.
  class-abilities.php                      Abilities API registrations (MCP).
blocks/stringbook/
  block.json                               Attributes, supports (align, etc.), scripts and styles.
  editor.js / editor.css                   Inspector UI: project picker, language, sub-projects, options.
  view.js                                  Front end: the Table class (fetch, render rows, sort, paging, URL state).
  style.css                                Front-end styles (desktop table, mobile cards), custom properties.
assets/
  admin.js / admin.css                     Settings page enhancements (comboboxes, trash, add row).
tests/
  phpunit/unit/                            WP_Mock unit tests, without WordPress (composer test).
  phpunit/integration/                     WP_UnitTestCase tests, with WordPress and MySQL (composer test:integration).
  js/                                      Vitest + jsdom tests of view.js (npm run test:unit).
  e2e/                                     Playwright tests on wp-env (npm run test:e2e).
bin/install-wp-tests.sh                    Installs the WordPress test library for the integration tests.
.wordpress-org/                            WordPress.org icons, banners and screenshots (deployed by the workflows).
.wordpress-org/blueprints/blueprint.json   Playground Live Preview: a page with the block (wp/dev in Portuguese, synced on setup, searching "%d note").
design/                                    Design sources: banner.html and social-preview.html (GitHub's social preview, uploaded by hand); `npm run build:wordpress-org` renders them and .wordpress-org/icon.svg to the PNGs; not deployed, not in the zip.
.github/workflows/                         CI: coding standards, static analysis, PHP/JS/e2e tests, Plugin Check, deploy.
```

## Providers

`Stringbook\Provider` is the only place that knows how a platform
works. An instance works on one project (`new $class( $project )`); the
editor's searches only need its `base_url`. To add a platform, extend it and
register the class with the `stringbook_providers` filter
(`id => class name`).

Static methods (what the platform says about itself):

- `ID` (stored in each project's `provider`), `name()` (shown as "Open in
  %s"), `default_base_url()` (its best-known install, also allowed by
  default), `catalog_label()` (the status table's column: "GlotPress
  project").
- `option_fields()`: options besides path and locale, `{ name: { label,
  default, pattern } }`. GlotPress has `set` (default `default`). The settings
  page shows one input per option; `sanitize_options()` and
  `validate_options()` use them.

Instance methods:

- `resolve_catalogs()`: the catalogs of the project with `path, name,
  last_modified, language, wp_locale, translated_count, total_count`
  (`last_modified` `''` and counts 0 when unknown; the sync then compares the
  file's md5).
- `download_po( $path )`: a temporary PO file the caller deletes.
- `catalog_url( $path )`, `string_url( $path, $singular )`, `title_url(
  $has_root )`.
- `search( $query )`, `languages( $path )`, `type_of( $path )`: the editor's
  and the settings page's comboboxes.
- `language_code()` (`pt/default`, shown in the interface),
  `is_install_of( $project )`.

`Stringbook\Projects::provider( $project )` returns the instance, or
a `WP_Error` for an unknown provider. Requests use `wp_safe_remote_get()`, the
user agent from `Stringbook\Provider::user_agent()` and response size
limits.

**GlotPress specifics** (`class-provider-glotpress.php`):

- The sync walks the project and, if `subprojects` is set, its active
  sub-projects with the JSON API `/api/projects/{path}/` (names, translation
  sets, `last_modified`, counts), at most `MAX_PROJECTS` projects.
- It downloads `/projects/{path}/{locale}/{set}/export-translations/?format=po`.
- Fields read from `/api/projects/{path}/` (GlotPress sends more): `name`,
  `path`, `sub_projects[] {name, path, active}` and `translation_sets[]
  {name, slug, locale, wp_locale, last_modified, current_count, all_count,
  percent_translated}`. The root `/api/projects/` is a plain list of
  projects. From the WordPress.org directory: `plugins[]`/`themes[]` (or one
  item for a slug) with `slug` and `name`. The `Api_*` types in the class
  docblock say the same; the code checks every field, since another install
  may answer differently, and there are no GlotPress stubs, because the
  plugin never runs GlotPress code.
- Do **not** use the translation-set JSON API for strings: it returns 15
  strings per page and ignores `per_page`.
- On translate.wordpress.org, `search()` finds plugins and themes in the
  WordPress.org directory three ways, in this order: the exact slug
  (`plugin_information`/`theme_information`), the directory search (name,
  tags, and for plugins authors and contributors), then the author's own list
  (`request[author]`, needed for themes). Requests are built with
  `http_build_query()`, as in core.
- api.wordpress.org and translate.wordpress.org answer HTTP 434 to sites
  whose user agent names `localhost`, so test sites on localhost need recorded
  fixtures. Never work around it by faking the user agent.
- The block's title links to the locale page `/locale/pt/default/wp/dev/` on
  translate.wordpress.org (it lists the sub-projects), else to the project.
- API answers are cached in transients (`stringbook_*`) for an hour.

## Data model

Options:

| Option | Content |
| --- | --- |
| `stringbook_projects` | Projects from the settings page, keyed by id: `label, provider, base_url, path, locale, options, subprojects`. |
| `stringbook_block_projects` | Projects added by blocks (id `blk_…`). Same fields plus `used_in` (post ids) and `added`. |
| `stringbook_allowed_hosts` | Addresses the site may download from (default: the providers' `default_base_url()` hosts, `translate.wordpress.org`): a host, or a host and folder such as `translate.example.com/glotpress`. `Stringbook\Projects::address()` turns a pasted URL into one, `base_url()` a project's URL; a host allows every folder on it. |
| `stringbook_sync_log` | Last run: `time, completed, messages[{level, message}]`. |
| `stringbook_sync_frequency` | `hourly`, `twicedaily`, `daily` (default), `weekly` or `manual` (no automatic sync). Saving it calls `Stringbook\Sync::reschedule()`. |
| `stringbook_db_version` | Schema version (`STRINGBOOK_DB_VERSION`), saved only once both tables exist. |
| `stringbook_install_error` | The database's error when `Stringbook\Database::install()` could not create a table; shown to administrators on the plugins screen and the settings page. Removed by the next successful install. |
| `stringbook_keep_settings` | Off by default. `uninstall.php` always removes the cron, the tables, the sync log, `stringbook_db_version`, `stringbook_install_error` and the `stringbook_*` transients (all of it can be downloaded again). It also deletes the settings (projects, block projects, allowed hosts, sync frequency, this option) unless this is on. |

The transient `stringbook_sync_lock` prevents two syncs from running
at once. The cron hook is `stringbook_sync`, which runs at the chosen
frequency. A sync "soon" after projects change is a separate single event with
the argument `false`, so rescheduling does not remove it.

`Stringbook\Database::maybe_upgrade()` runs on `admin_init`, as core
upgrades its own tables: when the schema version changed, or after an install
that failed, the next admin page installs the tables, never a visitor's
request.

`Stringbook\Projects::get_all()` merges both lists. Settings projects
come first and each project gets `origin` set to `manual` or `block`. A
project's identity, from `Stringbook\Projects::key()`, is
`provider|base_url|path|locale|options|subprojects`. The label is **only**
used in the admin, the sync log and the editor. Visitors see the catalog
names from the PO headers.

Tables (`{$wpdb->prefix}stringbook_catalogs` and
`stringbook_strings`):

- `stringbook_catalogs`: one row per downloaded catalog.
    - Identity: `project_id, path` (unique).
    - Details: `name` (from the PO header), `string_count`, `plural_forms`
      (from the PO header), `language`, `wp_locale`, `translated_count`,
      `total_count` (from the provider, saved on every sync).
    - Change tracking: `last_modified` (the platform's date, or `md5:` plus
      the file hash when it gives none), `fingerprint` (of the project's
      key), `synced_at` (UTC).
- `stringbook_strings`: one row per original, with `catalog_id`.
    - Text: `context, singular, plural, comments, refs` (references, one per
      line).
    - `translations`: a JSON array with one element per plural form.
    - `translation`: the forms joined, for searching.
    - `position`: the order in the PO file.

`$wpdb->prepare()` stores NULL as `''`, so treat empty strings as "none".

**Schema changes:** bump `STRINGBOOK_DB_VERSION` and adjust
`install()`, since dbDelta adds columns. If old rows need new data, handle it
in `maybe_upgrade()`.

**Index length:** every index must fit in 1000 bytes in utf8mb4 (4 bytes a
character), MyISAM's limit on MySQL; InnoDB on MySQL 5.5 and 5.6 also limits
each column of an index to 767 bytes. A single text column uses
`varchar(191)`, as in core. The unique key `project_path` is
`project_id` (`varchar(56)`, `Stringbook\Projects::ID_LENGTH`, which
`row_id()` and `unique_id()` enforce) plus `path` (`varchar(191)`): 988 bytes.
MariaDB 10.4 and later hide the problem (`USING HASH`), so test a new index
on MySQL with `default_storage_engine=MyISAM`.

## Sync (class-sync.php)

1. `run( $force, $only )` takes the lock and rebuilds block usage, then gets
   every project, and drops the catalogs of projects that are gone.
2. For each project it refuses addresses that are no longer allowed, then asks
   the provider for its catalogs (`resolve_catalogs()`).
3. It skips a catalog when the stored `last_modified` and fingerprint match,
   unless `$force` is set. Otherwise it calls `download_po()`.
4. It parses the export with `PO` and stores it with `rows_from_po()` and then
   `Stringbook\Database::replace_strings()` (in its own transaction).
5. It drops catalogs the platform no longer lists and logs messages (labelled
   `label › path`).

Changing the project options deletes the catalogs of removed or changed
projects at once and schedules a sync soon, through the
`update_option_*`/`add_option_*` hooks.

## Search (Stringbook\Database::search, mirrored in view.js)

- **Terms:** `Stringbook\Database::parse_terms()` splits the search into
  words that must all match, in any order, up to 10 terms.
    - `"quoted phrase"` is matched exactly. Inner quotes are allowed:
      `"All <span class="count">(%s)</span>"` is one phrase.
    - PHP regex: `/(?<!\S)"(.*?)"(?!\S)|(?<!\S)"(.*)$|(\S+)/us`.
    - A word of one character outside quotes (`single_letters()`) counts
      only as a whole word: the "o" of `para o lixo`, not the one in "Move".
      MySQL and MariaDB cannot match whole words alike and accent
      insensitively, so it is no condition (hardly any string lacks the
      letter), unless the search has nothing else; it still counts in the
      relevance of the whole phrase. The highlight marks it only as a whole
      word.
    - The JS `parseTerms()` and `singleLetters()` use the same rules (for
      highlighting); keep the two in sync. `tests/js` checks the JS side.
- **Scopes** (`Stringbook\REST::SCOPES`):
    - `any`: each term may be in any field.
    - `both`: all terms in the original, or all terms in the translation.
    - `original`: singular and plural.
    - `translation`, `context`, `references`, `comments`.
- **Filters** (`Stringbook\REST::WITH`): `comment`, `context`, `plural`.
- **Ranking** without a column sort: exact match, then prefix, then contains
  the phrase, then the rest. A sort (`original`, `translation`, `project`,
  asc or desc) replaces relevance.

## REST API

Public: `GET /wp-json/stringbook/v1/strings`. Its parameters are
`s, scope, with (CSV or array), case, orderby, order, catalog, projects,
include, page, per_page` (at most 100):

- `catalog`: one catalog id;
- `projects`: comma-separated project ids;
- `include`: comma-separated `project id|catalog path` pairs (a block's
  sub-project choice).

Each item has:

- `id`, `context`, `singular`, `plural`;
- `translations[]`, `comments`, `references[]`;
- `catalog {id, name, plurals}`, where `plurals` holds example numbers per
  form, such as `["1, 21, 31…", …]`, or is null;
- `link` (the string on the platform) and `platform` (the provider's name).

The editor endpoints (`/editor/projects`, `/editor/search`,
`/editor/languages`, `/editor/tree`) need `edit_posts`. They take `provider`
and `base` (the install's address), validate the address against the allowed
hosts and the path with `Stringbook\Projects::is_valid_path()`.

## Block

The attributes live in `block.json`:

- **Project and sub-projects:**
    - `projects`: an array with **one** definition `{label, provider,
      base_url, path, locale, options, subprojects, include[]}`. Only the
      first is used. A block without one asks for a project.
- **Layout:** `key` (a unique id that the editor assigns), `width`, `perPage`.
- **Search options:** `allowCase`, `scopes[]`, `withOptions[]`,
  `allowSorting`, `showPerPage`, `showProjectFilter`.
- **Display:** `showComments`, `showReferences`, `showLinks`, `showTitle`,
  `linkTitle` (the title links to the project on its platform), `titleLevel`,
  `showUpdated`, `showLanguage` and `showProgress` (both on by default).

**Shortcode** (`class-shortcode.php`). `[stringbook]` renders the block with
`render_block()`, never `do_blocks()`, which turns `wpautop()` off for the next
post when it runs inside `the_content`. It only finds projects already on the
site (`find_project()`) and never adds one. Its options are the block's
registered attributes in snake case (`block_attributes()`), so a new block
attribute works in the shortcode without more code: list it in README.md.

**URL state.** Each table has a parameter prefix: `stringbook`, `stringbook2`, …. The
prefix comes from `Stringbook\Block::param_prefix()` on the server and
from a fallback in `view.js`. Its keys are `_s, _scope, _with[], _case,
_project, _per_page, _page, _sort, _order`; `_project` is a catalog id, sent
to REST as `catalog`.

**Table markup** (`view.js` `renderRows`):

- Each string is a `<tbody class="stringbook-item">`.
- An optional meta row (`td.stringbook-meta`) holds the context and a
  "Comment" `<details>` toggle.
- Then one row per plural form, with labels such as "1, 21, 31…" when the
  language has other than 2 forms.
- A "References" `<details>` toggle goes at the end of the last original
  cell, below the singular, or below the plural when there is one.
- The project cell has a rowspan and shows the **short catalog label** from
  `Stringbook\Block::catalog_labels()`: the common start of the
  catalog names is removed, and levels are joined with " › ".
- Plural rows after the first use `.stringbook-cont` with an inset
  dotted `::after` separator, so the theme's borders are not used inside an
  item.
- Under 600px the table becomes cards: `tbody` uses flex and `tr` uses
  `display: contents`.

**Editor preview.** The editor shows the real table:

- `Preview` in `editor.js` posts the attributes to
  `/wp/v2/block-renderer/stringbook/stringbook`, about 400 ms after the
  last change.
- It writes the HTML into a div that React does not manage, then calls
  `window.stringbookTable.mount( root )` from `view.js`. `view.js` is a
  dependency of the editor script, handle
  `stringbook-stringbook-view-script`.
- A table mounted this way is in preview mode: it never reads or writes the
  URL. Search, sort and paging still work.
- Every block option therefore shows or hides parts of the preview exactly as
  on the front end. Keep the markup a function of the attributes in PHP, so
  the editor and the front end cannot drift apart.

**Text rendering.** `renderText()` marks invisible characters (leading or
trailing spaces as ·, tabs as →, new lines as ↵, and zero width spaces, word
joiners and byte order marks anywhere as ZWSP, WJ and BOM; not the zero width
joiner and non-joiner, which scripts and emoji need). It boxes printf placeholders
in `span.stringbook-placeholder`, using GlotPress's pattern
`%(\d+\$(?:\d+)?)?[bcdefgosuxEFGX]`. It highlights the search terms in
`<mark>`, which may contain placeholder boxes.

**Header.** Every part is optional: the root catalog's name (linked to the
platform unless `linkTitle` is off, by `Stringbook\Block::title_url()`,
which asks the provider's `title_url()`; filter `stringbook_title_url`),
then one `p.stringbook-details` line with the language, the progress
(a bar and "87% translated") and "Last updated on `<date>`", which is the
newest `last_modified`, or else `synced_at`.

- `Stringbook\Sync::language_name()` uses the language's own name
  from WordPress.org (`wp_get_available_translations()`, "Português"), else
  the platform's name for it; filter `stringbook_language_name`.
- `Stringbook\Block::percent_translated()` adds up the counts of the
  catalogs the block shows and rounds down, like GlotPress.
- The Project filter options add each catalog's percentage, and "All" the
  block's (`Stringbook\Block::with_percent()`), only when
  `showProgress` is on.
- Do not reuse `.stringbook-meta`: it is the context row of the table.
- Links that open the platform in a new tab show a ↗
  (`.stringbook-external-icon`, `aria-hidden`) and say "(opens in a
  new tab)" in `.screen-reader-text`; string links are titled "Open in %s".
  The icon is always visible, the same everywhere (never only on hover). The
  settings page uses `dashicons-external`, and the editor's "Sync status"
  button uses `icon: 'external'`, like core.

## Settings page

`class-admin.php` and `assets/admin.js`. The page is
Settings › Stringbook, with core `nav-tab` tabs chosen by `?tab=`:

- **Projects** (default, `tab=projects`): the projects table and the projects
  added from blocks.
- **Synchronisation** (`tab=sync`): Automatic updates (frequency), Sync now,
  and `#stringbook-sync-status` (next run, catalogs, last run log).
- **Advanced** (`tab=advanced`): allowed addresses and the uninstall option.
- **Help** (`tab=help`): how to find projects, and the shortcode's attributes (a
  test fails when a block attribute is missing). Long explanations go here,
  linked with `help_url()`; a field's short description stays next to it.

Each tab's form saves its own settings group (`stringbook_projects`,
`stringbook_sync`, `stringbook_advanced`). Keep them apart:
`options.php` updates every option of the submitted group, so an option
missing from the form would be cleared.

The projects table works without JavaScript (plain inputs, one per provider
option, and a "Remove" checkbox in `<noscript>`). Each row has hidden
`[provider]` and `[options][…]` inputs. The script adds:

- an Address `<select>` of the allowed addresses;
- a project path combobox that uses `/editor/search`;
- a language combobox that uses `/editor/languages` and fills the hidden
  locale and option inputs (`data-option`, defaults in `data-default`);
- a Copy button in each saved project's shortcode tip (a `<details>`, from
  `Shortcode::for_project()`: its path and locale, and what tells it apart);
- a trash button: a new row just goes away; a saved project asks with
  `window.confirm()` and then calls `DELETE /admin/projects/{id}`;
- an "Add project" button that clones
  `<template id="stringbook-project-template">`.

Actions are immediate, never tied to Save, and run through the REST API
without reloading the page; destructive ones ask first. Routes (in
`Stringbook\Admin::register_routes()`, `manage_options`, registered
outside `is_admin()` because REST requests are not admin requests):

- `POST /stringbook/v1/admin/projects/{id}/sync`:
  `Stringbook\Sync::run( true, $id )`, a forced download of that
  project only; returns the log.
- `DELETE /stringbook/v1/admin/projects/{id}`: removes a settings
  project (`Stringbook\Projects::remove_manual()`) and its strings.

`assets/admin.js` shows the result as an admin notice below `.wp-header-end`
(announced with `wp.a11y.speak`) and reloads `#stringbook-sync-status`
with a fetch of the page. Without JavaScript the same actions are admin-post
links (`stringbook_sync_project`, `stringbook_remove_project`,
query arg `project`, nonces `stringbook_sync_project_{id}` and
`stringbook_remove_project_{id}`) and the `<noscript>` "Remove"
checkbox.

## Abilities (class-abilities.php)

All abilities are in the category `stringbook`. Each has
`meta.public`, `show_in_rest` and `mcp.public` set, so the REST API and the
MCP Adapter expose it.

| Ability | Permission | Notes |
| --- | --- | --- |
| `stringbook/search-strings` | public | Same as the REST endpoint (`search`, `scope`, `with`, `case_sensitive`, `project`, `catalog_id`, …); read-only. |
| `stringbook/list-projects` | `edit_posts` | Projects, catalogs (ids, counts, dates), allowed hosts. |
| `stringbook/find-projects` | `edit_posts` | Searches a platform (and the plugin and theme directories on wp.org). |
| `stringbook/list-languages` | `edit_posts` | Languages of a path: `locale`, `options`, name, percent. |
| `stringbook/add-project` | `manage_options` | Adds a settings page project; fails on duplicates and on addresses that are not allowed. |
| `stringbook/remove-project` | `manage_options` | Destructive: removes a settings page project and its strings. |
| `stringbook/sync` | `manage_options` | Runs a sync now (can take minutes); `force` re-downloads all. |
| `stringbook/get-sync-status` | `edit_posts` | Last log, running flag, next cron run, frequency. |

A typical agent flow is `find-projects`, then `list-languages`, then
`add-project`, then `sync`, then `search-strings`. When you add an ability,
give it input and output schemas and annotations (`readonly`, `destructive`,
`idempotent`). Use `'default' => array()` on input schemas whose fields are
all optional, so calls without input pass validation.

## Conventions

- Follow the WordPress Coding Standards: tabs, Yoda conditions, aligned `=>`
  and `=`, and docblocks on every function.
- Text domain `stringbook`. Write UI strings in English, wrap them in
  `__()`/`esc_html__()`, and add `/* translators: */` comments for
  placeholders.
- Escape on output (`esc_html`, `esc_attr`, `esc_url`), sanitize on input,
  `$wpdb->prepare()` everything, and check capabilities and nonces on writes.
- **Security:** remote fetches only go to allowed hosts and use
  `wp_safe_remote_get` with response size limits. Never make a host
  allowlist check optional; the sync checks it again before each project.
- **Front end:** vanilla JS and no dependencies (`view.asset.php` is empty).
  Build the DOM with `el()`/`textContent`; never use `innerHTML` with data.
- **CSS:** plain CSS with native nesting (always write the `&`) and no build.
  In `style.css`, spacing, font sizes and colors are `--stringbook-*`
  custom properties on `.stringbook`, listed in README.md. Their
  defaults are WordPress presets (`var(--wp--preset--…, fallback)`) wherever
  one fits; greys are `color-mix()` of `currentcolor`, never fixed colors, so
  they follow the theme and dark backgrounds. Buttons the visitor clicks have
  `wp-element-button`. Use `em` only for small details no preset fits.
- **Accessibility:** use `aria-sort` on the sort buttons, label every input,
  give comboboxes `role="combobox"`, `aria-expanded` and
  `aria-activedescendant`, and announce result counts with `aria-live`.
- **Version bumps:** the version is in `stringbook.php` (header and
  `STRINGBOOK_VERSION`), `readme.txt` (Stable tag and the first
  changelog entry), `package.json`, `package-lock.json`, `block.json`,
  `editor.asset.php` and `view.asset.php`. `tests/phpunit/unit/test-version.php`
  fails until they all match. For example, from 1.0.0 to 1.1.0:
    - `sed -i "s/1\.0\.0/1.1.0/" stringbook.php blocks/stringbook/block.json blocks/stringbook/editor.asset.php blocks/stringbook/view.asset.php`
    - `sed -i "s/^Stable tag: .*/Stable tag: 1.1.0/" readme.txt`, then add
      `= 1.1.0 =` at the top of the changelog;
    - `npm version 1.1.0 --no-git-tag-version` (`package.json` and
      `package-lock.json`).

## Checking your work

Install the tools once with `composer install` and `npm install`. Then:

1. Lint:
   - `composer lint:php` (PHP_CodeSniffer, WordPress standards, also on the
     tests), `composer compat:php` (PHP 7.4+), `composer lint:phpstan`,
     `composer lint:phpmd` (if PHPMD reports stale results, delete its cache:
     `rm -rf ~/.pdepend`);
   - `npm run lint:js`, `npm run lint:css`, `npm run lint:md:docs`,
     `npm run lint:pkg-json`; or all of them with `composer lint`.
2. Unit tests, fast and without WordPress: `composer test` (PHPUnit +
   WP_Mock, `tests/phpunit/unit`) and `npm run test:unit` (Vitest + jsdom,
   `tests/js`).
3. Integration tests, with WordPress and MySQL (`tests/phpunit/integration`):
   `bin/install-wp-tests.sh wordpress_test root '' localhost latest`, then
   `composer test:integration` (and `composer test:integration:multisite`).
   They never use the network: `Stringbook_TestCase` answers
   requests from `tests/phpunit/integration/data` (add a fixture there for a
   new API call). It also skips the `START TRANSACTION`/`COMMIT` of
   `replace_strings()`, which would end each test's rollback transaction.
4. End-to-end tests (`tests/e2e`, Playwright on `@wordpress/env`):
   `npm run wp-env start`, then `npm run test:e2e`. The mu-plugin in
   `tests/e2e/mu-plugins` serves the platform's answers from fixtures.
   Specs import `test` from `tests/e2e/coverage.js`, which records
   Chromium's coverage of the plugin's scripts; the run writes
   `artifacts/coverage/lcov.info` (flag `e2e` on Codecov). It is the only
   coverage of `editor.js` and `admin.js`. Leave a page with `page.goto()` or
   `page.reload()`: Chromium forgets the coverage of a page left by a click.
5. By hand, on a WordPress test site with the plugin folder symlinked into
   `wp-content/plugins/`:
   - the front end: search, quotes, scopes, sorting, paging, two blocks on one
     page (separate URL parameters), mobile at 375px;
   - the editor: pick a project, change the language, sub-projects, every
     inspector toggle, with no console errors;
   - the settings page: add, search, remove and save projects, then Sync now;
   - the abilities: `wp_get_ability( 'stringbook/…' )->execute( … )`
     from a PHP script that loads `wp-load.php`, as an administrator and as an
     anonymous user.
6. Plugin Check on the development folder: tick "Use .pcpignore custom
   exclusions" (or `wp plugin check stringbook --use-pcpignore`), so
   it checks only what goes in the zip, as the workflow does.
7. To ship: `composer zip` builds `stringbook.zip` without the files
   in `.distignore`, with the folder at the root of the zip.

**Files left out of the plugin.** `.distignore` (the zip, the deploy and the
Plugin Check workflow), `.pcpignore` (a local Plugin Check run) and the
`export-ignore` lines of `.gitattributes` (`git archive`) hold one list: paths
from the plugin root, directories (with a trailing slash) first, then files,
each in byte order (`LC_ALL=C sort`). `.pcpignore` is a copy of `.distignore`;
`.gitattributes` leaves out what `.gitignore` already keeps out of Git.
`tests/phpunit/unit/test-ignore-lists.php` fails when they drift: a new
development file goes in all three.

The workflows in `.github/workflows` run all of this on pushes and pull
requests (PHP 7.4 to 8.6, several WordPress versions, single site and
multisite), plus Plugin Check, and deploy tags to WordPress.org.

## Things to know

- The PO export has no translator names or warnings. Searching or filtering
  by user or by warnings was considered and dropped.
- One project per block is deliberate: several projects made the UI and URL
  state complex for little benefit. Use one block per project.
- Some sandboxes cannot reach translate.wordpress.org. If HTTP fails there,
  test with fixtures, and say that the production behaviour is unverified.
