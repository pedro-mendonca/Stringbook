=== Stringbook – Translation Catalog ===
Contributors: pedromendonca
Donate link: https://github.com/sponsors/pedro-mendonca
Tags: translation, glotpress, glossary, localization, search
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search translations from translate.wordpress.org, or any GlotPress install, on your site.

== Description ==

Stringbook keeps a local copy of the translations of projects on a translation platform (translate.wordpress.org, or any other GlotPress install) and shows them in a fast, searchable block. Translation teams use it as a glossary: how was this string translated in WordPress, in a plugin, in a theme?

1. Settings › Stringbook › Projects: add projects (address, project path, language, sub-projects), or add them from the block itself.
2. The plugin downloads each project's translations (one PO export per project and sub-project), then checks again as often as set in the settings (once a day by default) and only downloads what changed.
3. Add the "Stringbook" block to a page, or the `[stringbook]` shortcode where there are no blocks, such as the Classic Editor.

= Search =

Visitors get GlotPress's search options: case-sensitive search; term scope (originals, translations, context, references, comments, both originals and translations, or any); and "with comment", "with context", "with plural". Each option can be turned off per block. They can also choose 10, 25, 50 or 100 strings per page. Column headers sort A to Z, Z to A, or back to the default order (a "Sort by" field on narrow screens).

Searches find strings with all the words, in any order; put a phrase in "double quotes" to find those words together, as typed. Searches are case and accent insensitive (database collation) unless case-sensitive search is ticked. Exact matches come first, then strings that start with the search, then those that contain it.

The search is kept in the page URL (?stringbook_s=…, and stringbook2_s=… for a second table on the page), so results can be shared as links. The first page comes with the page, so the table shows at once, without waiting for a request.

= Block heading =

The block can show the project title (its name on the translation platform, at the heading level you choose), the language, the share of strings translated (with a progress bar) and the date its translations last changed. The language and the progress are on by default; the title and the date are off (Display panel).

= Shortcode =

Where there are no blocks, such as the Classic Editor, the shortcode shows the same table:

`[stringbook path="wp/dev" locale="pt"]`

Add the project in Settings › Stringbook › Projects first. The info icon next to its name has its shortcode, ready to copy.

These attributes choose the project. Without any, the table shows the site's project, if there is only one:

* `path` and `locale`: the project path and the first part of its language, such as `pt` in pt/default.
* `set`: the translation set, the second part of the language. Only needed when the site has the project in more than one set.
* `subprojects`: `true` or `false`, for the project with or without its sub-projects.
* `address`: the address of the translation platform.
* `project`: the project id, instead of all the above.

These choose what the table shows:

* `include`: only these sub-projects, by path, comma separated.
* `per_page`, `title_level`, `width` (such as `800px`) and `align` (`left`, `center`, `right`, `wide` or `full`).
* `scopes` (`original`, `translation`, `context`, `references`, `comments`, `both`, `any`) and `with_options` (`comment`, `context`, `plural`): the search options offered, comma separated.
* `true` or `false`: `show_title`, `link_title`, `show_language`, `show_progress`, `show_updated`, `show_comments`, `show_references`, `show_links`, `show_project_filter`, `show_per_page`, `allow_case` and `allow_sorting`.

For example:

`[stringbook path="wp/dev" locale="pt" show_title=true allow_case=false per_page=25]`

Settings › Stringbook › Help explains each attribute.

= Automatic updates =

Settings › Stringbook › Synchronisation › Automatic updates sets how often the plugin checks for new translations: every hour, twice a day, once a day (default), once a week, or never (only "Sync now"). Only translations that changed are downloaded again.

Each project in the settings has an Update action that downloads its translations again at once, and a trash action that removes it and its translations at once, after confirming.

= Allowed addresses =

Settings › Stringbook › Advanced lists the installs the site may download from. Each line is a host (translate.wordpress.org) or, for an install in a folder, the host and folder (translate.example.com/glotpress). Pasting any page of the install works too.

= Abilities (MCP) =

