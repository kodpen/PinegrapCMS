---
name: open-version-schema-census
description: Plan (owner 2026-12-15): before the launch, every table, column, index and row that only 2026.11.0's migration adds and nothing uses any more leaves the step that adds it
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2649): "lansman öncesi kaldırmayı planladığımız db tablo ve satırlarını da ekleyen veri tabanı eklemelerini kaldırtalım, unutulmasın".
- The rule stands in `release/released-vs-open-version.md`, "What happens to schema the open version added and then gave up?" (`workflow/decisions-made-schema-28.md`): what only the open version adds and no code uses is taken out where it was added, so a site upgrading from the released version never gets it.
- The census of PR #10391 found two leftovers. Plans have landed since, and some gave up what earlier steps of 2026.11.0 had added.

## How is it done?
- List from `includes/migrations/2026.11.0.php` every table, column, index and inserted row its sub-steps add, with `get_tables()` and the starter data. For each, search `pinegrap/` for a reader or a writer: a query that names it, never a comment, a test or the migration itself.
- Nothing reads or writes it: its line leaves the sub-step (the sub-step and its call too when nothing else is in it), a table leaves `get_tables()`, the memory that named it is corrected, and a clean-up sub-step drops it with `install_drop_column()`, `install_drop_table()` or `install_drop_index()` for the databases that ran the earlier step. Rows worth keeping are moved first.
- Something still uses it, or a released version brought it: it stays. A doubt is listed, not removed.
- Before anything is removed the worker writes the list to the architect in the agent channel: removed, kept, in doubt, each with its reason. The architect answers under the rule and asks the owner about anything a released version brought.
- No screen. The upgrade is run twice on a database upgraded from the released version and once on one that had run the earlier steps. The PR body carries the list and names the `[SCHEME]` item.
- More than a PR's size: cut by area (panel, Workspace, commerce, designer), one PR each.

## Steps (claim as `[plan:open-version-schema-census] OVC<n> — <topic>`)
- The plan's holder marks lines `free`; a line without the word waits.

- OVC1 (M) `free` The census and the removals, as above.

- OVC2 (S) The same census once more when the owner names the release day; the architect frees it then. Close-out: `release/released-vs-open-version.md` names both censuses' PRs and this file is deleted.
