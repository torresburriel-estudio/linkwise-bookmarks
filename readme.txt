=== Linkwise Bookmarks ===
Contributors: torresburriel
Tags: bookmarks, links, linkblog, rss, widget
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your public Linkwise bookmarks on your WordPress site.

== Description ==

Linkwise is a place to save the links you find interesting. This plugin brings your public Linkwise bookmarks to your WordPress site:

* A full list, grouped by month, with the `[linkwise]` shortcode.
* A widget with your latest bookmarks.
* Only public bookmarks are shown. Private ones never leave Linkwise.

Bookmarks can arrive in two ways:

1. **Linkwise sends them (recommended).** Every time you save, edit or delete a public bookmark, Linkwise sends the full list to your site. It is instant and it also works when your hosting cannot reach Linkwise, which happens with some hosting companies and networks.
2. **Your site reads your Linkwise RSS feed every hour.** No setup in Linkwise.

The plugin always keeps the last good copy, so your page never goes empty if Linkwise cannot be reached.

= Shortcode =

* `[linkwise]` all public bookmarks
* `[linkwise limit="20"]` the latest 20
* `[linkwise tag="ai"]` only bookmarks with that tag
* `[linkwise per_page="50"]` 50 bookmarks per page (30 by default)
* `[linkwise archive="0"]` without the month archive

= For theme developers =

* `linkwise_get_bookmarks( $limit, $tag )` returns the stored bookmarks.
* `add_theme_support( 'linkwise' )` disables the plugin's minimal styles.
* The `linkwise_bookmarks_changed` action fires when the list changes, useful to purge page caches.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings › Linkwise and write your Linkwise username.
3. To receive updates from Linkwise (recommended), open Settings › Connect to WordPress in Linkwise and paste your site address and the key shown in Settings › Linkwise.
4. Add `[linkwise]` to a page, or the «Linkwise: latest bookmarks» widget to a sidebar.

== Frequently Asked Questions ==

= The RSS feed cannot be read from my server =

Some hosting companies, and some networks in Spain during football matches, block connections to certain cloud providers. Use the push option: Linkwise connects to your site instead, and that direction is not blocked.

= Is my key safe? =

The key only allows Linkwise to replace the list of public bookmarks on your site. You can create a new one at any time in Settings › Linkwise.

== External services ==

This plugin connects to Linkwise (by default https://linkwise.torresburriel.com) to read the public RSS feed of the username you set. It sends no data about your site or your visitors. When you use the push option, Linkwise sends your public bookmarks to your site. Linkwise terms: https://linkwise.torresburriel.com/terms. Privacy policy: https://linkwise.torresburriel.com/privacy.

== Changelog ==

= 2.2.0 =
* The archive, tag filters and pages update the list in place, without reloading the page. Back and forward work, results are announced to screen readers and it still works without JavaScript.
* New `linkwise:updated` JavaScript event for themes.

= 2.1.0 =
* The full list is paged (30 per page by default) and has a month archive.
* Tags filter the list. Filtered and paged pages are not indexed by search engines.
* New shortcode attributes: per_page and archive.

= 2.0.2 =
* Connection test through the deliveries address: POST /wp-json/linkwise/v1/bookmarks with {"test":true}. Some hosting firewalls block /ping.

= 2.0.1 =
* The connection test also accepts POST, for hosting firewalls that reject server-to-server GET requests.

= 2.0.0 =
* Works for any Linkwise user: set your username in the settings.
* RSS feed and push from Linkwise, with a connection test endpoint.
* Widget, shortcode with limit and tag, English and Spanish.

= 1.0.0 =
* First version for dani.torresburriel.com.
