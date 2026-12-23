=== Performant Product Feed Diagnostics ===
Tags: product feed, google shopping, merchant center, gtin, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks every WooCommerce product against Google's product data rules and shows each problem on the product, with the fix. No account, no connection.

== Description ==

Performant Product Feed Diagnostics is in development and not yet released.

== External services ==

Performant Product Feed Diagnostics connects to no outside service. Its code makes no HTTP request to Google, to its authors or to anyone else, and it sends nothing anywhere.

A check run is queued on WooCommerce's Action Scheduler or on WordPress's WP-Cron. Those systems start their work with their own request to this same site, as they do for every plugin. That request is WordPress's or WooCommerce's and carries nothing from this plugin.

The plugin links to Google's help pages and to Google Merchant Center. These are ordinary links. They open only when you click them, and the plugin loads nothing from them.

== Frequently Asked Questions ==

= For developers: can I change the values that are checked? =

Yes. The filter `perffeed_item_values( array $values, WC_Product $item )` receives the values read for one product or variation (`title`, `description`, `image`, `price`, `brand`, `gtin`, only those read for that kind of item). Return the array with your changes. Keys that were not read for that item, such as `brand` when the brand source is off, are ignored if you add them, and what you return is cleaned the same way as stored values.

= For developers: can I react to each checked item, or change the row limit? =

Yes. The action `perffeed_item_checked( int $item_id, array $problems )` runs after each item's result is stored; each problem has `rule`, `level` and `detail`. The filter `perffeed_max_items( int $max )` changes the most rows the plugin keeps (default 50,000).

= Why do some problems link to Google's help pages? =

Each rule links to the Google help page that describes it, so you can read Google's own wording. The links open only when you click them. The plugin makes no request to Google; see External services.

= Can I use it from the command line? =

Yes. `wp performant-feed list` prints the problems found (`--level=error|warning`, `--rule=<rule>`, `--product=<id>`, `--format=table|json|csv`). `wp performant-feed check --product=<id>` checks one product and all its variations now. `wp performant-feed check` with no option runs a whole check in the shell, with a progress bar; it exits 1 if it could not start, was cancelled, stopped, or a product could not be checked. An unknown option value or a product that can't be checked exits with code 2.

= How do I remove the plugin from a large network? =

Run `wp performant-feed cleanup --network`, then delete the plugin. It removes the plugin's data from every site, 100 sites at a time. Sites with Keep data on keep their data. Without it, deleting the plugin does the same walk itself, which can be too slow on a very large network.

== Changelog ==

= 0.1.0 =
* WP-CLI: `wp performant-feed cleanup --network` removes the plugin's data from every site of a network.
* In development.
* WP-CLI: `wp performant-feed list`, `wp performant-feed check` (a whole run in the shell) and `check --product=<id>`.
* A product or variation that is trashed, deleted or unpublished loses its checked rows at once.
