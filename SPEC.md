# SPEC: Performant Product Feed Diagnostics

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-product-feed-diagnostics` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`); WooCommerce 9.6, the first version with both fields the check reads by default: the GTIN field (added in 9.2) and Brands switched on for every store (9.6) |
| Research | factory `research/performant-product-feed-diagnostics.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perffeed_` (options, hooks, tables); REST `performant-feed/v1`; namespace `Performant\ProductFeedDiagnostics`; CLI `wp performant-feed` |

## 1. One-liner

Checks every WooCommerce product against Google's product data rules and shows each problem on the product, with the fix. No account, no connection.

(148 characters.)

## 2. The problem and who has it

A store sends its products to Google through a feed plugin or a sync plugin. Google then refuses or limits some of them, and says why in Merchant Center, in Google's words, away from the product. The store owner has to work out which WooCommerce product and which field each message is about. Some of those refusals come from rules Google publishes: a missing image, an image that is too small, a price of zero, no brand, a GTIN whose check digit is wrong. Those can be found on the site itself, before Google sees the product, with no connection to anything.

This plugin does that one job. It reads each published product the way a feed starts from it, compares it with Google's published product data specification, and shows each problem on the product that has it, with the fix. It does not make or send a feed, and it does not see Google's own decisions (§7).

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner or shop manager | "Which of my products will Google refuse, and what do I change?" | A list of products with the problem, the field, and the fix; the same on the product's own edit screen |
| Whoever enters products | Fix one product and know it is fixed | Save the product; the box on its edit screen updates at once |
| Agency or developer | Audit a catalogue before a feed goes live, or after an import | One command, CSV or JSON out, nothing to connect |

## 3. Evidence: the pains we fix

