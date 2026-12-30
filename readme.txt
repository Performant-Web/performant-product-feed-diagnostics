=== Performant Product Feed Diagnostics ===
Contributors: performantweb
Tags: product feed, google shopping, merchant center, gtin, woocommerce
Requires at least: 6.8
Tested up to: 7.2
WC tested up to: 11.4
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks every WooCommerce product against Google's product data rules and shows each problem on the product, with the fix. No account, no connection.

== Description ==

Performant Product Feed Diagnostics answers one question for a WooCommerce store: which of my products will Google refuse, and what do I change? It reads each published product and each variation the way a product feed starts from it, and compares it with the product data rules Google publishes. Each problem it finds is shown with its field, its fix and a link to Google's help page, on the plugin's screen and on the product's own edit screen. Saving a product checks it again at once.

The 15 rules are grouped as follows:

* Title: missing, longer than 150 characters, or all capitals.
* Description: missing, or longer than 5,000 characters.
* Image: missing, in a format Google doesn't accept, smaller than 500 × 500 pixels, or too large for Google (more than 64 megapixels or 16 MB).
* Price: missing.
* Brand: missing, a placeholder, or longer than 70 characters.
* GTIN: missing, or not valid.

Each variation of a variable product is checked as its own item. Brand and GTIN are read from where the store keeps them: WooCommerce's Brands, an attribute, a custom field, or WooCommerce's GTIN field. The Sources tab says which, and a rule whose source is off or unavailable is shown as Not checked, with the reason.

Results are on WooCommerce → Product Feed Diagnostics, in three tabs: Problems, Rules and Sources. The box on each product's edit screen shows that product's problems.

The plugin does not make or send a product feed, does not connect to Google or to anyone else, and does not change a product. It works beside whichever feed or sync plugin the store uses, and names none of them.

This compares your products with the rules Google publishes. Google decides in Merchant Center what it accepts, and can refuse a product for reasons that can't be seen here.

== External services ==

Performant Product Feed Diagnostics connects to no outside service. Its code makes no HTTP request to Google, to its authors or to anyone else, and it sends nothing anywhere.

A check run is queued on WooCommerce's Action Scheduler or on WordPress's WP-Cron. Those systems start their work with their own request to this same site, as they do for every plugin. That request is WordPress's or WooCommerce's and carries nothing from this plugin.

The plugin links to Google's help pages and to Google Merchant Center. These are ordinary links. They open only when you click them, and the plugin loads nothing from them.

== Frequently Asked Questions ==

= Will this tell me whether Google approved my products? =

No. The plugin checks your products against the rules Google publishes and shows what it finds. It does not say whether Google has approved, accepted or will accept a product. Google decides that in Merchant Center, and can refuse a product for reasons that can't be seen here.

= Why does a rule say Not checked? =

The rule needs a value from a source that is switched off or no longer exists, so the plugin leaves that rule out rather than guess. The Rules tab gives the reason. For example, if WooCommerce's Brands are switched off, brand is not checked until you choose another source on the Sources tab.

= Where does it read brand and GTIN from? =

On the Sources tab you choose where each one is kept: for brand, WooCommerce's Brands, an attribute, or a custom field; for GTIN, WooCommerce's "GTIN, UPC, EAN, or ISBN" field or a custom field. The Sources tab also has the option to warn about products without a GTIN.

= The check is waiting for WordPress to start its next step =

The status line at the top of the screen shows this when a batch has not started for more than 5 minutes. It usually means WP-Cron is switched off, or the site blocks requests to itself. The check is not lost. You can press Cancel and run `wp performant-feed check` from the command line instead.

= Does it slow my store down? =

Not while you shop. The plugin adds nothing to shop, cart or checkout pages, and it never reads orders. A check starts only when you press Check now, run the WP-CLI command, or when a scheduled check you have turned on comes due. It then works through the products in small batches in the background, through WP-Cron or Action Scheduler. Those systems can start a batch on any request to the site, so a batch may run during a visit to a shop page, as it does for any plugin that uses them.

= For developers: can I leave products out, or change who can see the results? =

Yes. The filter `perffeed_skip_product( bool $skip, WC_Product $product )` returns true to leave a product out of the check. The capability that can see the results defaults to `manage_woocommerce`; change it with the filter `perffeed_capability`.

= For developers: can I change the values that are checked? =

Yes. The filter `perffeed_item_values( array $values, WC_Product $item )` receives the values read for one product or variation (`title`, `description`, `image`, `price`, `brand`, `gtin`, only those read for that kind of item). Return the array with your changes. Keys that were not read for that item, such as `brand` when the brand source is off, are ignored if you add them, and what you return is cleaned the same way as stored values.

= For developers: can I react to each checked item, or change the row limit? =

Yes. The action `perffeed_item_checked( int $item_id, array $problems )` runs after each item's result is stored; each problem has `rule`, `level` and `detail`. The filter `perffeed_max_items( int $max )` changes the most rows the plugin keeps (default 50,000).

= Why do the problems link to Google's help pages? =

Each rule links to the Google help page that describes it, so you can read Google's own wording. The links open only when you click them. The plugin makes no request to Google; see External services.

= Can it check my products automatically? =

Yes. On the Sources tab, set "Check automatically" to Daily or Weekly. It is off by default. If your site can't schedule it, run `wp performant-feed check` from the server's own scheduler.

= Can I use it from the command line? =

Yes. `wp performant-feed list` prints the problems found (`--level=error|warning`, `--rule=<rule>`, `--product=<id>`, `--search=<text>` for products whose name contains the text, `--format=table|json|csv`). `wp performant-feed check --product=<id>` checks one product and all its variations now. `wp performant-feed check` with no option runs a whole check in the shell, with a progress bar; it exits 1 if it could not start, was cancelled, stopped, or a product could not be checked. An unknown option value or a product that can't be checked exits with code 2.

= How do I ask for help? =

Copy the Copy diagnostics block from WooCommerce → Product Feed Diagnostics (it is at the foot of any tab), or from Tools → Site Health → Info, and paste it into your support request. It holds no product names, keys or values.

= How do I remove the plugin from a large network? =

Run `wp performant-feed cleanup --network`, then delete the plugin. It removes the plugin's data from every site, 100 sites at a time. Sites with Keep data on keep their data. Without it, deleting the plugin does the same walk itself, which can be too slow on a very large network.

= How do I roll back to an earlier version, or remove the plugin's data? =

See docs/ROLLBACK.md in the plugin's repository. It lists what the plugin stores, what deactivating stops, and what deleting it removes.

== Changelog ==

= 0.1.0 =
* First release. Checks every published product and variation against 15 of Google's product data rules (title, description, image, price, brand and GTIN) and shows each problem with its fix, on the plugin's screen and on the product's edit screen.
* Saving a product checks it again at once. Trashing, deleting or unpublishing a product removes its results at once.
* Problems tab: each product or variation with a problem, with Errors, Warnings and All views, filters by rule and by product, search by product name or ID, and paging.
* Rules tab: every rule with its count, and what the check cannot see. Sources tab: where brand and GTIN are read from.
* Check now, and Cancel while it runs.
* Check automatically, daily or weekly, from the Sources tab. It is off by default. Deactivating the plugin stops the next scheduled check and keeps the setting.
* Copy diagnostics at the foot of the screen and in Site Health → Info, for support requests.
* WP-CLI: `wp performant-feed list` (with `--search=<text>`), `wp performant-feed check` (a whole run in the shell, or `--product=<id>` for one product) and `wp performant-feed cleanup --network`.
