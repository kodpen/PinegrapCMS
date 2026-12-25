---
name: columns-ahead-of-their-readers-2
description: More columns 2026.11.0 adds before their readers: erp_stock_moves.stock_changed, product_attributes.several, the five ERP *_fine price columns; what a dropped job does
---

## Which columns are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `erp_stock_moves.stock_changed` | 394 | a cancelled or returned ERP sale puts back only what it took (#18854, `workflow/decisions-made-schema-87.md`) |
| `product_attributes.several` | 442 | an attribute a product can have several options of (#19415, PR #19807, `plans/product-attribute-several-options.md`) |
| `erp_invoice_items.unit_price_fine`, `erp_account_prices.price_fine` | 512 | steps FP2 and FP3 of `plans/erp-fine-unit-prices.md` (#20596, `erp/erp-fine-unit-price-model.md`) |
| `erp_product_costs.avg_cost_fine`, `last_cost_fine`, `erp_stock_moves.unit_cost_fine` | 513 | step FP4 of the same plan |

- `stock_changed` is NULL, `several` and the `*_fine` columns are 0 on every row until their job writes them; nothing is filled in backwards.
- `visitors.ip_match` came in the same PR (#19668); its reader landed before it (#19757, `visitors/visitor-counter-dedup-key.md`).

## What happens when such a job is dropped?
- It takes its column out of the open version's step and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). A job that lands removes its row above.

## What does a move of the visitor table do with a new column?
- A copy under way (`pg_visitor_move_run()`) is started again: `pg_visitor_move_same_columns()` finds that the copy lacks the column. So the step needs no check of its own.

Test: `tests/schema_ahead_of_readers_test.php`.

Related: docs/memory/release/columns-ahead-of-their-readers.md, docs/memory/release/how-to-add-migration.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
