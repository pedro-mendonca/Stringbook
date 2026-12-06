=== Translation Lookup ===
Contributors: pedromendonca
Donate link: https://github.com/sponsors/pedro-mendonca
Tags: translation, glotpress, glossary, localization, search
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search translations from translate.wordpress.org, or any GlotPress install, on your site.

== Description ==

Translation Lookup keeps a local copy of the translations of projects on a translation platform
(translate.wordpress.org, or any other GlotPress install) and shows them in a fast, searchable block.
Translation teams use it as a glossary: how was this string translated in WordPress, in a plugin, in a theme?

1. Settings › Translation Lookup › Projects: add projects (address, project path, language, sub-projects),
   or add them from the block itself.
2. The plugin downloads each project's translations (one PO export per project and sub-project), then
   checks again as often as set in the settings (once a day by default) and only downloads what changed.
3. Add the "Translation Lookup" block to a page.

= Search =

Visitors get GlotPress's search options: case-sensitive search; term scope (originals,
translations, context, references, comments, both originals and translations, or any); and
"with comment", "with context", "with plural". Each option can be turned off per block. They can also
choose 10, 25, 50 or 100 strings per page. Column headers sort A to Z, Z to A, or back to the default order
(a "Sort by" field on narrow screens).

Searches find strings with all the words, in any order; put a phrase in "double quotes" to find
those words together, as typed. Searches are case and accent insensitive (database collation) unless
case-sensitive search is ticked. Exact matches come first, then strings that start with the search,
then those that contain it.

The search is kept in the page URL (?lookup_s=…, and lookup2_s=… for a second table on the page),
so results can be shared as links. The first page comes with the page, so the table shows at once,
without waiting for a request.

= Block heading =

The block can show the project title (its name on the translation platform, at the heading level you
choose), the language, the share of strings translated (with a progress bar) and the date its
translations last changed. The language and the progress are on by default; the title and the date
are off (Display panel).

= Automatic updates =

Settings › Translation Lookup › Synchronisation › Automatic updates sets how often the plugin checks
for new translations: every hour, twice a day, once a day (default), once a week, or never (only
"Sync now"). Only translations that changed are downloaded again.

Each project in the settings has an Update action that downloads its translations again at once,
and a trash action that removes it and its translations at once, after confirming.

= Allowed addresses =

Settings › Translation Lookup › Advanced lists the installs the site may download from. Each line is
a host (translate.wordpress.org) or, for an install in a folder, the host and folder
(translate.example.com/glotpress). Pasting any page of the install works too.

= Abilities (MCP) =

On WordPress 6.9+ the plugin registers abilities with the Abilities API, so AI agents and MCP clients
(through the MCP Adapter) can use it. All are named translation-lookup/*:

* search-strings (anyone);
* list-projects, find-projects, list-languages, get-sync-status (users who can edit posts);
* add-project, remove-project, sync (administrators).

= REST API =

The block searches through a public endpoint, which other sites and tools can use too:

`GET /wp-json/translation-lookup/v1/strings`

Parameters: `s`, `scope` (any, both, original, translation, context, references, comments),
`with` (comment, context, plural), `case`, `orderby` (original, translation, project), `order`,
`projects` (project ids, comma separated), `catalog` (one catalog id), `page`, `per_page` (at most 100).

= For developers =

Filters:

* `translation_lookup_providers`: the translation platforms, as classes extending
  `Translation_Lookup_Provider`, keyed by id. GlotPress is built in.
* `translation_lookup_allowed_hosts`: the addresses the plugin may download from.
* `translation_lookup_add_project_capability`: the capability needed to add projects from a block
  (default `manage_options`).
* `translation_lookup_title_url`: where the block title links to.
* `translation_lookup_language_name`: the language name shown in the block.

The source code, tests and full developer documentation are in the plugin's repository (README.md).

== Frequently Asked Questions ==

= Does it slow down translate.wordpress.org or my site? =

No. Each project is downloaded with one request per sub-project, only when it changed, and searches
run on your own database.

= Can I use another GlotPress install? =

Yes. Add its address in Settings › Translation Lookup › Advanced, then pick it when you add a project.

= Does it show translator names or warnings? =

No. The PO export the plugin downloads does not include them.

= How do I match my theme? =

Usually there is nothing to do: the table takes the theme's spacing, font sizes, text color and buttons, and works on
dark backgrounds. Each block has Color, Typography and Dimensions settings, and Appearance › Editor › Styles › Blocks ›
Translation Lookup changes every block of the site. Other details are CSS custom properties on `.translation-lookup`,
which you can set in Additional CSS: `--translation-lookup-highlight` (search terms), `--translation-lookup-progress-color`,
`--translation-lookup-font-mono` (placeholders such as %s), `--translation-lookup-radius`, `--translation-lookup-gap`,
`--translation-lookup-space` and `--translation-lookup-border-color`. For example:
`.translation-lookup { --translation-lookup-highlight: #ffe58a; }`

= What is removed when I delete the plugin? =

The downloaded translations and their cache, always: they are downloaded again if you install the
plugin again. The settings (projects, allowed addresses, sync frequency) are removed too, unless you
turn on "Keep the settings when the plugin is deleted" in Settings › Translation Lookup › Advanced.
Deactivating the plugin removes nothing.

== Screenshots ==

1. The table on the front end, here with Twenty Twenty-Five: search terms are highlighted, plural forms, placeholders, comments and references are shown.
2. On phones, each string is a card.
3. The block in the editor: pick a project on translate.wordpress.org or another GlotPress install, its language and sub-projects. The preview is the real table.
4. Settings › Translation Lookup: the projects administrators added.
5. Synchronisation: how often to check for new translations, Sync now, and the status of each catalog.

== Changelog ==

= 1.0.0 =
* First release.
