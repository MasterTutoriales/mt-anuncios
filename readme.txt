=== MT Anuncios ===
Tags: adsense, ads, ads.txt, advertising
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.4.1
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Up to three Google AdSense ads per post, always labelled, with reserved space and lazy activation. Also serves /ads.txt.

== Description ==

* Three positions: before the text, inside the text (at a chosen percentage, only after a paragraph and never next to lists, tables, images, buttons or forms) and at the end.
* Automatic insertion or shortcodes: [mt_anuncio_antes], [mt_anuncio_medio], [mt_anuncio_final]. On the home page, only shortcodes placed in the template.
* Every ad carries the label "Anuncios" or "Enlaces patrocinados", the only two labels Google allows.
* Space is reserved before the ad loads, so the page does not jump. Ads below the screen are activated only when they come close (lazy loading).
* Choose who receives ads: visitors without a session and each user role. People who manage the site should not generate their own impressions or clicks.
* Exclusions by post, category and a checkbox in the editor of each post.
* /ads.txt: the AdSense line is generated from the publisher ID; the rest is edited in the settings. While the Ads.txt Manager plugin is active, MT Anuncios does not serve the file.

== External services ==

This plugin loads Google AdSense to show ads.

* Service: Google AdSense, script https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js
* When: on posts (and on the home page, only if ad shortcodes are used) for visitors whose role receives ads, when an ad position is shown.
* Data: the visitor's browser connects to Google, which receives the page address, IP address, browser data and cookies according to the visitor's consent choices.
* Terms: https://www.google.com/adsense/new/localized-terms
* Privacy: https://policies.google.com/privacy

== Installation ==

1. Plugins > Add New > Upload Plugin > choose mt-anuncios.zip > Activate.
2. Settings > MT Anuncios: publisher ID, ad unit numbers and positions.

== Uninstall ==

By default, deleting the plugin keeps its settings. To delete everything, tick "Al eliminar el plugin, borrar todos sus datos" at the end of the settings page and save before deleting the plugin. This removes the settings and the per-post "no ads" marks. Deactivating or updating the plugin never deletes data.

== Changelog ==

= 2.4.1 =
* Full GPL-3.0-or-later notice and SPDX tags in every file; Update URI: false.
* GitHub links now point to the plugin repository.

= 2.4.0 =
* New "Desinstalación" setting: optionally delete all settings and post marks when the plugin is deleted.
* Readme for Plugin Check.

= 2.3.0 =
* MasterTutoriales header (logo, website and GitHub) on the settings screen and links in the plugin list.
* Licence GPL-3.0-or-later.

= 2.2.0 =
* Serves /ads.txt with the AdSense line generated from the publisher ID.
