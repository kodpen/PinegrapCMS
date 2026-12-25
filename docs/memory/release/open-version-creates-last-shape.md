---
name: open-version-creates-last-shape
description: What the open version adds is written in its last shape in the step that creates it; a change edits that step and adds a catch-up step for databases that ran the earlier shape
---

## What is the rule?
- Owner (2026-12-24, `workflow/decisions-made-schema-101.md`): the open version never creates a table and then changes it. A site upgrading from the released version gets every table of the new version in one move, in its last shape.
- It holds for what only the open version's own steps create (`release-status.md` names the open version): its tables, and the columns and indexes it adds to older tables. A table a released version brought is changed by a step, as before.

## How does a PR change a table the open version created?
- It edits the creating step: the `CREATE TABLE` inside `install_create_table()` gets the new column, type or index, where a new site reads it. For a column the version adds to an older table, the `install_add_column()` line gets the new type.
- It adds, or keeps, a catch-up step for the databases that ran the earlier shape (development, beta and demo sites): `install_add_column()`, `install_modify_column()`, `install_add_index()`, `install_drop_column()`. The helpers do nothing where the shape is already there, so a site coming from the released version runs them empty.
- Both in the same PR, with `baseline.sql`. A catch-up step is never the only place a shape is written.
- A step that fills a column stays where it is: it runs after the creating step on every database.
- A step that fills a column never ties the write to its own `install_add_column()` having added it: where the `CREATE TABLE` holds the column the helper answers "already there" and the write would be skipped. It asks the rows (`WHERE … IS NULL`, `= 0`).
- What the version gave up leaves the creating step too (`released-vs-open-version.md`, "added and then gave up").

## How is it proved?
- A database upgraded from the released version has the same `SHOW CREATE TABLE` for every table before and after the PR, column order aside where the PR says so.
- A database that had run the earlier steps comes to the same shape, run twice.
- The PR body names both runs and the `[SCHEME]` item, if any; a fold that changes no end state names none.

## What watches it?
- `tests/migration_shape_test.php`, run by CI with the other tests (`php tools/test.php migration_shape`; PRs #20119, #20351); there is no separate tool. It reads `2026.11.0.php` and fails when a later step adds, retypes or drops something on a table the version creates that the creating step does not already show.
- Its message (`migration_shape_message()`) names the table, the column or index, the reason (missing, other shape, dropped, unread), both lines and what to move where.
- It reads through `tools/migration_shape_rules.php`: `migration_shape_events()` follows the steps in call order through loops, `list()`, closures and written-out ALTERs; `migration_shape_findings()` names what a creating step lacks. "unread" means the source does not show the value: write it plainly.
- The next open version gets the test for its own file when it adds its first table.

## Which column looks like a retype and is none?
- `user.user_email_verified_at` (11.0.324): added with the default 1 and set to the default 0 by the same step, so accounts there at the upgrade read 1 and later ones 0 (`core/account-email-proven.md`). Added with 0 at once, every old account would read "not proven". A second statement inside the adding step is no later change.

## In which order do the columns stand?
- At the place the later step gives them: after the last column, or where its `AFTER` puts them; indexes likewise. A site upgraded in one move, one that ran the earlier steps and `baseline.sql` then have the same `SHOW CREATE TABLE`, order included.

Related: docs/memory/release/released-vs-open-version.md, docs/memory/release/how-to-add-migration.md, docs/memory/release/rerun-upgrade-steps.md
