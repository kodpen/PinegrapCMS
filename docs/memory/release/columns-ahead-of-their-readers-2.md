---
name: columns-ahead-of-their-readers-2
description: One more column 2026.11.0 adds before its reader, erp_stock_moves.stock_changed; product_attributes.several left the table as its job landed; what a dropped job does
---

## Which columns are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `erp_stock_moves.stock_changed` | 394 | a cancelled or returned ERP sale puts back only what it took (#18854, `workflow/decisions-made-schema-87.md`) |

- `stock_changed` is NULL on every row until its job writes it; nothing is filled in backwards. `product_attributes.several` (poll 442) left this table when its job landed (#19807, #20291, #20382; `commerce/product-attribute-several.md`).
- `visitors.ip_match` came in the same PR (#19668); its reader landed before it (#19757, `visitors/visitor-counter-dedup-key.md`).

## What happens when such a job is dropped?
- It takes its column out of the open version's step and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). A job that lands removes its row above.

## What does a move of the visitor table do with a new column?
- A copy under way (`pg_visitor_move_run()`) is started again: `pg_visitor_move_same_columns()` finds that the copy lacks the column. So the step needs no check of its own.

Test: `tests/schema_ahead_of_readers_test.php`.

Related: docs/memory/release/columns-ahead-of-their-readers.md, docs/memory/release/how-to-add-migration.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
