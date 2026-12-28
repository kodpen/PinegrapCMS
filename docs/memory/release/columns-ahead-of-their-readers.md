---
name: columns-ahead-of-their-readers
description: Columns and one index that 2026.11.0 adds before the code that reads them: each one's poll and reader, and what a dropped job takes out before the release
---

## Which columns of 2026.11.0 are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `products.content_amount`, `products.content_unit` | 614 | the price per kilo or litre beside a price in the shop window, then the product screen; until then only a copy carries them (`commerce/product-content-unit-price.md`) |
| `subscriptions.quantity`, `subscriptions.line_answers` | 614 | a subscription's own line, read by its renewal, its price notice and its names (`commerce/subscriptions-own-line.md`) |
| index `orders.idx_contact` | 453 | the readers of a contact's orders; no job has to follow |

## What happens when such a job is dropped?
- It takes its column out of the open version's step, of the `CREATE TABLE` where the version creates the table (`open-version-creates-last-shape.md`), and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). The architect reads the table above before the release is cut; a job that lands removes its row.

## Why are they in one PR?
- Every step is appended at the same place of `includes/migrations/2026.11.0.php`, so PRs with a step wait for each other (`workflow/schema-step-prs-one-at-a-time.md`). With the columns in place the jobs run side by side.
- The copies of an account's name and tax number come empty; a later data step fills the rows from before (`erp/erp-receipt-cheque-customer-kept.md`). `order_items.access_from` is the exception: its step gives lines already sold on pre-order the day of their order, as their files are open since then.
- Until its job lands no code names a column: every screen, document, API answer and list export shows what it showed before. Only the export of a person's data, which writes whole rows, gains `access_from` (empty).

## What of a column a landed job writes and nothing reads yet?
- It stays. Architect (2026-12-28), asked at the census of the open version's last migration step (#22399): `order_refund_attempts.checked_user_id` (step 411, in the shape of poll 501) and `ws_time_rates.updated_by` (step 415) are written by their jobs and shown by no screen.
- Why: each is the row's own record of who did it, and the rule of `released-vs-open-version.md` takes out what no code reads or writes. A screen that shows them is work for after the launch.

## Which test holds them?
- `tests/approved_columns_steps_test.php`: the columns, `baseline.sql`, a second run.

Related: docs/memory/release/columns-ahead-schema-batch.md, docs/memory/release/how-to-add-migration.md, docs/memory/workflow/decisions-made-schema-97.md, docs/memory/workflow/decisions-made-schema-89.md