From 307 one- and two-star reviews of the category's top plugins, keyword-tagged, 19% from the last 24 months (factory research, 2026-12-06), and the pages read on the dates in §16. Review and thread titles are given as their authors wrote them.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Product data arrives at Google with fields empty or wrong, and the store owner can't see which | review [A huge number of errors](https://wordpress.org/support/topic/a-huge-number-of-errors/) (Google for WooCommerce, January 2026); review [Incorrect sync](https://wordpress.org/support/topic/incorrect-sync/) (December 2025: attributes reported missing, wrong images) | Every item's values are read and each empty or unusable one is named on its product, with the place to edit it (F2, F4) |
| P2 | Variations lose their identifiers: a GTIN reaches Google for simple products and not for variations | support thread [GTIN won't push to Google Shopping for Variants](https://wordpress.org/support/topic/gtin-wont-push-to-google-shopping-for-variants/) (CTX Feed, February 2023) | Each variation is its own item, with its own price and GTIN checked (F1, F2) |
| P3 | Seeing product problems means connecting accounts and granting wide permissions first | reviews [Not connecting](https://wordpress.org/support/topic/not-connecting-16/) and [Requires Woocommerce have full control of your ads account](https://wordpress.org/support/topic/requires-woocommerce-have-full-control-of-your-ads-account/) (Google for WooCommerce, July and October 2026) | No connection of any kind: no account, no key, no HTTP request from the plugin's code, nothing sent to any host but the site itself (Must never 2) |
| P4 | Crashes and slow sites: 49% of the low-star reviews are crash or performance reports | reviews [The worst plugin I've ever used](https://wordpress.org/support/topic/the-worst-plugin-ive-ever-used-2/), [Useless](https://wordpress.org/support/topic/useless-607/) | Work happens only when the owner starts it, in time-limited batches with a cap; nothing runs on the storefront or at checkout (Must never 5 and 6, §10) |
| P5 | Paying or licensing to get basic fields: 24% of the low-star reviews are about billing or licensing | reviews [Elite License Fraud](https://wordpress.org/support/topic/elite-license-fraud/), [Annoying message](https://wordpress.org/support/topic/annoying-message-6/) | The whole check is in the one free plugin: no licence code, no notice outside its own screen (§7, STANDARDS N1) |
| P6 | Google is raising the smallest image it accepts to 500 × 500 pixels for every product, enforced from 31 January 2027; a product with a smaller image is disapproved | Google: [Image link](https://support.google.com/merchants/answer/6324350), [How to fix: Image too small](https://support.google.com/merchants/answer/6205396) | Rule `image-small` lists every product and variation image under 500 pixels on either side, from the sizes WordPress already stores (F2) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Google for WooCommerce](https://wordpress.org/plugins/google-listings-and-ads/) | 800,000+ | "5 days ago" on 2026-12-19 (version 3.13.0) | 2.7/5 (272: 97 five-star, 8 four, 17 three, 15 two, 135 one; 55% are 1–2★) | Free sync of products to Merchant Center. Its documentation describes a Product Feed screen with "Account Issues" and "Product Issues" tabs, where each product issue has a link explaining the fix and an Edit link | Shows nothing until the store is connected to WordPress.com, a Google account and Merchant Center (its common-errors page); its documentation says products missing a title, description, link or image are not synced. |
| [CTX Feed](https://wordpress.org/plugins/webappick-product-feed-for-woocommerce/) (Product Feed Manager for WooCommerce) | 90,000+ | "1 day ago" on 2026-12-19 (version 8.0.54) | 4.6/5 (841: 740, 19, 15, 16, 51; 8% are 1–2★) | Free feed files for many channels: unlimited products and feeds, six formats, attribute mapping, updates every 1, 6, 12 or 24 hours | Its page describes no check of products or feeds for errors; its troubleshooting advice is WordPress debug mode. Direct Merchant Center integration is in the paid version |
| [Product Feed PRO for WooCommerce by AdTribes](https://wordpress.org/plugins/woo-product-feed-pro/) | 80,000+ | "1 month ago" on 2026-12-19; 2026-11-13 in the API on 2026-12-06 (version 13.5.9) | 4.7/5 (1,072: 973, 20, 16, 10, 53; 6% are 1–2★) | Free feeds with unlimited products, field mapping with a live preview, refresh hourly, twice daily or daily | Its description claims no validation of products or feeds. Brand, GTIN and MPN fields on the product edit page are in the paid version |

**Our angle in one sentence:** the product problems Google publishes rules for, found on the site and shown on the product, for any store whatever plugin sends its feed, with nothing to connect.

**Parity with the closest competitor's free version.** Read from the wordpress.org pages and the plugins' documentation on the dates in §16 (pages only; no plugin was installed). The closest free plugin is Google for WooCommerce, the only one of the three whose pages describe per-product issues; the diagnostic rows of the other two follow.

| Their free version | Ours | Where |
| --- | --- | --- |
| Syncs the product feed to Merchant Center through Google's API | not doing: this plugin diagnoses; it sends nothing | Must never 4 |
| Real-time updates of prices, promotions and stock on Google | not doing | Must never 4 |
| Performance Max campaigns, ads across Google's surfaces, creative made by Google AI | not doing | Must never 4, STANDARDS N5 |
| Tagging, conversion tracking and enhanced conversions | not doing | — |
| Maps product attributes to Google's by default, and lets the owner change the mapping | v0.1 for the two values stores keep in different places: the owner chooses where brand and GTIN are read from | F3 |
| Product statuses from Google (Not synced, Active, Expiring, Pending, Disapproved) | not doing: they are Google's decisions, read from Merchant Center | §7 |
| "Account Issues" from Google | not doing | §7 |
| "Product Issues", each with a link explaining the fix and an Edit link | v0.1 for the problems the check finds itself: each with its cause, its fix, Google's rule and an Edit link. Issues Google reports: not doing | F2, F5, §7 |
| Refuses to sync a product with no title, description, link or image, with no price above zero, or with a GTIN of the wrong length | v0.1: the same conditions are rules, found for every product in one run | F2 |
| Coupons on Google; multi-country advertising | not doing | — |
| *CTX Feed:* feed files (95 templates, 6 formats), scheduled updates | not doing | Must never 4 |
| *CTX Feed:* attribute mapping to fill "missing required attribute" errors | v0.1 finds the products where the value is missing; filling it stays with the store's feed plugin | F2 |
| *CTX Feed:* variable products; batch processing for large stores | v0.1: each variation is an item; runs are batched and capped | F1 |
| *CTX Feed:* category mapping to Google's taxonomy | not doing: v0.1 has no rule that needs a category | §7 |
| *AdTribes:* product count per feed after each update | v0.1: products and items checked, per run | F5 |
| *AdTribes:* live preview of feed output | not doing | Must never 4 |
| *CTX Feed* and *AdTribes:* feed updates every 1, 6, 12 or 24 hours; hourly, twice daily or daily | **v0.2:** a check of the products on a schedule, daily or weekly, off unless the owner turns it on; it updates no feed | F8 |

**Pro candidate, not in the free plugin:** emails about results (a message when a scheduled check finds new problems). Sending email leaves the site (Must never 2 and §7), so it is built, if at all, in the private Pro repo. Nothing is built for it here.

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Product Feed Diagnostics |
| Tags (up to 5) | product feed, google shopping, merchant center, gtin, woocommerce |
| Other phrases for the readme | merchant center disapproved products woocommerce; missing gtin woocommerce; invalid gtin; image too small google shopping; limited performance due to missing identifiers; product feed variations missing |

How these were chosen: every plugin in the category is named for "product feed"; the other phrases are the factory research's seed searches and the names Google gives these problems on its own help pages (design-guidance 15). Volumes were not measured (METHOD.md, known limits). "google shopping", "merchant center" and "woocommerce" name products the plugin works with (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 2 means the plugin cannot show the issues Google itself reports, which Google for WooCommerce shows once a store is connected; §7 says so plainly. No other rule leaves the product short of the category's free norm.

1. **Say or imply what Google has decided or will decide.** No string says a product is approved, disapproved, eligible or accepted. An item with no problems reads "No problems found". Every place that shows results carries the note of F5. A test greps the plugin's own strings (the screen, the box, WP-CLI) for "approved", "eligible" and "accepted"; the readme may describe what Google does with a product, and never says the plugin reports it.
2. **Make an HTTP request from its own code, or send anything to any host other than the site itself.** The plugin's code (CORE included) never calls `wp_remote_*`, `wp_safe_remote_*`, `spawn_cron()` or any other HTTP function: not to Google, not to us, not to any other service, not to the site itself, not to fetch an image. Everything is read from the database and the local disk. The one request a check run causes is not ours: the job runner it is queued on (CORE C5: WooCommerce's Action Scheduler, or WordPress's WP-Cron) starts its own work with a loopback request to the site itself, as it does for every plugin that queues work; that is WordPress's or WooCommerce's request, to this site, and carries nothing of ours. The test (§12): the outbound-request logger records every `pre_http_request` with its address and a backtrace, and fails when any recorded request has a frame from the plugin's own files in its backtrace, or goes to a host other than the site's own (the host of `home_url()` or `site_url()`) (STANDARDS N4; QUALITY's `no-outbound.spec` treats the runner's loopback as a declared loopback).
3. **Change a product, or anything that belongs to another plugin.** The plugin writes only its own two tables, its own options and its own log. It never writes a product, a variation, their meta or their terms, and never another plugin's options, tables or files (STANDARDS N9).
4. **Make, change or send a feed.** No feed file, no feed address, no submission to any channel.
5. **Do unbounded work** (STANDARDS N8). A check run happens only in the job runner or in `wp performant-feed check`, in batches limited by count and time, and stops at the item cap. Saving a product re-checks only what was saved. The tables and the log are capped (§9).
6. **Work on the storefront, at checkout or on orders.** No hook of ours that reads or writes anything runs outside wp-admin, our REST routes, WP-CLI and the job runner's batches. On every other request only four things of ours are registered, and none of them queries the database or prints anything: the bootstrap and its requirement check (`plugins_loaded`), the WooCommerce feature declarations (`before_woocommerce_init`, §11), the REST route registration (`rest_api_init`) and the job runner's action hook (which runs only when the runner calls it). Shop, product, cart and checkout pages, as blocks and as classic templates, get +0 queries and no markup, script or style of ours. Orders are never read.
7. **Report what it could not read.** When a fact is unknown (an image with no stored dimensions, a brand whose source is unavailable), the rule that needs it raises no problem, and the Rules tab says what was left out.
8. **Add anything to wp-admin beyond its one screen and the one box on the product edit screen.** No column in the Products list, no admin notice, no dashboard widget, no admin-bar item, no count badge on the menu (STANDARDS N1, N2).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Check products against 15 rules taken from Google's product data specification: title, description, image, price, brand, GTIN | every published product and variation, up to 50,000 items a run, when the owner presses Check now |
| Each problem with its cause, its fix, where to edit it, and a link to Google's rule | yes |
| A box on the product's edit screen with that product's problems, re-checked when the product is saved there | yes |
| Sources: where brand and GTIN are read from | yes |
| Rules tab: every rule with its count, and what the check cannot see | yes |
| WP-CLI (table, JSON, CSV), Copy diagnostics, Site Health info | yes |

**In v0.2** (each is a v0.2 item; v0.1's table above does not change):

| Capability | In v0.2 |
| --- | --- |
| Search in the Problems tab, by a product's name or ID (F7) | **v0.2**, on the screen and in `wp performant-feed list --search` |
| Check automatically, daily or weekly, off by default (F8) | **v0.2**, through the job runner, never on a page load |

Both fit Must never 1 to 8: no outside request, no dependency, no new personal data, nothing stored but one setting.

The plugin does the whole job for one store: every product checked against the published rules, each problem on its product, re-checked as products are fixed. All of it is free: no account, no card, nothing sent to us or to anyone.

**Not doing (v1), and why:**
- **Reading Google's own decisions from Merchant Center.** That needs the store owner to create a Google Cloud project and a service-account key, add the service account to the Merchant Center account (Google's guide names Admin access) and register the project with a one-time call (§16). v0.1 asks for none of that and makes no outside connection (Must never 2). Google's verdict on each product is in Merchant Center, and the screen says so.
- **Making or submitting a feed.** The store's feed or sync plugin does that; this plugin works beside whichever one the store uses.
- **Fixing products for the owner** (bulk edits, automatic fixes). The plugin never changes a product (Must never 3).
- **Checking the feed file a feed plugin writes.** Never in this plugin. The files differ by plugin in format and in how products are numbered (one plugin prefixes its product IDs, §16), so the plugin checks the product data every feed starts from. What a feed plugin adds or changes on the way out is not seen; the Rules tab says so.
- **Rules that need facts WooCommerce doesn't hold:** the apparel attributes (colour, size, gender, age group), which depend on the Google product category; shipping and tax; MPN; availability dates for backorders. Not doing: each needs a mapping that the store's feed plugin owns. Revisited only if first users ask for one.
- **Restricted GTIN ranges.** Google's page lists the prefixes without saying how they apply to 8-, 12-, 13- and 14-digit numbers; v0.1 checks length and check digit. Planned for a later free version (v0.3, banked): once the lead has read Google's GTIN page and written the rule into §16. Until then it stays out (§15, question 6).
- **Judging what an image shows** (watermarks, promotional text, placeholders, animation). v0.1 checks only what WordPress stores about the file: format, pixel size, file size.
- **Other channels' rules** (Meta, TikTok, Pinterest): each has its own specification.
- **Search in the Problems tab:** v0.2 (F7). The tab's filters and the box on the product cover v0.1.
- **A column or filter in the Products list:** stays out (Must never 8). The search in the Problems tab (F7) and the box on the product cover the need.
- **Emails about results** (a message when a scheduled check finds new problems): not in the free plugin. Pro candidate: sending email leaves the site, so it is built in the Pro repo if at all, never here (AGENTS.md, Free and Pro).
- **Scheduled checks:** v0.2 (F8), off unless the owner turns it on. A check still never runs on a page load.

**What v0.2 takes from the list above:** "Search in the Problems tab" (F7), and "Scheduled checks" (F8, without emails: a message about a result would leave the site's own screens, so it is not in this version). The Products-list column and filter stay out (Must never 8); the rest of the list stays out for the reasons given in it.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\ProductFeedDiagnostics`, under `src/`), its empty and error states, and what it leaves out. Capability for the screen, every REST route and WP-CLI: `manage_woocommerce` (filter `perffeed_capability`). The box and the "Check this product" link need `edit_post` on that product. v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the two tables, the feed lab (§12), F2's `Values`, `ImageFacts`, `Gtin`, `Rules` and `Checker` with their unit tests, and the reading side of `Sources` (reading each kind of source and saying when one is unavailable, with the defaults stored directly in tests). Milestone 2: F1 (the check run), the Problems and Rules tabs and the status header of F5, the REST routes. Milestone 3: the rest of F3 (the Sources tab and `POST /settings`) and F4 (the box and the re-check on save). Milestone 4: F6 (WP-CLI, Copy diagnostics), the multisite suite, the large fixture. Open question 2 touches milestone 1; open question 1 touches milestone 3; open question 3 touches no milestone.

**Words used below.** *A product* is a WooCommerce product (post type `product`) whose status is `publish`, that has no password, and for which the filter `perffeed_skip_product` returns false. *An item* is one row of the items table: a `simple` item, a `variable` item or a `variation` item (F1). *A problem* is one rule that an item fails: one row of the problems table. *A check run* is a Check now or `wp performant-feed check` without `--product`; re-checking one product is not a run. *The box* is the "Product feed check" box on a product's edit screen (F4). *A source* is the place a brand or a GTIN is read from (F3). *The status header* is the coloured line above the tabs (F5).

**F1 Items and the check run.** Code: `Catalogue` (which products and variations are items), `Items` (the two tables), `Jobs\CheckJob`.

What a product gives:

| The product's class | Items |
| --- | --- |
| is or extends `WC_Product_Variable` | one `variable` item for the product itself, and one `variation` item for each of its variations whose status is `publish` (an enabled variation) |
| is or extends `WC_Product_Grouped` | none: the products it groups are products of their own |
| anything else (simple, external, and types other plugins add) | one `simple` item |

An item's `item_id` is the product's or the variation's post ID; its `product_id` is the product it is shown on (itself, or the variation's parent).

**What F1 relies on from CORE C5** (if the C5 the repo receives lacks one of these, adding it is milestone 2 work): (G1) a per-job **lock**: taking it is atomic (of two processes trying at once, exactly one gets it), any process can see whether it is held, it frees itself when its lifetime runs out (here 120 seconds), and its holder can renew it; (G2) a **queue**: a batch is queued with arguments, C5 can say whether a batch with given arguments is *pending* (queued and not started: an Action Scheduler action in status `pending`, or a WP-Cron event), and can remove a pending batch. C5's own progress state and its cancel are not used: the run below is the progress, and Cancel is ours.

**The run.** A running check is the option `perffeed_run` (autoload off; absent when no run is in progress). Its fields: `id` (random, made at the start), `started` (UTC `DATETIME`, the same form as `checked`), `total`, `done`, `items`, `after`, `resume`, `current`, `failed`, `swept`, `revived`, `beat`, `phase`, `stopped`, `message`, `seq`; each is defined where it is first used below. Four rules make it safe for several processes:
- **Direct reads.** Every read of `perffeed_run` is a direct `SELECT option_value` on the options table, never `get_option()`, so no object cache or `notoptions` entry can hide what another process wrote. That exact string is what the next conditional write compares against.
- **Only the lock holder writes it.** A batch, the WP-CLI command, Check now and the dead-run test write `perffeed_run` only while holding the lock. The one exception is Cancel (and deactivation), which deletes it without the lock.
- **Conditional writes.** The lock holder writes with one `UPDATE … WHERE option_name = 'perffeed_run' AND option_value = <the string it last read or wrote>` (never `update_option`, which would re-create a deleted option). Every write raises `seq` by one, so a write always changes the row (MySQL reports 0 rows for an update that writes an identical value, and `seq` makes that impossible). So when no row changes, the run is gone (Cancel or deactivation deleted it): the writer stops, writes nothing more, queues nothing and releases the lock.
- **Who ends a run** deletes `perffeed_run` (the lock holder with a conditional `DELETE`, Cancel with a plain one). Only the process whose `DELETE` removed the row writes `perffeed_last_run` (the finish time, `started`, `done`, `total`, `items`, `stopped`, `message` (empty unless `stopped` is `error`), the failed count and IDs) and the run's one summary entry in the event log (counts only). So exactly one ending is recorded per run.

A check run, in order:

1. **Start.** Check now (`POST /check`) first runs the dead-run test (step 8). If a run still exists, or the lock can't be taken, it answers 409 `perffeed_busy`. Otherwise, holding the lock, it reads the run again; if one exists (another request created it in between), it releases the lock and answers 409. It counts `total` with one query (posts of type `product`, status `publish`, empty password) and reads the highest such ID in the same query; creates `perffeed_run` with an `INSERT` that fails when the row exists (then it answers 409), with a new `id`, `started` = now, `after` = that highest ID + 1, `done` = `items` = `swept` = `seq` = 0, `failed` empty, `revived` = −1, `beat` = now and `phase` = `walk`; queues the first batch with the run's `id` as its only argument; releases the lock; answers 202. As a store can publish products during a run, the screen shows `done` as at most `total`.
2. **A batch** first takes the lock. If it can't (another batch, the CLI or the dead-run test holds it), it ends; before ending it queues itself again 30 seconds later, but only when the run still exists with its `id` and no batch for that `id` is pending. Holding the lock, it reads the run; if the run is gone or its `id` is not the batch's argument, it releases the lock and ends. It removes any other pending batch for its `id` (G2), so a run never has two chains of batches. It writes `beat` = now, then works in `phase` `walk` (steps 3 to 5) or `sweep` (step 6).
3. **Each product's turn.** The batch takes products in this order: the `resume` product if there is one; then, only after that product's turn has ended (so `after` is already its ID), the next IDs, highest first, from one prepared query (post type `product`, status `publish`, empty password, ID below `after`, 50 at most). For each product:
   1. **Mark.** Before anything else is done with the product (before it is even loaded), the run is written with `current` = its ID. `current` means *this product's turn has started and not ended*; it is cleared only by the turn's normal end (3.6), by the cap (3.4) or by the batch's limits (step 4), each in the same write that records why.
   2. **Test.** The product is loaded and tested again against the definition of *a product* (§8 Words; `perffeed_skip_product` runs here). If it fails, it is *dropped*: its rows (every row with that `product_id`) and their problems are deleted, and its turn ends (3.6).
   3. **Kind.** A grouped product gives no item: every row with its `product_id` is deleted (it may have been a variable product earlier in this run) and its turn ends (3.6). For the `resume` product: if it is still variable (its class is or extends `WC_Product_Variable`), the check goes on from its variations after `resume`'s last variation; if it is no longer variable, its `variation` rows are deleted, `resume` is cleared, and it is checked from the start like any other product.
   4. **Cap.** Except when resuming: if `items` plus the product's items would be more than 50,000 (filter `perffeed_max_items`), the run moves to `phase` `sweep` with `stopped` = `cap`, `current` is cleared, the product is not checked, and the batch goes on to step 6 if it has time left. Because IDs are walked highest first, the newest products are the ones checked.
   5. **Check.** Its items are built, their values read and the rules applied (F2), and each item is written in turn: its row with `checked` = now, its old problems deleted and its new ones inserted; `perffeed_item_checked` fires once per item; `items` (item rows written in this run) goes up by one. It is never lowered: the rows of a product dropped later in the run still count, so `perffeed_last_run.items` can be more than the rows left; the cap test uses it as it is. Items go in this order: the product's own item, then its enabled variations in ascending ID order (their IDs read with one query; never `get_children()`'s order, which follows the owner's sorting). A product that is not variable also has every `variation` row with its `product_id` deleted.
   6. **End of the turn.** One write: `current` and `resume` cleared, `done` + 1, `after` = the product's ID. This happens on every normal end: checked, dropped, grouped, or failed (step 7).
4. **The batch's limits:** 50 products, 200 items or 20 seconds, whichever comes first. They are tested after each item and at the end of each turn (a turn that wrote no item, such as a grouped, dropped or failed product, counts too); when an item is its product's last, the turn ends (3.6) before the test. The `resume` product's turn counts as one of the 50. When the limit is reached inside a variable product, one write sets `resume` = {the product, the last variation written, or 0 if only its own item was written} and clears `current`. Then the batch queues its successor (argument: the run's `id`), and releases the lock, in that order, so a run between batches always has a pending batch. When the ID query returned fewer than 50 IDs and all of them have ended their turns, and there is no `resume`, the walk is over: `phase` = `sweep`, `stopped` = `none`, and the batch goes on to step 6 if it has time left.
5. **Writes that fail.** A `false` from a write to our tables or to `perffeed_run` (a database error, not a conditional write that changed no row) ends the run with `stopped` = `error` and `message` = the database's message (the ending rule above). The rows written so far stay.
6. **The sweep.** Item rows whose `checked` is earlier than `started`, and their problems, are deleted in chunks: read up to 1,000 such item IDs, delete their problems, delete those items (3 queries a chunk), within the batch's 20 seconds. Before each chunk the batch makes its conditional write of the run, adding the previous chunk's rows to `swept`; when that write changes no row (Cancel), it stops and deletes nothing more. A batch that runs out of time queues its successor, which goes on with the sweep. These are the rows of products that were unpublished or deleted, not reached because of the cap, or that failed or were dropped. When none are left, the run ends with its `stopped` value (the ending rule).
7. **A product that throws** anything during its turn (3.2 to 3.5) is that product's error: the error and the product's ID go to the event log as one entry, the ID is added to `failed` (the first 20 IDs are kept, and the count), its turn ends (3.6), and the batch goes on. The rows it wrote in this run stay; its older rows go in the sweep.
8. **The dead-run test.** It runs on each load of our screen, on `GET /status` (polled by the screen during a run), on `POST /check`, and when `wp performant-feed check` starts. If `perffeed_run` exists and C5 has no pending batch for its `id`, the test tries to take the lock; if it can't, it does nothing (a batch or the CLI is working, or a dead process's lock has not run out its 120 seconds). Holding the lock, it reads the run again and checks again that nothing is pending; then the run is *dead*, and one rule applies:
   - **`current` is set:** the process died during that product's turn. The ID is added to `failed`, the event log gets one entry "The check stopped while reading this product" with the ID, and the turn ends (3.6). Then the run is resumed (below). So a product that kills the process is tried once per run, wherever in its turn the process died.
   - **`current` is empty and the run's *progress* (`done` + `items` + `swept`) differs from `revived`:** the process died between products, between batches or in the sweep. `revived` = the progress, and the run is resumed.
   - **`current` is empty and the progress equals `revived`:** the run was already resumed at this point and died again without ending a turn, writing an item or sweeping a row. (Progress, not `seq`, is compared: a batch that dies right after its start write raises `seq` without doing any work.) It ends with `stopped` = `error` and `message` = "The check stopped unexpectedly." (the ending rule).
   
   *Resumed* means: `beat` = now, a batch is queued with the run's `id`, and the lock is released. When the caller is `wp performant-feed check`, the command instead keeps the lock, queues nothing, and drives the run itself (F6).
9. **Cancel** (`POST /check/cancel`) deletes `perffeed_run` and, if that removed a row, writes `perffeed_last_run` with `stopped` = `cancelled` and the summary entry, and removes the run's pending batch (if any is left, it ends at once when it runs: step 2). It answers 200 even when no run exists. A batch or the CLI in the middle of a product writes nothing to the run until that product's turn ends (3.6) or the batch's limits are reached (step 4), so it finishes the product's items (or stops at its limits) and then stops at that write, which changes no row. Rows already written stay, and older rows are not deleted beyond a sweep chunk already under way (step 6). Check now answers 409 until that batch has released the lock. Deactivation does the same as Cancel (§14).
10. **A run that waits.** When a batch is pending and `beat` is more than 5 minutes old (WP-Cron is switched off, or the site blocks its own loopback requests), the run is not dead; the status header says so (F5) until a batch starts. The owner can Cancel it and run `wp performant-feed check` instead.

The figures "<done> of <total> products" and "<P> products checked" count every product whose turn ended, grouped products, products skipped by `perffeed_skip_product` and dropped products included.

Outside a run, three hooks keep the tables honest without checking anything: when a product or a variation is trashed, deleted, or leaves `publish`, its item rows and their problems are deleted (for a product, every row with that `product_id`). The hooks only collect those IDs in memory; one callback at the end of the request (`shutdown`) deletes them all with at most 2 queries (one per table), however many variations WooCommerce trashed or deleted with their product. These hooks are registered only in wp-admin and WP-CLI, and do nothing when this site's tables don't exist or the network's data was removed (§11, §14); a change made any other way is picked up by the next run. One run at a time; no recurring job exists, so an idle site does nothing.

Out of scope: draft, private and password-protected products; disabled variations; grouped products as items; checking on a schedule.

- [ ] Given 6 simple products, 1 variable product with 3 enabled variations and 1 disabled one, 1 grouped product, 1 draft product and 1 password-protected product, when Check now finishes, then the items table has exactly 10 rows (6 `simple`, 1 `variable`, 3 `variation`), none for the grouped, draft or password-protected product or the disabled variation, and `perffeed_last_run` says 8 products of 8 (`total` 8: the grouped product is counted and ends its turn with no item).
- [ ] Given 8 simple products and `perffeed_max_items` filtered to 5, when the run finishes, then exactly 5 rows exist, for the 5 products with the highest IDs, `stopped` is `cap`, `done` is 5, and the status header is amber: "5 of 8 products were checked: the check stops at 5 items", with the fix.
- [ ] Given a variable product P with 450 enabled variations V1 to V450 (ascending IDs) and nothing else, and the job's time limit raised for the test (given to C5 when the job is registered) so that only the item limit applies, when the run finishes, then it took exactly 3 walk batches, with these values at each batch end: batch 1 wrote P's own item and V1–V199 (`items` 200, `resume` {P, V199}, `current` empty, `done` 0); batch 2 wrote V200–V399 (`items` 400, `resume` {P, V399}, `current` empty, `done` 0); batch 3 wrote V400–V450, and at the end of its walk, before its sweep, the run holds `items` 451, `resume` empty, `done` 1, `after` P, `phase` `sweep`; its sweep finds nothing and the run ends in batch 3 with `perffeed_last_run` `items` 451, `done` 1, `stopped` `none`. 451 rows exist, `perffeed_item_checked` fired exactly once for each, and `failed` is empty.
- [ ] Given a finished run, when a simple product, and then a variable product with 450 enabled variations, is moved to the trash in wp-admin, then each one's rows and problems are gone at the end of that request, with at most 2 queries of ours in each request.
- [ ] Given a finished run, when a product is set to draft through the REST API and Check now runs again, then no row for it remains.
- [ ] Given a run in progress, when Check now is pressed again, then the answer is 409 `perffeed_busy` and no second run starts. Given two Check now requests at the same moment with no run, then exactly one answers 202 (the one that took the lock) and the other 409.
- [ ] Given a running batch inside a product, when Cancel is pressed, then `perffeed_last_run.stopped` is `cancelled` at once, the batch finishes that product's items (or stops at its limits), then stops at its next write of the run (which changes no row) and queues nothing, and the status header is amber: "The last check did not finish (<done> of <total> products). Check now to run it again." Check now answers 409 until the batch has released the lock, then starts a new run whose rows and fields the old batch never writes. This holds when Cancel runs in another PHP process, with the batch's object cache holding the old value.
- [ ] Given the lab makes one product's check throw, when the run finishes, then every other product has its rows, the event log has exactly one entry with that product's ID (the run's summary entry carries counts only), and the status header is amber: "1 product could not be checked: #<id>".
- [ ] Given 5 simple products P5 > P4 > P3 > P2 > P1 and a dev-only lab filter on `perffeed_skip_product` (the first code that runs in a product's turn) that ends the PHP process for P3, when batch 1 dies there, then the run holds `current` P3, `done` 2, `after` P4, and nothing is pending. When the lock has run out and our screen is loaded, then P3 is in `failed`, the event log has one entry "The check stopped while reading this product" with its ID, `done` is 3, `after` is P3, `current` is empty, and one batch is pending; that batch checks P2 and P1, and the run ends with 4 products' rows and the header "1 product could not be checked: #<P3>". The same holds on Action Scheduler and on WP-Cron. A second Check now repeats this: the process dies once per run, not more.
- [ ] Given a run with `current` empty, its progress (`done` + `items` + `swept`) different from `revived`, nothing pending and the lock free (the process died between two products), when our screen is loaded, then `revived` equals the progress, a batch is pending and the run goes on. Given the same with `revived` equal to the progress, then `perffeed_last_run.stopped` is `error`, the header is amber with "The check stopped unexpectedly.", and Check now starts a new run.
- [ ] Given a dead run, when two `GET /status` requests run the dead-run test at the same moment, then exactly one of them acts (the one that took the lock): the product in `current` is in `failed` once and one batch is pending.
- [ ] Given a batch that the runner has started but that has not yet taken the lock, when the dead-run test runs in that moment and queues a batch, then whichever of the two takes the lock removes or outlives the other (F1 step 2): afterwards exactly one batch of the run is pending or running, and the run ends with the same rows as without the race.
- [ ] Given a run whose batch is pending and `beat` 6 minutes old, when our screen is loaded, then the run is still in progress, nothing is ended, and the status header shows the waiting line of F5.
- [ ] Given a run in progress, when the plugin is deactivated, then `perffeed_run` is gone, `perffeed_last_run.stopped` is `cancelled`, and a batch still pending does nothing (while the plugin is inactive its hook is not registered; once active again, the batch finds no run with its `id` and ends).
- [ ] Given P with 450 enabled variations and batch 1 ended with `resume` {P, V199}, when P is set to draft before batch 2, then batch 2 drops P (all rows with its `product_id` deleted, `done` 1, `resume` empty), and after the run no row with its `product_id` remains. When P is instead changed to a simple product, then batch 2 deletes its `variation` rows and checks it from the start, and after the run it has exactly one row (`simple`).
- [ ] Given a finished walk that left 2,500 stale item rows, when the sweep runs, then it deletes them in 3 chunks (1,000, 1,000 and 500 items, with their problems), and the run ends after the last one.
- [ ] Given no run has finished, then the screen shows the empty state: "Nothing checked yet. Check now reads every published product in this store and compares it with Google's product data rules. Nothing leaves this site." with the button.

**F2 Values and rules.** Code: `Values` (an item's values), `ImageFacts` (what WordPress stores about an image), `Gtin` (clean and verify a GTIN), `Rules` (the table below, with each rule's texts and links), `Checker` (values in, problems out).

The values, read through WooCommerce's own product objects (never from the database directly). Every getter is called in `'edit'` context (`get_name( 'edit' )`, `get_meta( $key, true, 'edit' )` and so on), so the stored value is read and no filter of a pricing, currency or translation plugin changes it; a variation's value is read on the variation itself and never falls back to its parent's.

| Value | Read for | From |
| --- | --- | --- |
| `title` | `simple`, `variable` | the product's name (`get_name( 'edit' )`), cleaned |
| `description` | `simple`, `variable` | the description (`get_description( 'edit' )`); when that is empty after cleaning, the short description (`get_short_description( 'edit' )`). Before cleaning, shortcodes are removed (`strip_shortcodes`) and tags removed (`wp_strip_all_tags`) |
| `image` | `simple`, `variable`; a `variation` only when it has an image of its own | the image ID (`get_image_id( 'edit' )`), then `ImageFacts`. For a variation, `'edit'` context returns only its own image, so the parent's image is not checked a second time; a variation whose image ID points to an attachment that no longer exists has no image of its own |
| `price` | `simple`, `variation` | the regular price (`get_regular_price( 'edit' )`) |
| `brand` | `simple`, `variable` | the brand source (F3), cleaned |
| `gtin` | `simple`, `variation` | the GTIN source (F3), on the item itself: for a variation, its own field or custom field; the parent's GTIN is never used, so a variation with an empty GTIN is `gtin-missing` even when its parent has one |

**Cleaning** (title, description, brand): HTML entities decoded (`html_entity_decode` with `ENT_QUOTES` and UTF-8, so `&amp;` counts as one character), every run of whitespace, non-breaking spaces included, made one space, then trimmed. *Empty* means empty after cleaning. A *length* is the number of characters after cleaning, counted with `mb_strlen( $text, 'UTF-8' )`. The GTIN is cleaned by `Gtin` (spaces and dashes removed), and is empty when nothing is left: a GTIN of `-` is empty.

So each fact is checked once, where it is edited: what variations share (title, description, brand, the main image) on the `variable` item, and what each variation has of its own (price, GTIN, its own image) on the `variation` item.

`ImageFacts` gives, for an image ID: whether the attachment exists; its MIME type (`get_post_mime_type`); `width` and `height` from the attachment's stored metadata, or unknown; and `bytes`, from the metadata's `filesize`, otherwise the size of the file on the local disk when it is there, otherwise unknown. The image's address is never requested.

`Gtin` removes spaces and dashes, then tests in this order: every character is a digit; the length is 8, 12, 13 or 14; the last digit is the GS1 check digit of the others (from the right, the digits before the check digit are weighted 3, 1, 3, 1 …; the check digit brings the total to a multiple of 10).

After the values are read, the filter `perffeed_item_values( array $values, WC_Product $item )` may replace them, for a store that keeps a value somewhere else. Its keys are `title`, `description`, `image`, `price`, `brand`, `gtin`, all strings except `image`. `image` is an array of `id`, `mime`, `width`, `height`, `bytes` (unknown facts are null) when the item has an image ID whose attachment exists, and null when it has no image ID or the attachment no longer exists (rule 6). A key is absent, and ignored if a filter adds it, when it is not read for that kind of item (a variation without an image of its own has no `image` key), or when its group is not checked (the brand or GTIN source is `none` or unavailable, F3): a filter cannot switch a group back on. Values a filter returns get the same treatment as stored ones before the rules see them: a `description` has its shortcodes and tags removed and is then cleaned; `title` and `brand` are cleaned; `gtin` is cleaned by `Gtin`.

**The rules.** The rules are in six groups. Within a group the first matching line, top to bottom, is the item's problem for that group, so an item has at most one problem per group: at most 6 for a `simple` item, 4 for a `variable` item, 3 for a `variation` item. An *error* is a value Google's specification requires that is absent or unusable, or a condition Google's pages say gets a product refused. A *warning* is a published limit or recommendation.

| # | Group | `rule` | Level | Shown as | When | `detail` | Fix shown (short form) |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | title | `title-missing` | error | No title | the name is empty | — | Give the product a name |
| 2 | title | `title-long` | warning | Title longer than 150 characters | the name has more than 150 characters | the length | Shorten the name; Google's limit for a title is 150 characters |
| 3 | title | `title-caps` | warning | Title in capital letters | the name has at least 8 letters that have a case (Unicode `\p{Lu}`, `\p{Ll}` or `\p{Lt}`) and none of them is lower-case (`\p{Ll}`); letters of writing systems without capitals are not counted, so "蓝色衬衫 ABCD" (4 cased letters) does not match | — | Write the name in ordinary case |
| 4 | description | `description-missing` | error | No description | the cleaned description and the cleaned short description are both empty | — | Write a product description or a short description |
| 5 | description | `description-long` | warning | Description longer than 5,000 characters | the cleaned text has more than 5,000 characters | the length | Google's limit is 5,000 characters; put what matters first |
| 6 | image | `image-missing` | error | No product image | `image` is null: no image ID, or the attachment no longer exists (never raised on a `variation`, which has no `image` key unless it has an image of its own) | — | Set a product image |
| 7 | image | `image-format` | error | Image format Google doesn't accept | the MIME type is known (not null or empty) and is not `image/jpeg`, `image/webp`, `image/png`, `image/gif`, `image/bmp` or `image/tiff` | the MIME type | Upload the image as JPEG, WebP, PNG, GIF, BMP or TIFF |
| 8 | image | `image-small` | error | Image smaller than 500 × 500 pixels | width and height are both known and either is under 500 | width × height, as `430 × 380` | Upload an image at least 500 pixels wide and 500 high; Google enforces this for every product from 31 January 2027 |
| 9 | image | `image-large` | error | Image too large for Google | width and height are known and width × height is more than 64,000,000; or `bytes` is known and more than 16,777,216 | when the pixel limit is exceeded, megapixels as `72 megapixels` (pixels ÷ 1,000,000, rounded), whether or not the byte limit is also exceeded; otherwise megabytes as `18.2 MB` (bytes ÷ 1,048,576, one decimal) | Upload a smaller file: at most 64 megapixels and 16 MB |
| 10 | price | `price-missing` | error | No price | the regular price is empty (`empty`) or is not above zero (`zero`) | `empty` or `zero` | Enter a regular price above zero: Product data → General, or the variation's settings |
| 11 | brand | `brand-missing` | error | No brand | the brand is empty | — | By source: choose a brand in the Brands box; add the chosen attribute; fill the chosen custom field. And: "If your feed sets the brand another way, change the source on the Sources tab" |
| 12 | brand | `brand-placeholder` | error | Brand is a placeholder | the brand, ignoring letter case and outer spaces, is `n/a`, `generic` or `no brand` | the value | Use the brand name shoppers know |
| 13 | brand | `brand-long` | warning | Brand longer than 70 characters | more than 70 characters | the length | Shorten it; Google's limit is 70 characters |
| 14 | gtin | `gtin-invalid` | error | GTIN is not valid | the GTIN is not empty after cleaning and fails the `Gtin` tests | the first test failed: `format`, `length` or `check-digit` | Copy the number under the barcode again: Product data → Inventory → "GTIN, UPC, EAN, or ISBN" (for a variation, in its settings). A 10-digit ISBN must be converted to 13 digits. If the product has no manufacturer's barcode, leave the field empty |
| 15 | gtin | `gtin-missing` | warning | No GTIN | the GTIN is empty after cleaning and "Warn about products without a GTIN" is on (F3) | — | Enter the manufacturer's barcode number if the product has one. If it has none (your own brand, handmade, made to order), leave it empty; the warning can be switched off on the Sources tab |

The price rule compares the stored regular price with zero and nothing else: no tax is added or removed, nothing is rounded, and no currency is read. `detail` is cut to 190 characters. Each rule also carries a link to Google's page for it (the product data specification; the image page for rules 6 to 9; the GTIN page for rules 14 and 15) and a "Learn more" link from the single map `Rules::GUIDES` (a rule with no guide yet shows no link; a test asserts every address in the map is on `performantweb.com`). The final cause and fix copy is written with the rules issue; the tests assert each rule's slug, level and detail, and that every rule has a non-empty label and fix.

Out of scope: every rule listed under "Not doing" in §7.

- [ ] Given lab items for each line of the table, when they are checked, then each has exactly that `rule`, level and `detail`, and no other problem.
- [ ] Given these GTINs, then: `4006381333931`, `036000291452`, `73513537`, `10614141000415` and `4006-3813 33931` raise nothing; `4006381333932` is `gtin-invalid` with `check-digit`; `40063813339` and `0306406152` are `gtin-invalid` with `length`; `ABC123` is `gtin-invalid` with `format`.
- [ ] Given images of 500 × 500, 499 × 800, and 8,000 × 8,000 pixels, then only the second has a problem: `image-small`, detail `499 × 800`. Given stored dimensions of 9,000 × 8,000, then `image-large`, detail `72 megapixels`. Given an AVIF image of 300 × 300, then `image-format` with detail `image/avif` and no `image-small` (the first matching line). Given an attachment of 300 × 300 whose MIME type is empty, then `image-small` and no `image-format`.
- [ ] Given an image whose metadata has no width or height, then neither `image-small` nor `image-large` is raised for its pixels, and the outbound-request logger records no request from the plugin's code (Must never 2 and 7).
- [ ] Given names of exactly 150 and 151 characters, then only the second is `title-long`, detail `151`. Given the names "BLUE COTTON SHIRT", "USB-C" and "蓝色棉质衬衫男士长袖", then only the first is `title-caps`.
- [ ] Given regular prices of "" , "0" and "0.01", then the first is `price-missing` with `empty`, the second `price-missing` with `zero`, the third has no problem.
- [ ] Given a product whose description holds only a shortcode and an empty paragraph, and whose short description is "Soft cotton.", then it has no description problem; with the short description emptied, `description-missing`.
- [ ] Given a variable product with no name problem and three variations, one without a price, one with the GTIN `4006381333932`, one with an image of 300 × 300 of its own, then the `variable` item has no problem and the three `variation` items have `price-missing`, `gtin-invalid` and `image-small`.
- [ ] Given a `simple` item with an empty name, no description, no image, no price, no brand and no GTIN, then it has exactly 6 problems: 5 errors and 1 warning (`gtin-missing`).
- [ ] Given a filter on `perffeed_item_values` that sets `brand` to "Acme" for one product, then that product has no brand problem. Given `brand_source` `none` and the same filter, then no brand rule is applied to any item.
- [ ] Given a variable product whose own GTIN is `4006381333931` and a variation whose GTIN field is empty, then that variation is `gtin-missing` (the parent's GTIN is not used). Given a GTIN of `-`, then `gtin-missing`, not `gtin-invalid`.
- [ ] Given a name stored as 147 characters plus `&amp;` (so 148 characters once decoded), then no `title-long`. Given a name of "BLUE COTTON SHIRT" with a non-breaking space in place of each space, then `title-caps`. Given a regular price filtered to 0 by a currency plugin in `'view'` context and stored as 12, then no `price-missing`.
- [ ] Given stored dimensions of 9,000 × 8,000 and a `filesize` of 19,084,083 bytes, then `image-large` with detail `72 megapixels`; given 4,000 × 3,000 and the same file size, then `image-large` with detail `18.2 MB`.
- [ ] Given a variation whose own image ID points to an attachment that has been deleted, then the variation has no image problem, and the `variable` item's image is checked as usual.

**F3 Sources.** Code: `Sources`, the Sources tab of `Admin\Screen`, `Rest` (`POST /settings`). Stores keep brand and GTIN in different places, so the owner says where to read them. Three controls, stored in the option `perffeed_settings`:

| Setting | Values | Default | Reads |
| --- | --- | --- | --- |
| `brand_source` | `brands` | yes | the names of the product's terms in WooCommerce's Brands taxonomy (`product_brand`); with several, the first by name |
| | `attribute:<taxonomy>` | | the product's terms in one global product attribute, chosen from a list of the store's global attributes (for example `attribute:pa_brand`); the first by name |
| | `meta:<key>` | | a custom field of the product, by key (`get_meta`), trimmed |
| | `none` | | nothing: the brand group is not checked ("My feed sets the brand another way, or my products have no brand") |
| `gtin_source` | `core` | yes | WooCommerce's own field "GTIN, UPC, EAN, or ISBN" (`get_global_unique_id()`), on the product or the variation |
| | `meta:<key>` | | a custom field of the product or of the variation itself, by key |
| | `none` | | nothing: the GTIN group is not checked |
| `warn_missing_gtin` | on, off | on | whether rule 15 is applied |

A key is 1 to 64 characters of letters, digits, `_` and `-`. For a `variable` item the brand is read from the parent product, never from a variation.

A source is *unavailable* when it is `brands` and the taxonomy `product_brand` does not exist (Brands are switched off in the store), or `attribute:<taxonomy>` and that attribute no longer exists. Its group is then not checked (Must never 7), and the status header says so (F5).

While a check run is in progress the three controls can't be changed, so one run never mixes two sets of sources: the Sources tab shows them disabled with the line "The sources can't be changed while a check runs.", and `POST /settings` answers 409 `perffeed_busy` and stores nothing when it would change any of them (a request that resends their stored values unchanged, with `keep_data`, is saved). Saving a changed `brand_source`, `gtin_source` or `warn_missing_gtin`, stores the time in `perffeed_settings` as `sources_changed`; `keep_data` never sets it. The "sources changed" line shows while `sources_changed` is later than the `started` time of the last finished run (`perffeed_last_run`), so a run that starts after the change clears it without any write, and a change made before any run shows nothing. Nothing is deleted or re-checked: the results stay as they were until the next run, and the status header says they are from before the change. A product re-checked on its own (F4) uses the new sources at once.

Out of scope: reading another plugin's own product fields by name (a custom-field key or the filter covers it); a source per product category; a source for any other value.

- [ ] Given the defaults and a product with the brand term "Acme" and the GTIN `4006381333931` in WooCommerce's field, then it has no brand or GTIN problem.
- [ ] Given `brand_source` set to `attribute:pa_brand`, a product with that attribute set to "Acme" and one without it, then only the second is `brand-missing`, and its fix names the attribute.
- [ ] Given `gtin_source` set to `meta:_my_gtin`, and a variation whose custom field `_my_gtin` is `4006381333932`, then that variation is `gtin-invalid` with `check-digit`.
- [ ] Given `brand_source` `none`, then no item has a problem in the brand group; given `warn_missing_gtin` off, then no item is `gtin-missing` and an invalid GTIN is still `gtin-invalid`.
- [ ] Given `POST /settings` with `brand_source` `attribute:pa_nope` (no such attribute), `meta:` (no key), or `meta:has space`, then the answer is 400 `perffeed_invalid_source` and nothing is stored.
- [ ] Given Brands are switched off in the store and `brand_source` is `brands`, when a run finishes, then no item has a brand problem and the status header is amber: "WooCommerce's Brands are switched off, so brand was not checked", with the fix (choose another source on the Sources tab).
- [ ] Given a finished run, when `brand_source` is changed and saved, then no row changes and the status header is amber: "The sources changed on <date>. The results below are from before that. Check now." until a run finishes.
- [ ] Given a run in progress, when `POST /settings` sends `gtin_source` `meta:_my_gtin`, then the answer is 409 `perffeed_busy` and `perffeed_settings` is unchanged; when it sends only `keep_data` on, then it is saved and no "sources changed" mark is set.

**F4 On the product: the box and the re-check.** Code: `Admin\ProductBox`, `Recheck`.

*The box.* On the product edit screen, a meta box "Product feed check" (context `normal`, priority `low`), for users who can edit that product. It is plain server-rendered HTML with WordPress's own styles: no script or stylesheet of ours. The first matching line:

| State | The box shows |
| --- | --- |
| the network's data was removed (`perffeed_cleaned`, §14) | no box is added |
| this site's tables don't exist (`perffeed_db_version` is absent after the screen tried to create them, §11) | "The plugin's tables could not be created, so this product can't be checked. WooCommerce → Product Feed Diagnostics shows the error." (no link) |
| the product is not a *product* as §8 defines it (a draft, private, has a password, or skipped by the filter) | "Only published products without a password are checked." |
| the product is grouped | "Grouped products are not checked; the products in the group are." (no link) |
| the product's own `simple` or `variable` item has no row (whether or not some of its variations have one; their rows are not shown until the product itself is checked) | "Not checked yet." and the link "Check this product" |
| its items have no problems | "No problems found. Checked <date>." and the link |
| otherwise | the problems, errors first: for each, the label, the detail, the fix and the link to Google's rule; a variation's problems under "Variation #<id>: <its attributes>". The first 20 problems are shown; with more, "and <n> more" links to the Problems tab filtered to this product in the All view (`view=all&product=<id>`), and is plain text, without the link, for a user who lacks the screen's capability. Then "Checked <date>" and the link |

In the last two states, for a variable product with enabled variations that have no item row (it was published since the last run, the run stopped at the cap, or a variation was added since), the box adds the line "<n> variations have not been checked yet." above "Checked <date>", and the "no problems" state reads "No problems found in the checked items." The box makes at most 3 queries of ours (the §10 budget): (1) the product's items joined to their problems and, for variation items, the variation post's stored attribute summary (`post_excerpt`, which WooCommerce writes when a variation is saved), so "<its attributes>" needs no other read; (2) the count of the product's enabled variations with no item row; (3) `perffeed_settings`, for the fix of `brand-missing`, which names the chosen source. On multisite, reading the network option `perffeed_cleaned` adds one more, once per request; `perffeed_db_version` is autoloaded and costs none. Every state ends with the note of F5. "Checked <date>" is the `checked` time of the product's own `simple` or `variable` item.

*The re-check.* `Recheck` checks one thing at a time, in the request that changed it, with no HTTP request from our code and nothing queued on the job runner:

| Trigger (wp-admin only) | What is re-checked |
| --- | --- |
| the product edit screen is saved (`woocommerce_process_product_meta`, at priority 100, after WooCommerce has stored the product) | the product's own `simple` or `variable` item; that product's `variation` rows whose variation no longer exists or is no longer enabled are deleted, and when the product is no longer variable (its type was changed), every `variation` row with its `product_id` is deleted |
| a variation is saved, in that save or from the Variations panel (`woocommerce_save_product_variation`, priority 100) | that `variation` item, only when the product's own item has a row; otherwise nothing is written (the product is checked when it is saved or by the link) |
| Quick Edit is saved (`woocommerce_product_quick_edit_save`) | the product's own item |
| the link "Check this product" (in the box, and as the row action "Check again" on the Problems tab) | the product's own item and its enabled variations, lowest ID first, 200 at most; from a variation's row, that variation too (the `item` argument below); a variation row whose variation is no longer enabled or no longer exists is deleted |

A re-check replaces the item's row and problems. If the thing saved is no longer a *product* (unpublished, given a password) or the variation is no longer enabled, its rows are deleted. Any other change (an import, the REST API, bulk edit, a bulk action in the Variations panel, stock changing with an order) is picked up by the next run or by the link.

The link is `admin-post.php?action=perffeed_check_product&product=<id>` with a nonce bound to that product; the Problems tab's "Check again" on a variation's row adds `&item=<variation id>`. The link's handler tests, in this order: (1) the nonce: wrong or missing gets WordPress's own "link expired" page (403); (2) that a post of type `product` with that ID exists: if not, WordPress's error page (`wp_die`, 404) with "Product #<id> was not found." and a link back to the Products list; (3) `edit_post` on it: if not, 403. Then it re-checks as the trigger table says (a product that is no longer a *product*, or is grouped, has its rows deleted and nothing checked), and redirects back to the screen it came from (an address inside wp-admin only, `wp_safe_redirect`, falling back to the product's edit screen). When the product has more than 200 enabled variations, the first 200 by ID are re-checked, plus the variation named by `item` when it is one of the product's enabled variations, and the redirect carries `perffeed_more=1`, so the box, on that one load, reads the line: "This product has more than 200 variations. Check now checks them all." (no extra query; on other loads the line is not shown).

*The cap and re-checks.* The item cap (`perffeed_max_items`) bounds the items table, not only a run (F1 step 3.4). A re-check by hand (a save, the link, `wp performant-feed check --product`) of a product whose own item has no row first counts the table's rows (one query); when the table already holds the cap or more, it writes nothing, and the link's redirect carries `perffeed_cap=1` so the box reads, on that load: "This store has more than <cap> items, so this product was not checked. The cap can be raised with the `perffeed_max_items` filter." (WP-CLI prints the same line and exits 1.) A re-check of a product that already has its row replaces that product's rows, so the table can pass the cap only by variations added since to products already in it; the next run deletes every row it did not reach (F1 step 6). A product the last run did not reach because of the cap shows "Not checked yet." until a run reaches it.

Out of scope: re-checking on changes made outside the product edit screen; a box in an editor that does not render classic meta boxes (the Problems tab holds the same information).

- [ ] Given a `simple` product whose only problem is `price-missing`, when a price of 12 is entered on its edit screen and the product is saved, then the box on the reloaded screen reads "No problems found", the outbound-request logger records no request from the plugin's code, and the save request has at most 10 added queries.
- [ ] Given a variable product, when one variation's GTIN is changed to `4006381333932` in the Variations panel and saved, then that variation's row has `gtin-invalid`, the other variations' `checked` times are unchanged, and the box lists the problem under "Variation #<id>".
- [ ] Given a product that was never checked, then its box reads "Not checked yet."; after the link is followed it shows the product's problems or "No problems found".
- [ ] Given a product with 25 problems across its variations, then the box shows 20 and "and 5 more", linking to the Problems tab's All view filtered to that product, which shows all 25 (warnings included); for a user who can edit the product but lacks `manage_woocommerce`, "and 5 more" is plain text.
- [ ] Given a published product is switched to draft and saved, then its rows are deleted and the box reads "Only published products without a password are checked."
- [ ] Given a user who can edit products but lacks `manage_woocommerce`, then the box and its link work, and our screen and REST routes answer 403.
- [ ] Given the link with a wrong nonce, or followed by a subscriber, then nothing is checked and the answer is 403.
- [ ] Given an order is placed for a product (classic checkout and block checkout), then no row of ours changes and the checkout request adds 0 queries.
- [ ] Given a variable product with 450 enabled variations, when the link is followed, then its `variable` item and the 200 variations with the lowest IDs are re-checked, and the line about 200 variations is shown. When "Check again" is followed from the Problems tab row of its variation with the 350th lowest ID, then that variation is re-checked as well (201 variations).
- [ ] Given a grouped product, then its box reads "Grouped products are not checked; the products in the group are." with no link.
- [ ] Given a variable product with 3 enabled variations, of which 1 was added after the last run and the other 2 and the product have no problems, then the box reads "No problems found in the checked items." and the line that 1 variation has not been checked yet, with at most 3 added queries; after the link is followed, it reads "No problems found." or that variation's problems.
- [ ] Given the link for a product ID that was deleted after the page was drawn, with a valid nonce, then the answer is 404 "Product #<id> was not found." and nothing is written.
- [ ] Given `perffeed_max_items` filtered to 5 and a finished run that stopped at the cap with 8 simple products (5 rows), when "Check this product" is followed on one of the 3 products not reached, then nothing is written (still 5 rows) and the box shows the cap line; when it is followed on a product already checked, its row is replaced (still 5 rows).
- [ ] Given a never-checked variable product, when a variation is saved from the Variations panel, then no row is written; when the product is then saved, its `variable` row is written, and the box shows the product's own result with the line that its enabled variations have not been checked yet.
- [ ] Given a checked variable product with 3 variation rows, when its type is changed to simple and it is saved, then exactly 1 row remains for it (`simple`).
- [ ] Given a product whose tables could not be created on this site, then its box shows the tables line with no link and runs no query on our tables.

**F5 The screen, the status header, REST.** Code: `Admin\Screen` (CORE C3), `Status`, `Rest`. WooCommerce → Product Feed Diagnostics, one screen, rendered by the server.

- **The note**, under the status header on every tab, in the box, and in the WP-CLI help: "This compares your products with the rules Google publishes. Google decides in Merchant Center what it accepts, and can refuse a product for reasons that can't be seen here."
- **Status header** (`Status`): the first matching line, top to bottom.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the network option `perffeed_cleaned` is set (§14) | "This plugin's data was removed from the network with `wp performant-feed cleanup --network`. Delete the plugin now, or deactivate and activate it again to use it." The tabs, the buttons and the foot are not shown | the plugin is activated again |
| red | a table could not be created | "The plugin's tables could not be created: <database error>" | creation succeeds (tried again on each visit to the screen) |
| amber | a run is in progress, a batch is pending, and `beat` is more than 5 minutes old (F1 step 10) | "The check is waiting for WordPress to start its next step (<done> of <total> products so far). This happens when WP-Cron is switched off or the site blocks requests to itself. You can Cancel it and run `wp performant-feed check` from the command line instead." | a batch starts, or the run ends |
| amber | `perffeed_last_run.stopped` is `cancelled` or `error` | "The last check did not finish (<done> of <total> products). Check now to run it again." and, for `error`, the message | a run finishes |
| amber | `perffeed_last_run.stopped` is `cap` | "<done> of <total> products were checked: the check stops at <cap> items" + fix (raise the cap with the `perffeed_max_items` filter) | a run finishes under the cap |
| amber | the last run's failed count is above 0 | "<n> products could not be checked: #<id>, #<id> …" (the first 20; singular and plural through `_n()`, as for every count in this spec's texts) + fix (open the product and save it; Copy diagnostics) | a run finishes with none |
| amber | `sources_changed` is later than the last run's `started` (F3) | "The sources changed on <date>. The results below are from before that. Check now." | a run finishes |
| amber | a chosen source is unavailable | for Brands: "WooCommerce's Brands are switched off, so brand was not checked"; for an attribute: "The attribute <name> no longer exists, so brand was not checked" + fix (choose another source on the Sources tab) | the source is available again, or another is saved (read live) |
| green | a run has finished | "Last check <date>: <P> products checked. <e> have errors, <w> have warnings." (`e` and `w` count products with at least one item that has an error, or a warning, now; a product can be in both) | — |
| grey | otherwise | the F1 empty state | — |

- **Buttons:** Check now, with progress (products done of total, from `GET /status`, polled while a run is in progress) and Cancel. While a run is in progress the header keeps its line (the last run's, or the empty state) above the progress.
- **Problems tab** (the default): one row per item that has a problem, 50 a page, ordered by `product_id`, highest first, then `item_id`. Columns: Product (the product's name, linking to its edit screen; for a variation, "Variation #<id>: <its attributes>" beneath it), Problems (each with label, detail, fix and Google's link; errors first), Checked. Views: Errors (the default: items with at least one error), Warnings (items with at least one warning), All. Filters: by rule (`rule=<rule>`); by product (`product=<id>`, used by the box). Without a `view` argument the tab opens on Errors; the links from the box and the Rules tab carry `view=all`. A row whose product no longer exists (deleted through the REST API, an import or SQL, which no hook of ours sees, F1) shows "Product #<id> (no longer exists)" with no link and no row action, until the next run deletes it. Names come from one query for the page's product and variation posts (`_prime_post_caches`). Row action: Check again (F4). Empty states: before any run, the F1 empty state; after a run with nothing in the view, "No products with errors." (or "…with warnings.", "…with problems.").
- **Rules tab:** the 15 rules by group, each with its level, what it tests, Google's link, and the number of items that fail it now, linking to the Problems tab filtered by that rule in the All view (`view=all&rule=<rule>`), so a warning rule's link lists as many items as its count. A rule whose group is not checked (source `none` or unavailable; rule 15 switched off) reads "Not checked", with the reason. Which places read what: "Not checked" is read from the current settings and the current state of the source; every count (on the Rules tab, in the green line, in the Problems tab and the box) is read from the stored rows. So after a change, a rule can read "Not checked" and still show the count of items that failed it in the last check, as "Not checked from now on; <n> items failed it in the last check", until the next run deletes those rows; the status header's "sources changed" or "source unavailable" line says why. Under the rules, a fixed list, "What this check can't see": Google's decisions and policy reviews; what a feed plugin adds or changes on the way out; whether the price and stock in the feed match the page; shipping and tax settings; the Google product category and the attributes that depend on it; what an image shows; the size of an image whose dimensions or file size WordPress did not store (for example a file another plugin keeps off the site): its size rules are skipped.
- **Sources tab:** F3.
- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: the last run's figures and `stopped` value, items by kind, problems by rule, the kind of each source (`brands`, `attribute`, `meta`, `core`, `none`: never the key or the attribute's name), the cap, WooCommerce's version, and whether the Brands taxonomy exists. No product name, address, GTIN or brand. The log lines C8 includes carry the time, the kind and the result, and product IDs only.

REST, under `performant-feed/v1`, all `manage_woocommerce` with the REST nonce. The routes are for actions and progress; the tabs are rendered by the server (CORE C3's list table, with address arguments for view, rule, product and page) and reloaded after an action. Errors use CORE C4's shape.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /check` | starts a check run; answers 202 | 409 `perffeed_busy`; 409 `perffeed_removed` while `perffeed_cleaned` is set (§14) |
| `POST /check/cancel` | stops the running check | 200 even when none runs |
| `GET /status` | the run's progress (products done, products in total, items written) and the status header | — |
| `POST /settings` (`brand_source`, `gtin_source`, `warn_missing_gtin`, `keep_data`; any subset) | saves the settings | 400 `perffeed_invalid_source`; 400 for a value of the wrong type; 409 `perffeed_busy` when a run is in progress and the request changes a source or the missing-GTIN switch (F3) |

- [ ] Given a subscriber or a logged-out request, then the screen and every REST route answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given 3 products with errors (one of them also with a warning) and 2 products with warnings only, among 40 products checked, then the green line reads "40 products checked. 3 have errors, 3 have warnings."
- [ ] Given 120 items with errors, then the Errors view shows 50 rows a page over 3 pages, in the order stated.
- [ ] Given the Problems tab filtered by `gtin-invalid`, then exactly the items with that problem are listed, and the count beside the rule on the Rules tab is the same number.
- [ ] Given `brand_source` is `none`, then the three brand rules read "Not checked" on the Rules tab, with the reason.
- [ ] Given a finished run in which 7 items are `brand-missing`, when `brand_source` is set to `none` and saved, then the Rules tab reads "Not checked from now on; 7 items failed it in the last check" for `brand-missing`, the Problems tab filtered by `brand-missing` lists the same 7 items, and after the next run the rule reads "Not checked" with no count and the filtered Problems tab lists none.
- [ ] Given a checked product with an error that is then deleted with SQL, then its row on the Problems tab reads "Product #<id> (no longer exists)" with no link and no Check again, `wp performant-feed list` prints it with an empty `name`, and after the next run it is gone.
- [ ] Given 50,000 item rows, then the Problems tab renders within §10.

**F6 WP-CLI.** Code: `Cli`. A person at the shell counts as the owner.

- `wp performant-feed check` runs a whole check run to the end, driving the same batches in the CLI process, with a progress bar. It first runs the dead-run test (F1 step 8): a run that test resumes is driven to its end by this command; any other run in progress, or a lock it can't take, makes it exit 1 with the 409 message. Otherwise it creates a run as Check now does (the fresh read and the `INSERT` that fails when a run exists, F1 step 1), but queues no batch. It queues no batch at any point, at the start or between batches: it keeps the lock for the whole run, renewing it at the start of each batch (a batch lasts at most 20 seconds and one item, well inside the lock's 120), removes the run's pending batches when it takes a run over, and releases the lock only when the run ends or it stops. So the screen sees the run as working and Check now answers 409. A batch that fires during a CLI run can only be one that had already started when the CLI took the run over; it can't take the lock, and queues itself again only while no batch of its `id` is pending (F1 step 2), so at most one such batch waits, and it ends once the run is over. Its writes of the run are conditional like a batch's: when the run was cancelled from the screen or the plugin was deactivated, it stops at its next write, prints "The check was cancelled." and exits 1. Stopping the command (Ctrl-C) during a product's turn leaves `current` set, so that product is recorded as failed when the dead-run test next finds the run (F1 step 8). `--product=<id>` re-checks that one product and all its variations instead (not a run), and prints its problems; the cap rule of F4 applies.
- `wp performant-feed list [--level=error|warning] [--rule=<rule>] [--product=<id>] [--format=table|json|csv]`: one line per problem; columns `product_id`, `item_id`, `kind`, `name` (the product's name; empty when the product no longer exists), `rule`, `level`, `detail`, `checked`.
- `wp performant-feed cleanup --network` removes the plugin's data from every site of a network, 100 sites at a time (§14).
- Exit codes: 0 when the command finished, whatever problems it found, also when the run stopped at the cap (a warning line says so); 1 when the run stopped on an error, at least one product could not be checked, another run is in progress, or the network's data was removed (`perffeed_cleaned`, §14); 2 for a wrong argument, an unknown rule, or, for `check --product` only, an ID that is not a *product* or is a grouped product (`list --product` only filters the rows, so it lists the rows of a product that no longer exists).

- [ ] Given the lab catalogue, when `wp performant-feed list --level=error --format=csv` runs after a check, then the output is valid CSV with the eight columns and exactly the problems whose level is `error`.
- [ ] Given `wp performant-feed check` while a run started from the screen is in progress, then it exits 1 and starts nothing.
- [ ] Given `wp performant-feed check --product=<a draft's ID>`, then it exits 2.
- [ ] Given the lab product whose check throws, then `wp performant-feed check` finishes the other products and exits 1.
- [ ] Given `wp performant-feed check` running on a large catalogue, when our screen is loaded during it, then the run is not ended as dead and Check now answers 409; when Cancel is pressed, the command stops before its next product and exits 1.
- [ ] Given 200 simple products, so that several batches start within the same second, when `wp performant-feed check` runs, then it runs to the end, never prints "The check was cancelled.", queues no batch, and exits 0 (every write raises `seq`, so no write is mistaken for a Cancel).
- [ ] Given a deleted product that still has rows, when `wp performant-feed list --product=<its ID>` runs, then it lists those rows with an empty `name` and exits 0.

## v0.2 flows

*Everything from here to §9 is **v0.2**. It adds to v0.1 and changes none of it: with the new controls at their defaults, every v0.1 behaviour, text and budget holds. v0.2 is done when every box of F7 and F8 is ticked. v0.2 issues do not wait for the first release. Build order: F7, then F8.*

**F7 Search the Problems tab (v0.2).** Code: `Search` (a search text in, product IDs out), the Problems tab of `Admin\Screen`, `Cli`. The owner of a store with thousands of items finds one product's problems by typing part of its name or its ID.

- **The control:** on the Problems tab only, a search box above the table, with "Search products" and, when a search is active, "Clear search". It is a GET form to our own screen with the argument `s`; it changes nothing, so it needs no nonce, and it is shown only to users who can see the screen. It works with the views, the rule filter and the product filter: they all apply together.
- **The text:** `s` is trimmed and cut to 100 characters; an empty text is no search. A text of digits only matches a product or variation whose ID is that number (the item with that `item_id`, and every item of the product with that `product_id`) and also products whose name contains the digits. Any other text matches products whose name contains it, in any case (`LIKE` with `$wpdb->esc_like()`; one prepared query on the product posts: post type `product`, newest ID first, 200 IDs at most). A variation is found through its product's name, since the tab shows variations beneath it; variation names are not searched.
- **Bounds (Must never 5):** at most 200 matching products are used. When there are more, the tab says "Showing problems for the first 200 products that match. Search for more of the name to narrow it." The result is still paged 50 a page. The search never reads a product object and never writes anything.
- **Empty states:** no product matches: "No products match "<text>"." (the text escaped, with Clear search). Products match but the view has none of their items: "No products with errors match "<text>"." (or "…warnings…", "…problems…"). Before any run, the F1 empty state.
- **Error state:** the database query fails: the tab shows the table as if no search was made, with the line "The search could not be done." and no raw database message. A text with `%`, `_`, quotes or markup is matched as plain text and shown escaped.
- **Permission:** the screen's (`manage_woocommerce`). A request without it is refused as for the rest of the screen, search or not.
- **WP-CLI:** `wp performant-feed list --search=<text>` takes the same text and applies the same rules (F6). An empty `--search=` is no search.
- **Leaves out:** searching GTINs, brands, rule details or variation names; a column or filter in the Products list (Must never 8).

- [ ] Given products named "Blue Mug", "Red mug" and "Teapot", all with errors, when the search is "mug", then the Problems tab lists the items of the first two and not the third, whatever the case.
- [ ] Given a variable product named "Shirt" whose variation has an error, when the search is "shirt", then the variation's row is listed beneath "Shirt"; when it is the variation's own name, then nothing matches.
- [ ] Given a search of digits equal to a product's ID, then that product's items are listed, and so are products whose name contains the digits.
- [ ] Given the search "mug" and `view=all&rule=gtin-invalid`, then only items that fail that rule and belong to a matching product are listed, 50 a page, and the page links keep `s`.
- [ ] Given 250 products named "Mug N", all with errors, when the search is "Mug", then products from 200 matching IDs are used and the line "Showing problems for the first 200 products…" shows.
- [ ] Given the search `50%_off"><script>`, then it is matched as plain text, no markup is output unescaped, and no error occurs.
- [ ] Given a text of 300 characters, then 100 are used and no error occurs.
- [ ] Given no product named "zzz", then the tab reads `No products match "zzz".`
- [ ] Given a subscriber and a logged-out request with `s=mug`, then the screen answers 403 or redirects to login, as without `s`.
- [ ] Given a search, then the tables, the options and the products are the same before and after (Must never 3), and on a page of the Problems tab the search adds one query (§10).
- [ ] Given `wp performant-feed list --search=mug`, then the output has the problems of the same products as the screen.

**F8 Scheduled check (v0.2).** Code: `Schedule` (queues and runs the start), `Jobs\CheckJob` (F1, unchanged), the Sources tab of `Admin\Screen`, `Rest` (`POST /settings`). A store whose products change without anyone opening our screen (imports, an editor in the Products list) can have the check run by itself, daily or weekly. It is **off by default**, so a site that does not turn it on has no scheduled job (§10).

- **The control:** a fourth control on the Sources tab, "Check automatically": Off (default), Daily, Weekly. Stored as `schedule` (`off`, `daily`, `weekly`) in `perffeed_settings`. It does not change which sources are read, so unlike the three source controls it can be saved while a run is in progress. `POST /settings` takes `schedule`; any other value answers 400 `perffeed_invalid_schedule`. Saving it writes a line in the event log (CORE C6), as the other settings do.
- **How it runs:** a scheduled start is one single job queued through CORE C5 on the plugin's existing job hook (F1, Must never 6) with the argument `start`; no new hook is registered. When it fires (the job runner's request, never a page load of ours), `Schedule` reads `schedule`: if it is `off`, it ends and queues nothing. Otherwise it first queues the next start (now plus 1 day, or 7 days), keeping at most one pending start, then tries to start a run exactly as Check now does (F1 step 1: the fresh read and the `INSERT` that fails when a run exists). When a run is already in progress, or the plugin's data was removed (`perffeed_cleaned`, §14), it starts nothing and writes "Scheduled check skipped: a check is already running." in the log. The run is the F1 run: batched, capped, cancellable, with the same status header lines.
- **When it is queued:** when `schedule` is saved as `daily` or `weekly` (replacing any pending start; the first start is one interval later, not at once), and by each start. It is removed when `schedule` is saved as `off`, when the plugin is deactivated while C5 is loaded (when it is not, the start does nothing when it fires, as a batch does, F1 step 2), and by uninstall and `cleanup --network` (the job runner's state of ours goes, §14). A site whose data was kept still has `schedule` stored, and no pending start until the setting is saved again.
- **What the owner sees:** under the control, "Next check: <date>" read from C5's pending lookup (one query, only on the Sources tab). When `schedule` is not `off` and no start is pending (the job runner dropped it, or the data was kept across a reinstall): "No check is scheduled. Save this setting to schedule it." The last scheduled run's result appears where every run's does (F5); a scheduled run that could not start has its log line and no screen notice (Must never 8).
- **Empty, error and permission states:** `schedule` is `off`: the line reads "Not scheduled. Press Check now on the Problems tab to check." The job runner is not available (C5 can't queue): the save answers 500 `perffeed_cannot_schedule`, the setting is stored as `off`, and the control shows "A check can't be scheduled on this site. Use `wp performant-feed check` from the server's own scheduler." The control and the route need `manage_woocommerce`; a subscriber or a logged-out request gets 403 or 401.
- **Leaves out:** a time of day or a custom interval; email or any message about a result (off the site, so not in this version); checking products on a schedule smaller than a run (the run is always the whole catalogue, capped as F1 says).

- [ ] Given `schedule` is saved as `daily`, then exactly one start is pending, about 24 hours ahead, and no run has started; saved as `weekly`, then that one is replaced by one about 7 days ahead; saved as `off`, then none is pending.
- [ ] Given `schedule` is `daily` and the start fires, then a run starts as Check now does, the next start is pending, and the run finishes within §10's batch limits, on Action Scheduler and on plain WP-Cron.
- [ ] Given a run in progress when the start fires, then no second run starts, the next start is pending and the log says the start was skipped.
- [ ] Given `schedule` is `off` when a leftover start fires, then no run starts and none is queued.
- [ ] Given `schedule` is `daily`, when the plugin is deactivated, then no start is pending and a run in progress is cancelled as F1 step 9 says; after uninstall, no start and no `schedule` remain (unless "Keep data": then `schedule` stays and no start is pending).
- [ ] Given `schedule` is `monthly`, then `POST /settings` answers 400 `perffeed_invalid_schedule` and stores nothing.
- [ ] Given a run in progress, then `POST /settings` with only `schedule` is saved, while one that changes a source still answers 409 `perffeed_busy`.
- [ ] Given `schedule` is `daily` and no start is pending, then the Sources tab reads "No check is scheduled. Save this setting to schedule it."
- [ ] Given `schedule` is `off`, then the cron and Action Scheduler lists hold no job of ours, and no front-end request runs a callback of ours beyond the four of Must never 6.
- [ ] Given a start that fires, then the outbound-request logger records no request from our files (Must never 2).


## 9. Design

- **Components** (16, one job each; CORE excluded): `Catalogue` (which products and variations are items, and of which kind), `Items` (reads and writes of the two tables, the cap, the counts), `Values` (an item's values), `Sources` (the brand and GTIN sources: validate, read, say when one is unavailable), `ImageFacts` (an image's stored facts), `Gtin` (clean and verify), `Rules` (the 15 rules: slug, group, level, kinds, texts, Google's link, guide link), `Checker` (values to problems), `Jobs\CheckJob` (the check run on CORE C5), `Recheck` (one product or one item, on save or from the link; the hooks that delete rows), `Admin\Screen` (the three tabs and the foot), `Admin\ProductBox` (the box), `Rest` (the routes), `Status` (the status header, Site Health info, the diagnostics block's content; diagnostics in `src/Status/Diagnostics.php`), `Cli`, `Lifecycle` (activation, migrations, per-site tables, uninstall).
- **CORE:** C1 (with the WooCommerce version check and the HPOS and block-checkout declarations), C2, C3, C4, C5, C6, C8, C12. C7 is not used: the plugin's code makes no HTTP request (Must never 2). C5 queues each batch through Action Scheduler or `wp_schedule_single_event()` and never calls `spawn_cron()` or an HTTP function itself; the loopback either runner makes to start its work is the runner's own. How CORE reaches this repo is settled when the repo is created; it is our own code under this plugin's namespace.
- **No dependency.** No runtime library. Images are never opened: only WordPress's stored metadata and the file's size are read.
- **Table** `{prefix}perffeed_items`, cap 50,000 rows (`perffeed_max_items`; at the cap the run stops, F1; a re-check by hand never adds a product that has no row while the table is at the cap, F4):

| Column | Type | Values |
| --- | --- | --- |
| `item_id` | BIGINT UNSIGNED, primary key | the product's or variation's post ID |
| `product_id` | BIGINT UNSIGNED | the product the item is shown on |
| `kind` | VARCHAR(10) | `simple`, `variable`, `variation` |
| `errors` | TINYINT UNSIGNED | problems of level `error`, 0 to 6 |
| `warnings` | TINYINT UNSIGNED | problems of level `warning`, 0 to 4 |
| `checked` | DATETIME (UTC) | when the item was last checked |

Indexes: (`product_id`, `item_id`), (`errors`, `product_id`), (`warnings`, `product_id`), (`checked`).

- **Table** `{prefix}perffeed_problems`. It needs no cap of its own: an item has at most 6 problems (F2), so it holds at most 300,000 rows at the item cap, and a problem is deleted with its item.

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, primary key, auto-increment | |
| `item_id` | BIGINT UNSIGNED | |
| `product_id` | BIGINT UNSIGNED | |
| `rule` | VARCHAR(24) | the 15 slugs of F2 |
| `level` | VARCHAR(8) | `error`, `warning` |
| `detail` | VARCHAR(190) | F2 table; empty when the rule has none |

Indexes: unique (`item_id`, `rule`), (`rule`, `product_id`), (`product_id`).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Sources, the missing-GTIN switch, Keep data, the time the sources last changed | option `perffeed_settings` (autoload off, one JSON object: `brand_source`, `gtin_source`, `warn_missing_gtin`, `keep_data`, `sources_changed`) | `brands`, `core`, on, off, none | yes unless "Keep data" |
| Schema version | option `perffeed_db_version` (autoload on; CORE C12). Its presence is also how every write path knows this site's tables exist (§11) | set when the tables are created | yes unless "Keep data" |
| The running check (F1: `id`, `started`, `total`, `done`, `items`, `after`, `resume`, `current`, `failed`, `swept`, `revived`, `beat`, `phase`, `stopped`, `message`, `seq`) | option `perffeed_run` (autoload off; written only as F1 says) | absent | yes (by uninstall no run exists: deactivation ended it) |
| The last ended run (finish time, `started`, `done`, `total`, `items`, `stopped`, `message`, failed count and IDs) | option `perffeed_last_run` (autoload off; written only by the process that ended the run, F1) | absent | yes unless "Keep data" |
| The last table-creation error | option `perffeed_table_error` (autoload off; written by `Lifecycle`) | absent | yes |
| The job's lock and queued batches | CORE C5 | none | yes |
| Item rows, problem rows | the two tables | empty | yes unless "Keep data" |
| Event log: run summaries, products that could not be checked, saved settings | CORE C6, kept 30 days, capped at 500 entries, oldest dropped first | empty | yes unless "Keep data" |
| Network cleaned (multisite only) | network option `perffeed_cleaned` | not set | yes |

No transient, no user meta, no post meta, no file.

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perffeed_skip_product( bool $skip, WC_Product $product )` (true leaves a product out, for example one the store keeps out of its feed); `perffeed_item_values` (F2); `perffeed_max_items`; `perffeed_capability`. Action: `perffeed_item_checked( int $item_id, array $problems )`, after each item is written, with its problems as `rule`, `level`, `detail`.
- **Admin UI.** One submenu, WooCommerce → Product Feed Diagnostics (STANDARDS N2), and the one box on the product edit screen. Empty, loading and error states are in each flow of §8. No settings page: the three controls are the Sources tab (design-guidance 13).
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Catalogue.php` | F1, F4 | administrator, shop manager |
| `src/Items.php` | F1, F4, F5 | administrator, shop manager |
| `src/Values.php`, `src/ImageFacts.php`, `src/Gtin.php` | F2 | administrator |
| `src/Sources.php` | F3, F2 | administrator, shop manager |
| `src/Rules.php`, `src/Checker.php` | F2, F5 (Rules tab) | administrator |
| `src/Jobs/CheckJob.php`, `src/Jobs/DeadRun.php`, `src/Jobs/Batch.php`, `src/Jobs/Run.php` | F1, F5 (Check now, Cancel) | administrator, shop manager |
| `src/Recheck.php` | F4, F1 (rows deleted on trash) | administrator, shop manager, a user who can only edit products |
| `src/Admin/Screen.php`, `src/Admin/ProblemsTab.php`, `src/Admin/RulesTab.php`, `src/Admin/SourcesTab.php` | F5, F3 | administrator, shop manager, subscriber (refused) |
| `src/Admin/ProductBox.php` | F4 | shop manager, a user who can only edit products |
| `src/Rest.php` | F1, F3, F5 | administrator, subscriber and logged-out (refused) |
| `src/Status.php`, `src/Status/Diagnostics.php` | F5, F1, F3 (the header conditions; the diagnostics block) | administrator |
| `src/Cli.php` | F6 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 components (2, one job each).** `Search` (v0.2: a search text in, matching product IDs out, F7) and `Schedule` (v0.2: queue, remove and run a scheduled start, F8). They add to the 16 above and change none of them.

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Search.php` (v0.2) | F7 (the Problems tab and `wp performant-feed list --search`) | administrator, shop manager, shell user |
| `src/Schedule.php` (v0.2) | F8 (Sources tab, `POST /settings`, the job hook's `start`) | administrator, shop manager, the job runner |

## 10. Performance budget

"Added queries" are counted by the perf harness, active against inactive (QUALITY.md §5). Every count below is a PR gate; every time is recorded and judged nightly.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end pages: home, shop, a product, cart and checkout as blocks, cart and checkout as classic shortcodes, My account | +0 queries, and no script, style or markup of ours | QUALITY.md §5, and the org pain suite's front-end check |
| Placing an order (classic and block checkout) | +0 queries | a test on that request |
| wp-admin screens other than ours and the product edit screen (Dashboard, Products, Orders, an order) | +0 queries, nothing of ours loaded | the org pain suite |
| Loading the product edit screen (the box) | at most 3 added queries (F4), plus 1 on multisite for `perffeed_cleaned`, on a site whose tables exist (the one load that creates a site's tables, §11, is outside this budget); no script or stylesheet of ours | a test on that request |
| Saving a product on its edit screen | at most 10 added queries for the product's own item, and at most 6 for each variation saved in that request; no HTTP request from our code; nothing queued | a test on the save request |
| Trashing, deleting or unpublishing a product or variation in wp-admin | at most 2 added queries per request, a variable product with 450 variations included | a test on that request |
| The "Check this product" link | the product's own item and 200 variations at most (201 when the link names a variation), in one request | a test with 450 variations |
| A check batch | 50 products, 200 items or 20 seconds, whichever comes first | job runner test |
| An idle site | no scheduled job of ours; 0 queries of ours on any request outside our screen and the product edit screen | the org pain suite; a cron-list test |
| Our screen, 5,000 item rows with problems | 14 queries of ours or fewer on a single site, 16 on multisite (the screen's 12 and the Copy diagnostics block; measured, a screen that does its job, DECISIONS row 109; lead, 2026-12-24); under 300 ms server time | product fixture `tests/fixtures/items`, which inserts real product and variation posts (a name each, and the variations' attribute meta) and their rows in the two tables directly, so the Product column renders real names; one row in 100 points at a deleted product |
| Our screen, 50,000 item rows (the cap) | 14 queries of ours or fewer on a single site, 16 on multisite; under 600 ms | the same fixture at 50,000 rows |
| A whole run on the large fixture (2,000 products with variations, QUALITY.md §4) | finishes; every batch inside its limits; peak memory recorded | nightly |
| Autoloaded options | one value (`perffeed_db_version`), under 100 bytes | autoload test (STANDARDS §4.3) |
| Problems tab with a search (v0.2, F7) | one more query than the same view without a search (the product-title query): 15 or fewer on a single site, 17 on multisite; the same times as without; at most 200 product IDs used; no product object loaded | the same fixture, with a search that matches 200 products at 5,000 and at 50,000 rows |
| Scheduled start (v0.2, F8) | does not run on a page load; when it fires in the job runner: 6 queries of ours or fewer on plain WP-Cron, and on Action Scheduler 7 or fewer, 8 on multisite (the same, plus its own lookup and queue; 7 as measured on its first run there), no HTTP request from our code, then the F1 batches within their limits | job runner test |
| An idle site, `schedule` off (v0.2) | unchanged: no scheduled job of ours. With `schedule` on: one pending start, and nothing else | cron-list and Action Scheduler list test |
| Saving the Sources tab with `schedule` (v0.2) | at most 8 added queries on plain WP-Cron; on Action Scheduler the same plus its own cancel and queue: 16 or fewer, 17 on multisite (as measured on #131). Only one start is ever pending, so the save cancels it with one `as_unschedule_action()` | a test on the save request, on each runner |

On multisite, each request in which a write path of ours or the box runs adds one query for the network option `perffeed_cleaned` (§11), on top of the counts above; the multisite suite counts it.

## 11. Compatibility

- **Versions:** the `PRODUCTION_PROFILE.md` floors and matrix; WooCommerce 9.6 or later, tested on the current release and the one before it. Without WooCommerce, or with an older one, CORE C1's requirement check disables the plugin cleanly.
- **WooCommerce features:** declares compatibility with HPOS (`custom_order_tables`) and with the cart and checkout blocks (`cart_checkout_blocks`) through `FeaturesUtil::declare_compatibility`. The plugin never reads or writes an order, so it behaves the same with HPOS on or off; the suite runs both. It adds nothing to the cart or the checkout, as blocks or as classic templates, and the budget of §10 is tested on each.
- **Products:** simple, external and variable products with their variations are checked as F1 says; grouped products give no item; a product type added by another plugin is one `simple` item unless its class extends WooCommerce's variable or grouped product. Products are read through WooCommerce's product objects; the only direct query on the posts table lists product IDs for a batch (F1).
- **Taxes and rounding:** not involved. The one price rule compares the stored regular price with zero (F2).
- **Capabilities:** `manage_woocommerce` for the screen, the routes and WP-CLI, because the results are store data; `edit_post` on the product for the box and its link.
- **Runs alongside** the factory conflict set, plus Google for WooCommerce, CTX Feed and Product Feed PRO for WooCommerce by AdTribes: with each active, the lifecycle suite passes and nothing of theirs (options, tables, product meta) is read or changed. The plugin works the same whichever of them a store uses, or none.
- **The product editor:** the box is a classic meta box on WooCommerce's product edit screen. Where a store uses an editor that does not render classic meta boxes, the Problems tab holds the same information.
- **Multisite:** supported. Each site has its own tables, settings and results. Tables for a new site are created on `wp_initialize_site` only when WooCommerce is active on that site at that moment (network-activated); otherwise, and for a site that existed before network activation, `Lifecycle` creates them the first time our screen is opened, one of our WP-CLI commands runs, or a product edit screen is loaded on that site with no `perffeed_db_version` (never on a front-end page load; activation itself loops over nothing). Tables are removed on `wp_uninitialize_site`. Every other path that writes (the re-check on save, Quick Edit, a variation save, the delete hooks, the link) first reads `perffeed_db_version`, which is autoloaded and so costs no query, and does nothing when it is absent (that site's tables don't exist yet, or were removed by `cleanup --network`); on multisite it also reads the network option `perffeed_cleaned` (one query, once per request) and does nothing while it is set, which covers sites whose data was kept (§14). A site of the network without WooCommerce gets no menu, no tables and no hooks beyond the bootstrap's requirement check. No network screen in v0.1.
- **Editors, shortcodes, widgets, blocks:** none added.

## 12. Tests that prove it

**The feed lab.** A dev-only fixture script (`tests/fixtures/feed-lab`, WP-CLI) builds a small catalogue with one product for every line of the F2 table and every boundary case named in §8: the GTIN cases; names of 150 and 151 characters; images generated at exact pixel sizes, and attachments whose metadata is written directly for the cases no real file is needed for (9,000 × 8,000 pixels, 18.2 MB, no dimensions, AVIF); a variable product with three variations; a grouped, a draft and a password-protected product; and, behind a dev-only filter, one product whose check throws. The lab needs no network: the plugin's code makes no request. The outbound-request logger (Must never 2) records every `pre_http_request` with its address and backtrace in every suite, and fails the suite when a recorded request has a frame from the plugin's files or goes to a host other than the site's own; the job runner's loopback to the site passes that test, and is logged.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F2 | PHPUnit `CheckerTest`, `ValuesTest`; Playwright `problems.spec` | every line of the F2 table produces its rule, level and detail on the lab item, and the Problems tab shows the label, the fix and the Edit link |
| P2, F1, F2 | PHPUnit `CatalogueTest`, `GtinTest` | each enabled variation is an item; the GTIN cases of F2; a variation's own price, GTIN and image are checked on the variation |
| P3, Must never 2 | outbound-request logger in every suite; Playwright `fresh-install.spec` during activation, a check run (from the screen, on Action Scheduler and on plain WP-Cron, and from WP-CLI), a product save, the link, every tab and every WP-CLI command, no recorded `pre_http_request` has a frame from the plugin's files in its backtrace, and every recorded request goes to the site's own host; a fixture request made from a file of the plugin, and one to another host, both make the logger fail (the test of the test) |
| P4, Must never 5 and 6 | job runner tests; perf job; large fixture nightly | batches stay inside §10; +0 queries on the front-end pages and both checkouts; on a front-end request, the only callbacks of ours in `$wp_filter` are the four Must never 6 names; no scheduled job when idle |
| P5 | `bin/check` build scan; org `no-nags.spec`, `menus.spec` | no licence code in the build; no notice outside our screen; one submenu |
| P6, F2 | PHPUnit `ImageFactsTest`, `CheckerTest` | the image cases of F2, from stored metadata only |
| Must never 1 | PHPUnit `StringsTest` | no string of the screen, the box or WP-CLI contains "approved", "eligible" or "accepted"; the note is present on the screen, in the box and in the CLI help |
| Must never 3 | PHPUnit `ReadOnlyTest` | a checksum of the posts, post meta, terms, term relationships and options tables is the same before and after a check run, the "Check this product" link and `wp performant-feed check --product`. Left out of the checksum, because WordPress, WooCommerce and the job runner write them while products are read and jobs run: our own options (`perffeed_%`); transients (`_transient_%`, `_site_transient_%`); `cron`; Action Scheduler's options (`action_scheduler_%`, `schedule_%`) and its own tables; posts of type `scheduled-action` and their meta (older Action Scheduler storage). Every other row is compared |
| Must never 4 | `bin/check` build scan; PHPUnit `ReadOnlyTest` | the uploads folder gains no file; no rewrite rule or public address is added |
| Must never 7 | PHPUnit `CheckerTest`, `SourcesTest` | unknown image dimensions or file size raise no size problem; an unknown MIME type raises no `image-format`; an unavailable source raises no brand problem and the Rules tab reads "Not checked" |
| Must never 8 | org `menus.spec`, `no-nags.spec`; Playwright `admin-surface.spec` | the Products list, the Dashboard and the admin bar are unchanged; the product edit screen gains exactly one box |
| F1 | PHPUnit `CheckJobTest`, `ItemsTest` | the F1 criteria, each on Action Scheduler and on plain WP-Cron: kinds, the cap, the field values at each batch end of the 450-variation run, the sweep, Cancel from another PHP process while a batch runs, two Check now and two dead-run tests at once, a throwing product, a process that dies at the start of a product's turn and one that dies between products, a run that waits |
| F3 | PHPUnit `SourcesTest`, `RestTest` | each source reads from its place; invalid sources are refused with 400; the "sources changed" mark |
| F4 | Playwright `product-box.spec`; PHPUnit `RecheckTest` | every line of the box table, the unchecked-variations line, and the lines after the link (more than 200 variations, the cap); save, variation save and Quick Edit re-check only what was saved; the link's nonce and capability; the query budgets |
| F5 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `RestTest` | views, filters and paging; the status-header table; 401, 403 and 409 answers |
| F6 | PHPUnit `CliTest` | columns, formats and exit codes |
| §11 | multisite group `MultisiteTest`; conflict suite with the three feed plugins; the matrix with HPOS on and off | two sites keep separate tables and settings; a new site gets its tables, an older site on first use, a deleted site leaves nothing; a network deactivation with a run in progress on two sites (one with WooCommerce activated only on that site) leaves `perffeed_last_run.stopped` = `cancelled` and no `perffeed_run` on both; nothing of the three plugins' is touched |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall; with "Keep data" the two tables, the settings, the log, `perffeed_db_version` and `perffeed_last_run` remain, and after a reinstall the screen shows the kept last run and migrations run from the kept schema version; after `cleanup --network`, a variation save, Quick Edit, a trash and the link on any site write nothing and raise no error |
| F7 (v0.2) | PHPUnit `SearchTest`, `ProblemsTabTest`, `CliTest`; Playwright `screen.spec` | the F7 criteria: case, ID, variation, the 200 limit, filters together, plain-text matching, the 100-character cut, empty states, 403, read-only, the query budget, the CLI's output matching the screen |
| F8 (v0.2) | PHPUnit `ScheduleTest`, `RestTest`, `CheckJobTest`; upgrade and uninstall suites; Playwright `sources.spec`; the cron-list test | the F8 criteria on Action Scheduler and on plain WP-Cron: one pending start at most, replaced on save, a start that fires while a run is in progress, `off` and a leftover start, deactivation, uninstall and "Keep data", 400 and 409 answers, nothing registered on the front end, no outbound request |

Edge cases to test, each with its expected result: a product with two brand terms (the first by name is used); a brand of "N/A " with a trailing space (`brand-placeholder`); a GTIN with a leading or trailing space (cleaned, then tested); a product whose image attachment was deleted (`image-missing`); an image kept off the site by an offloading plugin, with dimensions in its metadata and no local file (pixel rules apply, `bytes` unknown, no file-size problem); an SVG product image (`image-format`, detail `image/svg+xml`); a variable product with no enabled variation (one `variable` item); a variable product unpublished between two batches while the walk is inside it (its rows are deleted when the next batch resumes, F1 step 3); a product type from another plugin that extends the variable product (treated as variable); a name made only of digits and symbols (no `title-caps`); a store with no products (the run finishes at once, green: "0 products checked. 0 have errors, 0 have warnings."); the job runner on Action Scheduler and on plain WP-Cron (the same results).

## 13. Privacy, security and outside connections

- **External requests: none.** The plugin's code makes no HTTP request of any kind, to anyone, at any time, and nothing goes to any host other than the site itself (Must never 2). The job runner a check run is queued on (Action Scheduler or WP-Cron) starts its work with its own loopback request to the site, as it does for every plugin; that request is WordPress's or WooCommerce's and carries nothing of ours. The readme's "External services" section says so. Links to Google's help pages and to Merchant Center are ordinary links the owner may follow.
- **Personal data:** none stored or read. The tables hold product and variation IDs, rule names and details taken from product data (a length, a MIME type, pixel sizes, a brand placeholder). Customers and orders are never touched. No exporter or eraser is needed, and no privacy-policy text.
- **Security beyond STANDARDS §3:** the custom-field key and attribute name in a source are validated against a fixed pattern and against the store's own attribute list before they are stored. Every `detail` is escaped on output: it can hold text an editor typed into a product. The "Check this product" link carries a nonce bound to the product and redirects only inside wp-admin (`wp_safe_redirect`). A source reads only product meta and terms, which the same user can already see on the product.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the two tables and sets `perffeed_db_version` (failure shows on our screen, never a fatal). When `perffeed_db_version` is already there (data kept from an earlier install), it is not overwritten: the migrations of CORE C12 run from that version instead. Checks nothing, schedules nothing, shows no notice.
- **Upgrade:** versioned, idempotent migrations keyed on `perffeed_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** stops a running check as Cancel does (F1 step 9): `perffeed_run` is deleted and `perffeed_last_run` written with `stopped` = `cancelled`; the pending batch is removed when C5 is loaded, and otherwise does nothing when it runs (F1 step 2). The deactivation callback is registered before CORE C1's requirement check and needs neither WooCommerce nor C5, so it works on a site where WooCommerce is not loaded. Keeps the tables, the settings and the log. The one pending scheduled start (v0.2, F8, `Schedule::remove()`) is removed too, and the `schedule` setting is kept, so reactivating resumes it at the next save of the Sources tab. Nothing else is stopped: there is no other recurring job. On a network deactivation, the sites are walked in chunks of 100 until 20 seconds have passed; a site the walk does not reach keeps its `perffeed_run`, and when the plugin is active there again its pending batch continues the run or the dead-run test applies (F1 step 8).
- **Uninstall:** drops the two tables, the event log and every option. With "Keep data" ticked, the two tables, the event log, `perffeed_settings`, `perffeed_db_version` and `perffeed_last_run` stay (so a reinstall knows the tables' schema and shows the last run); the job runner's state of ours goes.
- **Multisite:** as §11. Uninstall walks the network's sites 100 at a time in the request WordPress gives it. For a network too large to finish that way, the readme says to run `wp performant-feed cleanup --network` first: it does for each site what uninstall does (honouring that site's "Keep data"), then sets the network option `perffeed_cleaned`. Before a site's data is removed, its running check, if any, is cancelled as on deactivation. While that option is set: no table is created on any site; every write path does nothing, on Keep-data sites too (§11: every write path reads `perffeed_db_version` and, on multisite, `perffeed_cleaned`); the box is not added; our screen shows only the red line "This plugin's data was removed from the network with `wp performant-feed cleanup --network`. Delete the plugin now, or deactivate and activate it again to use it."; `POST /check` and `wp performant-feed check` answer 409 `perffeed_removed` (CLI: exit 1); uninstall skips the walk. Uninstall deletes the option, and activating the plugin again clears it.

## 15. Open questions

1. **WooCommerce's save hooks.** *Answered on 2026-12-23 against WooCommerce 11.4.1 (the dev image); the oldest version in the matrix is checked by the nightly run.* `woocommerce_process_product_meta` fires from `WC_Admin_Meta_Boxes::save_meta_boxes()` (`includes/admin/class-wc-admin-meta-boxes.php:272`), where WooCommerce's own callback `WC_Meta_Box_Product_Data::save` is registered at priority 10 (line 54) and calls `$product->save()` (`includes/admin/meta-boxes/class-wc-meta-box-product-data.php:451`); priority 100 runs after it. `woocommerce_save_product_variation` fires once per variation saved, after `$variation->save()` (`class-wc-meta-box-product-data.php:641`), from `WC_Meta_Box_Product_Data::save_variations()`, which the Variations panel's AJAX save calls (`includes/class-wc-ajax.php:3314`); the product's own save does not call it on the server, so the product callback only re-checks the product's own item and removes variation rows that no longer apply. `woocommerce_product_quick_edit_save` fires after Quick Edit's `$product->save()` (`includes/admin/class-wc-admin-post-types.php:544`), with the product. A disabled variation is saved with the status `private` (`class-wc-meta-box-product-data.php:579`, `variable_enabled`). A variation's `post_excerpt` holds its attribute summary (`includes/data-stores/class-wc-product-variation-data-store-cpt.php:151`, `:232`).
2. **The names of the two default fields.** WooCommerce's release posts name the GTIN field `global_unique_id` and the option that switches Brands on or off; the taxonomy name `product_brand` comes from a reply by a WooCommerce team member under the Brands post. *The developer confirms the getter `get_global_unique_id()` and the taxonomy name in WooCommerce's source as the first task of milestone 1. "Unavailable" is tested with `taxonomy_exists()`, so a different name changes one constant.*
3. **The guide addresses for `Rules::GUIDES`.** Until a guide exists its rule shows no "Learn more" link.
4. **(v0.2) What C5 gives F8.** F8 needs from CORE C5 a single start queued at a time with an argument, a way to say whether one is pending and when, and a way to remove it (G2 of F1 covers the last two). *The developer checks C5 in the repo at the first F8 task; anything missing is added to C5 in that task.*
5. **(v0.2) The speed of the name search on a very large catalogue.** F7 reads product names with `LIKE '%text%'`, which cannot use an index. §10 sets the budget; *it is measured on the 50,000-row fixture at the first F7 task, and if the time is too long the fix is a shorter list of IDs, not a new table.*
6. **(v0.3, banked) Restricted GTIN ranges.** Google's page lists the prefixes without saying how they apply to 8-, 12-, 13- and 14-digit numbers (§7), and SPEC.md holds no other source. Until the lead reads that page and writes the rule down in §16, this stays out of every version.

## 16. Sources

- Google for WooCommerce: https://wordpress.org/plugins/google-listings-and-ads/ (version 3.13.0, installs, ratings by star, requirements, features; read 2026-12-19). Its documentation: the Product Feed screen, its statuses and its "Account Issues" and "Product Issues" tabs, and which products are not synced, https://woocommerce.com/document/google-for-woocommerce/get-started/product-feed-information-and-free-listings/ (page copy of 2026-12-15); product issues with a link to the fix and an Edit link, the GTIN field's place and its 8, 12, 13 or 14 digits, https://woocommerce.com/document/google-for-woocommerce/attribute-mapping/gtin/ (read 2026-12-19); the connections it needs and its sync errors, https://woocommerce.com/document/google-for-woocommerce/common-errors/ (read 2026-12-19). Its product IDs carry a prefix: https://woocommerce.com/feature-request/add-a-setting-to-customize-product-id-gla_-prefix/ (a request of November 2022, open; read 2026-12-19).
- CTX Feed: https://wordpress.org/plugins/webappick-product-feed-for-woocommerce/ (version 8.0.54, installs, ratings by star, free and paid features; read 2026-12-19).
- Product Feed PRO for WooCommerce by AdTribes: https://wordpress.org/plugins/woo-product-feed-pro/ (version 13.5.9, installs, ratings by star, free and paid features; read 2026-12-19). Last-updated date 2026-11-13 from the factory research (API, 2026-12-06).
- Low-star review themes (307 reviews) and the reviews linked in P3 to P5: factory `research/performant-product-feed-diagnostics.md` (2026-12-06). The reviews and thread linked in P1 to P3 were read on their own pages (page copies of 2026-10-24, 2026-11-26, 2026-12-01 and 2026-12-11).
- Google's product data specification (which attributes are required; the limits of 150, 5,000 and 70 characters; accepted image formats; no price of zero; brand placeholders; the GTIN check digit): https://support.google.com/merchants/answer/7052112 (page copy of 2026-12-18; its shipping and tax rows were not read).
- Image rules (at least 500 × 500 pixels for all products from 31 January 2027; at most 64 megapixels and 16 MB; formats): https://support.google.com/merchants/answer/6324350 (page copy of 2026-12-18). The sizes in force until then (100 × 100, and 250 × 250 for apparel), warnings since July 2026, and disapproval of a product whose image is too small: https://support.google.com/merchants/answer/6205396 (read 2026-12-19).
- GTIN rules (8, 12, 13 or 14 digits; the check digit; restricted and coupon prefixes; leave it empty when the product has none; convert ISBN-10): https://support.google.com/merchants/answer/6324461 (page copy of 2026-12-13).
- What reading Google's decisions would need: product statuses and item-level issues in the Merchant API, https://developers.google.com/merchant/api/guides/products/status (page copy of 2026-12-16); a service account added to Merchant Center, with Admin access named, https://developers.google.com/merchant/api/guides/authorization/access-your-account (page copy of 2026-12-10); the one-time registration of the Google Cloud project, without which calls are refused, https://developers.google.com/merchant/api/guides/quickstart/registration (page copy of 2026-12-17). The older Content API for Shopping reached its sunset on 18 August 2026: https://developers.google.com/shopping-content/guides/sunset (page copy of 2026-12-18).
- WooCommerce's GTIN field (`global_unique_id`, on products and variations, since 9.2): https://developer.woocommerce.com/2024/08/21/woocommerce-9-2-a-better-experience-for-all-users/ (page copy of 2026-12-18). Brands in WooCommerce (a taxonomy, under Products → Brands, from 9.4; on for every store from 9.6, with the option that switches it off): https://developer.woocommerce.com/2024/10/01/introducing-brands/ (page copy of 2026-12-14) and https://developer.woocommerce.com/2025/01/17/enabling-brands-update-for-woocommerce-9-6 (read 2026-12-19).
