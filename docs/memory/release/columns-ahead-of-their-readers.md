---
name: columns-ahead-of-their-readers
description: Columns and one index that 2026.11.0 adds before the code that reads them: each one's poll and reader, and what a dropped job takes out before the release
---

## Which columns of 2026.11.0 are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `order_items.access_from` | 459 | a pre-ordered file, lesson or ticket opens on its day (PR #19589) |
| `currencies.keep_rate` | 438 | the automatic rate update leaves a rate typed by hand alone |
| `products.preorder_limit` | 439 | how many pieces may be pre-ordered |
| index `orders.idx_contact` | 453 | the readers of a contact's orders; no job has to follow |
| `erp_accounts.language` | 456 | the language an account's documents are written in |
| `erp_cash_transactions` and `erp_cheques`: `account_title`, `account_tax_number` | 434 | the account's name and tax number as they were when the row was written |
| `erp_waybills`: nine `account_*` columns | 395 | a delivery note drawn again keeps its customer (`decisions-made-schema-89.md`) |
| `products.created_timestamp` | 385 | the designed widgets' "Date added" (`decisions-made-schema-84.md`) |
| `products.access_when_paid` | 466 | the access a product sells opens when the order is paid; after PR #19589 |

## What happens when such a job is dropped?
- It takes its column out of the open version's step and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). The architect reads the table above before the release is cut; a job that lands removes its row.

## Why are they in one PR?
- Every step is appended at the same place of `includes/migrations/2026.11.0.php`, so PRs with a step wait for each other (`workflow/schema-step-prs-one-at-a-time.md`). With the columns in place the jobs run side by side.
- The copies of an account's name and address come empty; the job that reads them fills the old rows. `order_items.access_from` is the exception: its step gives lines already sold on pre-order the day of their order, as their files are open since then.
- Until its job lands no code names a column: every screen, document, API answer and list export shows what it showed before. Only the export of a person's data, which writes whole rows, gains `access_from` (empty) and the account's `language` (blank).
- A reader that selects `c.*` from `erp_cash_transactions`, `erp_cheques` or `erp_waybills` and the account's name keeps `a.title AS account_title` after the star: PHP keeps the last column of a name, so the live name wins over the copy.

## Which test holds them?
- `tests/approved_columns_steps_test.php`: the columns, `baseline.sql`, a second run, the order of the aliases.

Related: docs/memory/release/how-to-add-migration.md, docs/memory/workflow/decisions-made-schema-97.md, docs/memory/workflow/decisions-made-schema-89.md
