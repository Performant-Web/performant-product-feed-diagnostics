# Rollback and removal

This page is for a site owner or support engineer who needs to go back to an earlier zip of Performant Product Feed Diagnostics, or remove it. Each claim below was checked against the code (`uninstall.php`, `src/Lifecycle.php`, `src/Schedule.php`, `src/Jobs/`, `src/Core/`).

## Going back to an earlier zip

Version 0.1.0 is the first release, so there is no earlier version of this plugin yet. For a later release, the steps are:

1. Deactivate the plugin. This stops a running check and removes the next scheduled check. It keeps the tables, the settings and the log (see below).
2. Upload and activate the earlier zip, in place of the current one.

The plugin stores its data in two tables and a few options, and the schema version is a single number (`perffeed_db_version`, currently 1). Migrations only move forward. When a newer version has raised that number, an older zip does not lower it and does not change the tables; it keeps working on the same data as long as the table layout it expects is still there.

Do **not** delete the plugin to roll back unless you are willing to lose its data: deleting it runs uninstall, which removes the data unless "Keep data" is ticked (see [Removing the plugin](#removing-the-plugin)).

## What the plugin stores

Per site (on a network, each site has its own copy):

| Where | What | Created | Removed by |
| --- | --- | --- | --- |
| Table `{prefix}perffeed_items` | One row per checked product or variation: IDs, kind, error and warning counts, time checked | Activation | Uninstall (unless Keep data); deleting the site on a network |
| Table `{prefix}perffeed_problems` | One row per problem found: IDs, rule, level, a short detail | Activation | Uninstall (unless Keep data); deleting the site on a network |
| Option `perffeed_db_version` | The table schema version | Activation | Uninstall (unless Keep data) |
| Option `perffeed_settings` | The Sources settings: brand and GTIN source, the GTIN warning, Keep data, the schedule | First save of the settings | Uninstall (unless Keep data) |
| Option `perffeed_run` | The check that is running, if any | Start of a check | Deactivate; uninstall (always) |
| Option `perffeed_last_run` | How the last check ended | End of a check | Uninstall (unless Keep data) |
| Option `perffeed_log` | The event log shown in Copy diagnostics | Events such as a check starting or ending | Uninstall (unless Keep data) |
| Option `perffeed_table_error` | The last table error, if the tables could not be created | A failed install | Uninstall (always), or the next successful install |
| Options `perffeed_lock_*` | Short-lived locks so two runs do not overlap | A check starts | Uninstall (always) |
| Network option `perffeed_cleaned` (multisite only) | Set by `wp performant-feed cleanup --network` | The cleanup command | Uninstall, or activating the plugin again |
| Scheduled event `perffeed_check_batch` | The next batch of a check, and the next scheduled start | Start of a check; a schedule other than Off | Deactivate; uninstall (always) |

The plugin writes nothing to products, product meta, orders, users, or any other plugin's data. It makes no request to any other host (see the readme's External services section).

## What deactivating does

Deactivating the plugin:

- stops a running check, as the Cancel button does: `perffeed_run` is deleted and `perffeed_last_run` records it as cancelled;
- removes the next scheduled check, if a schedule is on.

It keeps the two tables, `perffeed_settings`, the log and the other options, so activating the plugin again shows the same results and the same settings. After activation, a scheduled check starts again only when the Sources tab is saved.

On a network, deactivating for all sites walks the sites in chunks of 100 until 20 seconds have passed. A site the walk does not reach keeps its running check, which resumes or stops the next time the plugin is active there.

## Removing the plugin

Deleting the plugin runs uninstall.

**Without Keep data** (the default), uninstall removes:

- both tables on the site;
- `perffeed_settings`, `perffeed_db_version`, `perffeed_last_run`, `perffeed_log`, `perffeed_run`, `perffeed_table_error` and the `perffeed_lock_*` options;
- the scheduled check and its pending batch.

**With Keep data** ticked on the Sources tab, uninstall keeps the two tables, `perffeed_settings`, `perffeed_db_version`, `perffeed_last_run` and `perffeed_log`. It still removes the running check, the pending batch, the locks and `perffeed_run`. A reinstall therefore finds the tables and the settings and shows the last run.

**On a multisite network**, uninstall walks every site, 100 at a time, and applies the rules above to each. On a very large network, run `wp performant-feed cleanup --network` first. It does the same for each site, honouring that site's Keep data, and sets the network option `perffeed_cleaned`, which uninstall then removes. While that option is set, the plugin does nothing on any site until it is deleted or activated again.

Uninstall does not touch products, orders, customers or other plugins.

## Checking a rollback

After going back to an earlier zip:

1. Open WooCommerce → Product Feed Diagnostics. The status line should show no table error.
2. Check the Sources tab still shows your settings (if Keep data was on, or the plugin was only deactivated).
3. Run `wp performant-feed check --product=<id>` on one product and confirm its problems appear on the product's edit screen.
