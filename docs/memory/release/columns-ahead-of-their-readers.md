---
name: columns-ahead-of-their-readers
description: Columns and indexes that 2026.11.0 adds before the code that reads them: each one's poll and reader, and what a dropped job takes out before the release
---

## Which columns of 2026.11.0 are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| index `orders.idx_contact` | 453 | the readers of a contact's orders; no job has to follow |
| `order_returns.exchange_order_id` | 496 | EX2 of `plans/order-exchanges.md`: the exchange order of a return |
| `orders.follows_order_id` with its index, `orders.follows_kind` | 496 | EX2 and EX3 of the same plan: the order an exchange or a parcel sent again follows |

## What happens when such a job is dropped?
- It takes its column out of the open version's step, of the `CREATE TABLE` where the version creates the table (`open-version-creates-last-shape.md`), and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). The architect reads the table above before the release is cut; a job that lands removes its row.

## Why are they in one PR?
- Every step is appended at the same place of `includes/migrations/2026.11.0.php`, so PRs with a step wait for each other (`workflow/schema-step-prs-one-at-a-time.md`). With the columns in place the jobs run side by side.
- The copies of an account's name and tax number come empty, and an empty copy reads the account (`erp/erp-receipt-cheque-customer-kept.md`). `order_items.access_from` is the exception: its step gives lines already sold on pre-order the day of their order, as their files are open since then.
- Until its job lands no code names a column: every screen, document, API answer and list export shows what it showed before. Only the export of a person's data, which writes whole rows, gains `access_from` (empty).

## Which test holds them?
- `tests/approved_columns_steps_test.php`: the columns, `baseline.sql`, a second run.

Related: docs/memory/release/how-to-add-migration.md, docs/memory/workflow/decisions-made-schema-97.md, docs/memory/workflow/decisions-made-schema-89.md
