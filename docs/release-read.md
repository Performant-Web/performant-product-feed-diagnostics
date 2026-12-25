# Release read: v0.1 against SPEC

Commit read: `d9f939f` (main). Date: 2026-12-25. Scope: `src/` (all files), `uninstall.php`, the main plugin file, read against SPEC §6 (Must never), §8 flows, §14 and the parity table in §4.

## Must never (SPEC §6)

| # | Rule | What proves it |
| --- | --- | --- |
| 1 | No Google decision implied | `tests/phpunit/StringsTest.php`. By hand: the Problems, Rules and Sources tabs and the product box show "Google decides in Merchant Center what it accepts…"; no "approved", "eligible" or "accepted" seen. |
| 2 | No HTTP request from our code | Search of `src/` and the main file for `wp_remote`, `wp_safe_remote`, `spawn_cron`, `curl_`, `file_get_contents`, `fopen`: no match. `tests/e2e/org/no-outbound.spec.ts`. |
| 3 | Changes no product or other plugin's data | `tests/phpunit/ReadOnlyTest.php`. By hand: the six test products were unchanged after a check run and after "Check this product". |
| 4 | No feed | No code writes files or registers a public address (read of `src/`); `ReadOnlyTest.php`. |
| 5 | No unbounded work | `BatchTest.php`, `CheckJobTest.php`, `RunTest.php`. Read: batches in `src/Jobs/Batch.php`; the item cap in `Catalogue`. |
| 6 | Nothing on storefront, checkout, orders | `tests/e2e/org/frontend-zero.spec.ts`, `PluginLoadsTest.php`. Read: no order table or order API is used in `src/`. |
| 7 | Reports nothing it could not read | `CheckerTest.php`, `SourcesTest.php`, `ImageFactsTest.php`. By hand: the Rules tab lists "What this check can't see". |
| 8 | Nothing in wp-admin beyond one screen and one box | `tests/e2e/org/menus.spec.ts`, `no-nags.spec.ts`. By hand: one submenu under WooCommerce, one box on the product edit screen; no notice, column or badge seen. |

## Parity table (SPEC §4), v0.1 rows

| Row | What proves it |
| --- | --- |
| Maps brand and GTIN (choose the source) | Sources tab used by hand at 390 px (brand: Brands, attribute, custom field, none; GTIN: core field, custom field, none; warn checkbox). `SourcesTest.php`, `SourcesTabTest.php`, `tests/e2e/sources.spec.ts`. |
| Product Issues with fix, Google's rule link and Edit link | Problems tab used by hand: each problem showed a cause, a fix, a "Google's rule" link, and the product name linked to its edit screen. `ProblemsTabTest.php`, `problems.spec.ts`. |
| Refuses no title/description/image/price/bad GTIN, as rules for every product | Six products with each fault were all reported (see "Used by hand"). `CheckerTest.php`, `RulesTest.php`. |
| Variations as items; batching | `CatalogueTest.php`, `CheckJobTest.php`. Not used by hand (no variable product made). |
| Product count per run | The banner and the Copy diagnostics block showed "6 products checked". `StatusTest.php`, `DiagnosticsTest.php`. |
| WP-CLI, Copy diagnostics, Site Health | `wp performant-feed list --format=csv` used by hand. `CliTest.php`, `DiagnosticsTest.php`. Site Health not opened by hand. |

## Security read

- **REST** (`src/Core/Routes.php`, `src/Rest.php`): every route goes through `Routes::add`, whose `permission_callback` is `current_user_can( Plugin::capability() )`. Cookie requests are nonce-checked by WordPress's REST layer. The settings route declares types; source values are validated in `Sources` (SPEC §13); `RestTest.php` covers the 400 answers.
- **Form handlers**: the one `admin-post` handler, "Check this product" (`src/Recheck.php`), calls `check_admin_referer` with a nonce bound to the product, checks `edit_post` for that product, and redirects with `wp_safe_redirect` to a URL inside `admin_url()`. Used by hand: it re-checked product 12 and returned to its edit screen.
- **Screen**: reads `$_GET` for tab, filters and paging (`src/Admin/Screen.php`); output goes through `esc_*`/`wp_kses` (78 escape calls in `src/Admin/`; every remaining `echo` in `src/Admin/` is a literal tag). The Problems tab checks `edit_post` before it shows an Edit link.
- **SQL**: every query that takes a value uses `$wpdb->prepare`. The few dynamic queries carry a `phpcs:ignore` with a reason; table names come from `Lifecycle`.
- **WP-CLI**: no capability check by design (the shell user is the owner); `cleanup` requires `--network` on multisite.
- **Multisite**: `uninstall.php` walks sites 100 at a time and honours `perffeed_cleaned`. Not run by hand: no multisite stack in the sandbox. `MultisiteTest.php` and `CleanupTest.php` cover it.

## Used by hand

Real Chrome (chrome-devtools) on the dev site, WooCommerce 11.4.1, WordPress 7.2. Six simple products were added: three in capitals, one without a price, one without a description, one with a GTIN of the wrong check digit; none has an image or brand.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Plugin active at start; the screen opened under WooCommerce with "Nothing checked yet". | Not repeated. |
| Check now | Pressed; the page showed "0 of 6 products checked" with Check now disabled. After the job runner ran (`wp action-scheduler run`; the sandbox does not call itself), a reload showed "6 products checked. 6 have errors, 5 have warnings." | Banner read correctly. |
| Problems tab | All six products listed, each with its problems, fixes and links, Errors/Warnings/All views; full-page screenshot read; nothing cut off. | No horizontal scroll (scroll width 390). The table collapses to product names with a toggle; the problems show after the toggle is pressed, as in WordPress's own lists. Expanding worked. |
| Rules tab | Not opened separately at 1280. | Opened; every rule with its level, test, link and count, then "What this check can't see". Tables fit; counts matched the Problems tab. |
| Sources tab | Not opened at 1280. | Opened; radios, select and text fields fit the width. The attribute select is empty when the store has no attributes. Saving was not pressed. |
| Product box | Not opened at 1280. | Product 12's box listed its three problems, the check date, and "Check this product". Pressing it returned to the edit screen. |
| Copy diagnostics | Block shown, readable, read-only. | Fits; long lines wrap. |
| WP-CLI | `wp performant-feed list --format=csv` listed 22 rows, matching the screen. | — |
| Deactivate, uninstall | `wp plugin deactivate`, then `wp plugin uninstall … --skip-delete`: no `perffeed` table and no `perffeed` option remained. | — |

Console: only the admin-bar avatar `ERR_NAME_NOT_RESOLVED`, and on the product edit screen WordPress's own "Permissions policy violation: unload" message (core's editor, not ours).

## Seen, not fixed (small, and the intended behaviour is not clear from SPEC)

- Right after Check now, the banner still reads "Nothing checked yet" above the line "0 of 6 products checked" until the page is reloaded or the run ends. Only seen in a screenshot taken at that moment.
- The Cancel button is shown (enabled-looking) when no check is running.
- At 390 px the Problems table hides the problems until each row is toggled open.

## Not checked

- A multisite network (install, network activation, uninstall walk, `cleanup --network`).
- Variable products and variations by hand; products with images, brands or attributes; a store of thousands of products.
- Changing a source and saving it; Cancel while a run is in progress; the Warnings and All views at 390 px; the product box at 1280 px; Site Health info.
- A browser walk of the 1280 px Rules and Sources tabs.
- A real check run on WP-Cron (Action Scheduler was used).
- Timing: the page was not measured; nothing was noticed to be slow or to move while loading apart from the banner above.
