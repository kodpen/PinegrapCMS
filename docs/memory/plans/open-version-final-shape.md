---
name: open-version-final-shape
description: Plan (owner 2026-12-24): 2026.11.0 creates each of its tables in its last shape; the 28 tables its own later steps change are folded into their creating steps, a check keeps it so; steps FS1-FS3
priority: 8
---

## Why?
- Owner (2026-12-24): "2026.11.0 yayınlanıdğında yazıp çizip bozan veri tabanı tabloları istemiyorum". Record: `workflow/decisions-made-schema-101.md`; the rule and how a PR keeps it: `release/open-version-creates-last-shape.md`.
- Today a site upgrading from 2026.4.10 creates `ws_mail_items` and then changes it thirteen times; 28 of the 182 new tables are changed again by the same file's later steps.

## What holds for every step?
- No end state changes: the same tables, columns, indexes and rows on every database. A step that finds it needs another shape stops and asks the architect.
- Nothing a released version brought is touched. No screen.
- `includes/migrations/2026.11.0.php` is held by one schema PR at a time: FS1 is started when the coordinators and the merging session agree in the agent channel that the file is free, and no other schema step is given out until it has landed.

## Which steps are there? (claim as `[plan:open-version-final-shape] FS1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- FS1 (M) `free` The fold.
  - For each of the 28 tables: every column, index and type a later step of the file gives it is written into its `CREATE TABLE`; the later step stays as the catch-up for databases that ran the earlier shape. A dropped column leaves the `CREATE TABLE`.
  - The three retyped columns are added in their last type; `gift_cards.kind` keeps the step that reads the stored values.
  - `baseline.sql` is compared, not rebuilt: it already holds the last shape; a difference is named in the PR.
  - Proof, in the PR body: `SHOW CREATE TABLE` of every table on a database upgraded from 2026.4.10, before and after, the same (column order aside, listed); a database that ran the earlier steps, run twice, the same.
  - Tests: the pure reader FS2 builds on may start here, `tests/migration_shape_test.php`.
- FS2 (S) after FS1: the check. `tools/check_migration_shape.php` reads the open version's migration file: a later step that adds or retypes a column or an index on a table the version creates is refused unless the creating step already holds it; it names the table, the column and both lines.
  - In `.github/workflows/php-checks.yml` and `tools/pre_push.sh`; CLAUDE.md's list of checks gets its name by the architect's PR.
- FS3 (S) after all, by the architect: `release/released-vs-open-version.md` points at the rule, the state of 2026-12-24 leaves `release/open-version-creates-last-shape.md`, this plan is deleted.

## What is not in the plan?
- A change of any table's shape. The census of what nothing uses (`open-version-schema-census`, OVC2 at the release day).
- Folding the 350 steps into fewer: the steps and their labels stay, only what a new site's creating step holds changes.

Related: docs/memory/release/open-version-creates-last-shape.md, docs/memory/plans/open-version-schema-census.md
