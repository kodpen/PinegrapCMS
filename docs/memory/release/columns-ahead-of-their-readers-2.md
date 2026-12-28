---
name: columns-ahead-of-their-readers-2
description: Two columns 2026.11.0 added before their readers, both read now: erp_stock_moves.stock_changed, product_attributes.several; what a visitor table move does with a new column
---

## Which columns are there before the code that reads them?
- None (searched 2026-12-28 on `development`): `erp_stock_moves.stock_changed` (poll 394) is written and read by `includes/erp/stock.php`, `product_attributes.several` (poll 442) by the attribute and variant set screens.
- `stock_changed` is NULL and `several` is 0 on every row from before; nothing is filled in backwards.
- `visitors.ip_match` came in the same PR (#19668); its reader landed before it (#19757, `visitors/visitor-counter-dedup-key.md`).

## What happens when such a job is dropped?
- It takes its column out of the open version's step and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`).

## What does a move of the visitor table do with a new column?
- A copy under way (`pg_visitor_move_run()`) is started again: `pg_visitor_move_same_columns()` finds that the copy lacks the column. So the step needs no check of its own.

Test: `tests/schema_ahead_of_readers_test.php`.

Related: docs/memory/release/columns-ahead-of-their-readers.md, docs/memory/release/how-to-add-migration.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
