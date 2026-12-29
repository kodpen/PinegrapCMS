---
name: order-amounts-bigint-step
description: Step 11.0.461 (34 amounts of an order to bigint, two texts wider): which step copies which table, measured time and extra disk on MariaDB and MySQL, row size, how to widen one more
module: address_lengths
---

## What does the step do?
- `upgrade_2026_11_0_order_amounts()`: the columns and why are in `decisions-made-product-470`, the list the code reads is `upgrade_2026_11_0_order_amount_columns()`. Type alone changes; no row, sign, NULL or default. One ALTER a table, `visitors` last, a pause before each once the pass is spent.
- With them `target_options.value` 1000 and `orders.billing_company` 255.
- The steps of this version that create such a column create it as bigint.

## How often is a table copied?
- From a released version: `orders` and `ship_tos` once. 11.0.346, which copies them for the address lines, takes the sums of 11.0.460 and 11.0.461 along, so both later steps find nothing to do there. `order_items`, `visitors` and the small tables: once, in 11.0.461.
- A site that had run 11.0.460 already: `orders` and `ship_tos` once more.
- A server without the instant ADD also copies `order_items` for `piece_places` (11.0.460).

## How long, and how much disk? (tried, 2026-12-29: 200,090 orders in 142 MB, 600,088 lines in 127 MB, 2,503,221 visits in 805 MB, all InnoDB, 4 cores, buffer pool 128 MB)
- MariaDB 10.11, seconds and extra disk while the table is rebuilt: `orders` 3.2 s, 413 MB; `ship_tos` 0.6 s, 120 MB; `order_items` 3.7 s, 361 MB; `visitors` 17.0 s, 1,082 MB; gift cards, refunds, commissions, choices under 0.4 s each.
- MySQL 8.0: 4.5 s, 168 MB; 1.0 s, 64 MB; 6.9 s, 156 MB; `visitors` 25.7 s, 1,096 MB.
- The whole upgrade from 2026.4.10: 39 s and 58 s. A second run: no ALTER, 1.1 s.
- So at most 2.9 times a table in InnoDB, under the 3 times the "Free space" line asks; the line reads `visitors` too, often the largest table of a site.
- Every row and sum was the same before and after; cut off before each of ten ALTERs, or paused at each, the run ended with the same tables.
- Not measured: `visitors` in MyISAM, MySQL 5.7 at this size.

## Does the row still fit?
- `orders` with the longer company is created in utf8mb4 as InnoDB DYNAMIC and as MyISAM, on MariaDB 10.11 and MySQL 8.0. As InnoDB COMPACT with `innodb_strict_mode` on it is refused, as 2026.4.10's own `orders` is.
- None of the widened columns is in an index.

## How is one more amount widened?
- It is a schema change: asked first. A column that takes a part of an order's total is bigint from its first step on; a new writer casts to int, never clips at 2,147,483,647.

Related: docs/memory/release/columns-open-issues-step.md, docs/memory/release/migration-long-steps.md, docs/memory/data/cut-value-hunt.md
