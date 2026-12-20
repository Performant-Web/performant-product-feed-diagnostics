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

== Frequently Asked Questions ==

= For developers: can I change the values that are checked? =

Yes. The filter `perffeed_item_values( array $values, WC_Product $item )` receives the values read for one product or variation (`title`, `description`, `image`, `price`, `brand`, `gtin`, only those read for that kind of item). Return the array with your changes. Keys that were not read for that item, such as `brand` when the brand source is off, are ignored if you add them, and what you return is cleaned the same way as stored values.

== Changelog ==

= 0.1.0 =
* In development.