On WordPress 6.9+ the plugin registers abilities with the Abilities API, so AI agents and MCP clients (through the MCP Adapter) can use it. All are named stringbook/*:

* search-strings (anyone);
* list-projects, find-projects, list-languages, get-sync-status (users who can edit posts);
* add-project, remove-project, sync (administrators).

= REST API =

The block searches through a public endpoint, which other sites and tools can use too:

`GET /wp-json/stringbook/v1/strings`

Parameters: `s`, `scope` (any, both, original, translation, context, references, comments), `with` (comment, context, plural), `case`, `orderby` (original, translation, project), `order`, `projects` (project ids, comma separated), `catalog` (one catalog id), `page`, `per_page` (at most 100).

= For developers =

Filters:

* `stringbook_providers`: the translation platforms, as classes extending `Stringbook\Provider`, keyed by id. GlotPress is built in.
* `stringbook_allowed_hosts`: the addresses the plugin may download from.
* `stringbook_add_project_capability`: the capability needed to add projects from a block (default `manage_options`).
* `stringbook_title_url`: where the block title links to.
* `stringbook_language_name`: the language name shown in the block.

The source code, tests and full developer documentation are in the plugin's repository (README.md).

== External services ==

The plugin downloads translations and lists of projects from translation platforms. It sends nothing about your visitors or users: searches on your site run on your own database, and visitors' browsers only talk to your site.

= translate.wordpress.org, or another GlotPress install =

GlotPress is the translation platform of WordPress.org. The plugin connects to translate.wordpress.org, and to any other GlotPress install an administrator adds in Settings › Stringbook › Advanced:

* When it syncs (automatically at the frequency set in Settings › Stringbook › Synchronisation, with "Sync now", or soon after a project is added or changed), to read the project, its sub-projects and their languages from the GlotPress API (`/api/projects/…`), and to download the translations as a PO file (`/projects/…/export-translations/`).
* When someone who can edit posts looks for a project or a language in the block editor or on the settings page, or an AI agent does through the plugin's abilities.

Each request sends the project path, its language and translation set, and a user agent with the plugin's version and your site's address, such as `Stringbook/1.1.0; https://example.com/`.

translate.wordpress.org is run by WordPress.org: [privacy policy](https://wordpress.org/about/privacy/). Another GlotPress install is run by whoever hosts it, under their own terms and privacy policy.

= api.wordpress.org =

* When someone looks for a project on translate.wordpress.org in the block editor or on the settings page, or an AI agent does through the plugin's abilities, the plugin also searches the WordPress.org plugin and theme directories (`api.wordpress.org/plugins/info/1.2/` and `api.wordpress.org/themes/info/1.2/`) with the search text.
* When it syncs, the plugin shows each language with its own name (such as "Português") from WordPress's list of available translations, which WordPress downloads from `api.wordpress.org/translations/core/1.0/` when it does not have a recent copy.

These requests send WordPress's own user agent, with the WordPress version and your site's address. api.wordpress.org is run by WordPress.org: [privacy policy](https://wordpress.org/about/privacy/).

== Frequently Asked Questions ==

= Does it slow down translate.wordpress.org or my site? =

No. Each project is downloaded with one request per sub-project, only when it changed, and searches run on your own database.

= Can I use another GlotPress install? =

Yes. Add its address in Settings › Stringbook › Advanced, then pick it when you add a project.

= Can I use it with the Classic Editor? =

Yes, with the `[stringbook]` shortcode. Copy it from the info icon of the project in Settings › Stringbook › Projects, and paste it in a post or page.

= Does it show translator names or warnings? =

No. The PO export the plugin downloads does not include them.

= How do I match my theme? =

Usually there is nothing to do: the table takes the theme's spacing, font sizes, text color and buttons, and works on dark backgrounds. Each block has Color, Typography and Dimensions settings, and Appearance › Editor › Styles › Blocks › Stringbook changes every block of the site. Other details are CSS custom properties on `.stringbook`, which you can set in Additional CSS: `--stringbook-highlight` (search terms), `--stringbook-progress-color`, `--stringbook-font-mono` (placeholders such as %s), `--stringbook-radius`, `--stringbook-gap`, `--stringbook-space` and `--stringbook-border-color`. For example:

`.stringbook { --stringbook-highlight: #ffe58a; }`

= How can I translate Stringbook into my language? =

On [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/stringbook/), with a WordPress.org account: pick your language and suggest translations, which your language's translation team reviews.

= What is removed when I delete the plugin? =

The downloaded translations and their cache, always: they are downloaded again if you install the plugin again. The settings (projects, allowed addresses, sync frequency) are removed too, unless you turn on "Keep the settings when the plugin is deleted" in Settings › Stringbook › Advanced. Deactivating the plugin removes nothing.

== Screenshots ==

1. The table on the front end, here with Twenty Twenty-Five: search terms are highlighted, plural forms, placeholders, comments and references are shown.
2. On phones, each string is a card.
3. The block in the editor: pick a project on translate.wordpress.org or another GlotPress install, its language and sub-projects. The preview is the real table.
4. Settings › Stringbook: the projects administrators added, each with its shortcode ready to copy.
5. Synchronisation: how often to check for new translations, Sync now, and the status of each catalog.

== Changelog ==

= 1.1.0 =
* New `[stringbook]` shortcode, to show the table where there are no blocks, such as the Classic Editor.
* The settings page shows the shortcode of each project, ready to copy.
* New Help tab on the settings page: how to find projects, and the shortcode's attributes.
* Fixed: with more than one table on a page, opening a shared link could lose the chosen Term scope.

= 1.0.0 =
* First release.
