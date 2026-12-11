=== MT Anuncios ===
Tags: adsense, ads, ads.txt, shortcode, advertising
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.7.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Labelled Google AdSense units in posts (in the text, Multiplex, sidebar, sticky bottom bar) and the site's ads.txt file.

== Description ==

MT Anuncios is the advertising plugin of MasterTutoriales. It places up to three Google AdSense units in each post: before the text, at a chosen point of the text and at the end. Every unit carries a visible label, has reserved space to avoid layout shifts and is only activated when it approaches the screen.

Features:

* Automatic insertion in the selected post types, with a minimum word count for each position.
* Multiplex unit after the article (after the text and the sharing buttons), automatic or with [mt_anuncio_multiplex].
* Fixed 300x600 sidebar unit with [mt_anuncio_lateral], for the sidebar template part: posts only, desktop screens only (782 px or wider); on phones it is neither shown nor loaded.
* Optional sticky bottom bar (position 6): 320x50 or 320x100 on phones and 728x90 on desktop, shown after the first scroll, with label and close button, leaves room at the bottom of the page so it never covers content, and disappears when Google has no ad.
* Optional second in-text unit (position 2b) with its own ad slot and percentage, only in long posts.
* Shortcodes for manual placement: [mt_anuncio_antes], [mt_anuncio_medio], [mt_anuncio_medio_2] and [mt_anuncio_final]. Where a shortcode is used, that position is not inserted automatically. Each shortcode works once per page.
* Optional ad units on the front page, placed with the shortcodes in the front page template.
* Audience control: one checkbox for logged-out visitors and one for each user role. Logged-in users only receive ads when all of their roles are allowed. Users who do not receive ads can see a placeholder instead.
* Per-post "No ads" checkbox and lists of excluded categories and post IDs.
* Serves /ads.txt as plain text. The AdSense line is generated from the publisher ID; any other line is edited in the settings.
* Optional removal of all plugin data when the plugin is deleted.

== External services ==

This plugin loads Google AdSense on the public pages where ads are shown, so that Google can display advertising.

* What is sent: the visitor's browser requests the AdSense script and ad units from Google servers (pagead2.googlesyndication.com and related Google domains). Google receives the usual browser data, such as IP address, user agent and the page URL, and may use cookies according to the visitor's consent choices.
* When: only on pages where an ad unit is shown and only for the audiences selected in the settings.
* Service provider: Google LLC. Terms: https://policies.google.com/terms Privacy policy: https://policies.google.com/privacy

== Installation ==

1. Plugins > Add New > Upload Plugin > choose mt-anuncios.zip > Activate.
2. Settings > MT Anuncios: enter the publisher ID and the slot number of each ad unit, then save.

== Uninstall ==

By default, deleting the plugin keeps its settings for a future reinstall. To delete every trace, tick "Al eliminar el plugin, borrar todos sus datos" at the end of the settings page before deleting the plugin. This removes the settings (including the ads.txt content) and the per-post "No ads" checkbox. Deactivating or updating the plugin never deletes data.

== Changelog ==

= 2.7.0 =
* New position 6: sticky bottom bar with its own responsive ad slot. Size fixed by CSS (320x50 or 320x100 on phones, 728x90 or nothing on desktop), shown after the first scroll, labelled, with a close button (stays closed for the browser session), adds bottom padding so it never covers content and moves the floating subscribe and accessibility buttons above it, removed when the unit is unfilled. Same audience rules and exclusions as the other units; optional on the front page.
* Front page units no longer expand to the full screen width on phones (data-full-width-responsive="false") and have no side padding on phones, so the ad stays inside its box (iPhone Safari recalculated the full-width layout when the address bar showed or hid).

= 2.6.1 =
* Only visible ad units are activated, and the AdSense library is not loaded at all when no unit is visible (for example a page whose only unit is the sidebar one, on a phone).
* Short description within 150 characters (Plugin Check).

= 2.6.0 =
* New position 4: fixed 300x600 sidebar unit with the [mt_anuncio_lateral] shortcode (posts only, desktop only, same audience rules and exclusions as the other units, works even when the other shortcodes are disabled).
* New position 2b: a second in-text unit with its own ad slot and percentage (for example 40% and 60%), only in posts with a minimum word count (1,000 by default) and always at the minimum distance from the first one. Shortcode [mt_anuncio_medio_2].
* The in-text percentage now goes up to 80%.
* New position 5: Multiplex unit after the article, inserted automatically after the sharing buttons or placed with [mt_anuncio_multiplex].
* The placeholder for users who do not receive ads names the position.

= 2.5.1 =
* Import: only known settings with the expected type (list or single value) are read from the file; anything else is ignored, so a malformed file cannot cause PHP warnings.
* GitHub links point to the shared repository: https://github.com/MasterTutoriales/mt-plugins
* LICENSE file included in the zip.

= 2.5.0 =
* Export and import settings as a JSON file (Ajustes › MT Anuncios › Exportar e importar ajustes). Imported values go through the same validation as the settings form.
* The version shown on the settings screen now comes from the plugin constant.

= 2.4.2 =
* Code quality fixes from SonarQube Cloud (no security issues).
* Full GPL-3.0-or-later notice, SPDX tags, Update URI: false and GitHub links restored.

= 2.4.1 =
* Accessibility of the settings screen: settings tables are no longer marked as layout tables, and every field has an associated label (SonarQube Cloud: Web:S5258, Web:InputWithoutLabelCheck).

= 2.4.0 =
* New "Desinstalación" setting: optionally delete all plugin data when the plugin is deleted.
* Readme in English with "Tested up to" and an "External services" section (Plugin Check).

= 2.3.0 =
* MasterTutoriales header (logo, website and GitHub) on the settings screen and links in the plugin list.
* Licence GPL-3.0-or-later.

= 2.2.0 =
* Serves /ads.txt: the AdSense line is generated from the publisher ID; the other lines are edited in the settings.

= 2.0.0 =
* New shortcodes [mt_anuncio_antes], [mt_anuncio_medio] and [mt_anuncio_final].
* New "Quién recibe anuncios" section with one checkbox per audience and role.

= 1.0.0 =
* First version.
