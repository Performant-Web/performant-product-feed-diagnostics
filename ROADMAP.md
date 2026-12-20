# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the two tables, the feed lab (§12), F2's `Values`, `ImageFacts`, `Gtin`, `Rules` and `Checker` with their unit tests, and the reading side of `Sources` (reading each kind of source and saying when one is unavailable, with the defaults stored directly in tests). Milestone 2: F1 (the check run), the Problems and Rules tabs and the status header of F5, the REST routes. Milestone 3: the rest of F3 (the Sources tab and `POST /settings`) and F4 (the box and the re-check on save). Milestone 4: F6 (WP-CLI, Copy diagnostics), the multisite suite, the large fixture. Open question 2 touches milestone 1; open question 1 touches milestone 3; open question 3 touches no milestone.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
