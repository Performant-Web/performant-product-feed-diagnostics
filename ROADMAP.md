# Roadmap

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the two tables, the feed lab (§12), F2's `Values`, `ImageFacts`, `Gtin`, `Rules` and `Checker` with their unit tests, and the reading side of `Sources` (reading each kind of source and saying when one is unavailable, with the defaults stored directly in tests). Milestone 2: F1 (the check run), the Problems and Rules tabs and the status header of F5, the REST routes. Milestone 3: the rest of F3 (the Sources tab and `POST /settings`) and F4 (the box and the re-check on save). Milestone 4: F6 (WP-CLI, Copy diagnostics), the multisite suite, the large fixture. Open question 2 touches milestone 1; open question 1 touches milestone 3; open question 3 touches no milestone.

**v0.2** (SPEC §7 "In v0.2", the **v0.2** row of the parity table, and flows F7 and F8). v0.2 issues do not wait for the first release (Mike, 2026-12-25): they join the queue once v0.2 is merged into SPEC.md, after the v0.1 issues of the same priority.

**v0.2 build order:** Milestone 5: F7 (`Search`, the search box on the Problems tab, `wp performant-feed list --search`); open question 5 (the speed of the name search) is measured here. Milestone 6: F8 (`Schedule`, the "Check automatically" control on the Sources tab, `POST /settings` with `schedule`, removal on deactivate and uninstall); it needs F3's Sources tab (milestone 3) and F1's run (milestone 2), and open question 4 (what CORE C5 gives it) is settled first. F7 and F8 do not depend on each other.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships): emails about results. Not built, decided on 2026-12-30 (SPEC §7): a column or filter in the Products list stays out (Must never 8); checking feed files is never in this plugin; the rules that need facts WooCommerce doesn't hold are not doing, revisited only if first users ask.

**v0.3** (banked, `priority:3`): restricted GTIN ranges (SPEC §15, question 6), once the lead has written the rule into SPEC §16.
