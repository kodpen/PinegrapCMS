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
- `tools/check_migration_shape.php` (plan `open-version-final-shape`, step FS2), run by CI: it reads the open version's migration file and refuses a later step that adds or retypes something on a table the version creates unless the creating step already holds it.
- Until it has landed the rule is kept by the PR's author and its coordinator.

## What was the state on 2026-12-24?
- `includes/migrations/2026.11.0.php`: 350 steps, 182 tables created. 28 of them were changed again by later steps of the same file: 69 added columns, 10 indexes, 6 instant column groups, 5 retyped columns, 4 dropped columns, 1 dropped index.
- Most: `ws_mail_items` 13, `prototype_links` 9, `ws_wtables` 9, `order_returns` 8, `ws_agents` 8, `ws_personal_plans` 7.
- Three columns the version adds and then retypes: `gift_cards.kind`, `ws_ai_changes.applied_by_kind`, `user.user_email_verified_at`.

Related: docs/memory/release/released-vs-open-version.md, docs/memory/release/how-to-add-migration.md, docs/memory/release/rerun-upgrade-steps.md
