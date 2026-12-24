---
name: columns-ahead-orders-comments
description: The columns of 2026.11.0 on orders, comments and order reports and the table form_old_file, there before the code that needs them: poll, reader, PR, a dropped job
---

## Which columns and which table are there before the code that reads them?
| Column or table | Poll | The job that reads it |
|---|---|---|
| `comments.announced_timestamp` | 441 | a comment is announced to its followers once (PR #19548); the step also stamps every comment published at the update |
| `orders.erp_invoiced_outside` | 444 | an order invoiced outside Pinegrap leaves Invoice an Order (PR #19568) |
| `orders.payment_driver` | 435 | refund and cancel ask the provider that took the card (issue #19407, PR #19644) |
| table `form_old_file` | 458 | the old address of a record's replaced picture leads to the new one (issue #19358) |
| `orders.notes` | 464 | the buyer's note on View Order, in print, e-mail, export and API, at most 1,000 letters. The checkout, the order view widget, the API's write and the Workspace use the column already |
| `order_reports.summarize_by_1` to `_3`, `order_report_filters.field` as VARCHAR(32) | 465 | the levels `offer` (PR #19038) and `payment_driver` (PR #19644) |

## What do the jobs have to do?
- They read the column behind `pg_schema_has()` and leave the migration file and `baseline.sql` alone.
- A job that lands removes its row here. A job that is dropped takes its column or table out of the open version's step, its call, `baseline.sql` and, a table, `get_tables()` (`install/index.php`) before the release: a released version's schema stays (`released-vs-open-version.md`).

## Why does PR #19548 land before the schema?
- Its code stamps a comment as it is published. With the step alone in place, a comment published by the old code would keep 0 and be announced a second time once the job lands.

## What must land before the levels become plain text?
- The save's gate, a level outside the code's list refused with a sentence (PR #19644): without the ENUM nothing else stops a wrong level. `pg_report_levels_refused()` (PR #19038) refuses only what an ENUM does not list, so a text column takes any level past it.

## Why do the three columns of `orders` not share one ALTER?
- Where the server adds a column in place they take no time; elsewhere the helpers copy the table for each column, and a step pauses between two copies (`migration-long-steps.md`). Each step stands alone, so a dropped job takes out its own.

## What do the steps cost on a big site?
- Sandbox, 120,000 orders and 120,000 comments (MariaDB 10.11, MySQL 8.0 and 5.7). InnoDB on MariaDB and MySQL 8.0: a column of `orders` under 0.1 s, the comments with their fill 1 to 2.5 s. MyISAM, and InnoDB on MySQL 5.7: 2 to 6 s for each copy of `orders`, about 2 s for the comments.
- `orders` as InnoDB stays under the row limit with the new columns: some 6,020 of 8,126 bytes on MySQL 8.0 (`data/table-engines-and-row-size.md`).

Related: docs/memory/workflow/decisions-made-schema-95.md, docs/memory/workflow/decisions-made-schema-96.md, docs/memory/release/how-to-add-migration.md, docs/memory/data/comments-table.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
